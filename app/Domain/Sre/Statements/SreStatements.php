<?php

namespace App\Domain\Sre\Statements;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\OrderItem;
use App\Domain\Billing\Models\Refund;
use App\Domain\Pdf\TextReport;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\Notifications\SreStatementClosed;
use App\Domain\Sre\SreClient;
use App\Domain\Sre\SreOrder;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The monthly SRE statement (Sprint 32.1): every SRE part of a paid Soldly package, less refunds,
 * is what Soldly owes socialrealestate.ai. Agencies' own SRE orders are listed for information (SRE
 * bills agents directly). SRE's figures are matched line by line by order reference; anything that
 * doesn't match needs a note before the month can be closed. Closing locks it, keeps a PDF and a
 * CSV, and emails the SRE team.
 */
class SreStatements
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SreClient $client,
        private readonly AuditLogger $audit,
    ) {}

    public static function valid(string $period): bool
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1;
    }

    /** @return array{0: Carbon, 1: Carbon} the month in UTC, from Australian midnights */
    private function range(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $period.'-01 00:00:00', 'Australia/Sydney');
        if ($start === null) {
            throw ValidationException::withMessages(['period' => 'Choose a month.']);
        }

        return [$start->copy()->utc(), $start->copy()->addMonth()->utc()];
    }

    public function statement(string $period): SreStatement
    {
        return SreStatement::query()->firstOrCreate(['period' => $period]);
    }

    public function referralPercent(): float
    {
        return max(0.0, min(100.0, (float) $this->settings->get('sre.referral_percent', 0)));
    }

    /**
     * What Soldly owes for the month: paid SRE parts, less their share of refunds.
     *
     * Lines marked `auto` were paid to SRE's Stripe account with the charge (Sprint 48.1), so they are
     * shown for reconciliation but not owed.
     *
     * @return list<array{reference: string, date: string, listing: string, description: string, cents: int, auto: bool}>
     */
    public function lines(string $period): array
    {
        [$from, $to] = $this->range($period);
        $lines = [];
        $paid = OrderItem::query()->where('kind', 'sre')
            ->whereHas('order', fn ($q) => $q->whereIn('status', [OrderStatus::Paid->value, OrderStatus::PartlyRefunded->value, OrderStatus::Refunded->value])->where('paid_at', '>=', $from)->where('paid_at', '<', $to))
            ->with('order.listing')->orderBy('id')->get();
        foreach ($paid as $item) {
            $order = $item->order;
            $lines[] = [
                'reference' => $order->public_id,
                'date' => $order->paid_at?->setTimezone('Australia/Sydney')->toDateString() ?? '',
                'listing' => $order->listing?->displayAddress() ?? 'Package not used yet',
                'description' => $item->description.($order->sre_transfer_cents > 0 ? ' (paid automatically)' : ''),
                'cents' => $item->total_cents,
                'auto' => $order->sre_transfer_cents > 0,
            ];
        }

        // Refunds in the month take back their share of the SRE part.
        $refunds = Refund::query()->where('status', 'succeeded')->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->whereHas('order.items', fn ($q) => $q->where('kind', 'sre'))->with('order.items', 'order.listing')->orderBy('id')->get();
        foreach ($refunds as $refund) {
            $order = $refund->order;
            $sre = (int) $order->items->where('kind', 'sre')->sum('total_cents');
            $share = $order->total_cents > 0 ? (int) round($sre * min($refund->amount_cents, $order->total_cents) / $order->total_cents) : 0;
            if ($share > 0) {
                $lines[] = [
                    'reference' => $order->public_id,
                    'date' => $refund->created_at?->setTimezone('Australia/Sydney')->toDateString() ?? '',
                    'listing' => $order->listing?->displayAddress() ?? 'Package not used',
                    'description' => 'Refund: SRE part'.($order->sre_transfer_cents > 0 ? ' (taken back automatically)' : ''),
                    'cents' => -$share,
                    'auto' => $order->sre_transfer_cents > 0,
                ];
            }
        }

        return $lines;
    }

    /**
     * Agencies' SRE orders in the month, for information.
     *
     * @return list<array{date: string, agency: string, listing: string, package: string, cents: int}>
     */
    public function agencyOrders(string $period): array
    {
        [$from, $to] = $this->range($period);

        return array_values(SreOrder::query()->whereNotNull('agency_id')->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->with('listing')->orderBy('id')->get()->map(fn (SreOrder $o) => [
                'date' => $o->created_at?->setTimezone('Australia/Sydney')->toDateString() ?? '',
                'agency' => (string) DB::table('agencies')->where('id', $o->agency_id)->value('name'),
                'listing' => $o->listing?->displayAddress() ?? '',
                'package' => $o->name,
                'cents' => $o->price_cents,
            ])->all());
    }

    /**
     * Soldly's lines against SRE's figures, by order reference.
     *
     * @return list<array{reference: string, soldly_cents: int|null, sre_cents: int|null, result: string, note: string|null}>
     */
    public function reconcile(string $period): array
    {
        $ours = collect($this->lines($period))->groupBy('reference')->map(fn ($g) => (int) $g->sum('cents'));
        $theirs = DB::table('sre_partner_figures')->where('period', $period)->get()->groupBy('reference')->map(fn ($g) => (int) $g->sum('amount_cents'));
        $notes = (array) ($this->statement($period)->notes ?? []);
        $rows = [];
        foreach ($ours->keys()->merge($theirs->keys())->unique()->sort()->values() as $reference) {
            $a = $ours->get($reference);
            $b = $theirs->get($reference);
            $result = match (true) {
                $a !== null && $b !== null && $a === $b => 'matched',
                $b === null => 'only_soldly',
                $a === null => 'only_sre',
                default => 'differs',
            };
            $rows[] = ['reference' => (string) $reference, 'soldly_cents' => $a, 'sre_cents' => $b, 'result' => $result, 'note' => $notes[(string) $reference] ?? null];
        }

        return $rows;
    }

    /**
     * @return array{lines: int, owed_cents: int, auto_cents: int, membership_cents: int, memberships: int, referral_cents: int, net_cents: int, sre_figures: bool, unexplained: int}
     */
    public function totals(string $period): array
    {
        $all = collect($this->lines($period));
        $auto = (int) $all->where('auto', true)->sum('cents'); // already paid through Stripe (Sprint 48.1)
        $owed = (int) $all->where('auto', false)->sum('cents');
        // Memberships SRE sold to people Soldly referred (Sprint 43.3) earn Soldly the same referral fee.
        $memberships = (int) DB::table('sre_membership_referrals')->where('period', $period)->sum('amount_cents');
        $referral = (int) round(($owed + $auto + $memberships) * $this->referralPercent() / 100);
        $rows = $this->reconcile($period);
        $sre = DB::table('sre_partner_figures')->where('period', $period)->exists();

        return [
            'lines' => count($this->lines($period)),
            'owed_cents' => $owed,
            'auto_cents' => $auto,
            'membership_cents' => $memberships,
            'memberships' => (int) DB::table('sre_membership_referrals')->where('period', $period)->where('amount_cents', '>', 0)->distinct()->count('account_id'),
            'referral_cents' => $referral,
            'net_cents' => $owed - $referral,
            'sre_figures' => $sre,
            'unexplained' => $sre ? collect($rows)->filter(fn (array $r) => $r['result'] !== 'matched' && ($r['note'] === null || trim($r['note']) === ''))->count() : 0,
        ];
    }

    /**
     * SRE's figures from a CSV the team uploads: "reference,amount" rows, amount in dollars.
     *
     * @throws ValidationException
     */
    public function importCsv(string $period, string $csv, User $by): int
    {
        $this->assertOpen($period);
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($csv)) ?: [] as $i => $line) {
            $cells = str_getcsv($line);
            if (count($cells) < 2 || ($i === 0 && ! is_numeric(str_replace(['$', ','], '', (string) $cells[1])))) {
                continue; // the heading row, or an empty line
            }
            $reference = strtolower(trim((string) $cells[0]));
            $amount = str_replace(['$', ','], '', trim((string) $cells[1]));
            if ($reference === '' || ! is_numeric($amount)) {
                throw ValidationException::withMessages(['file' => 'Row '.($i + 1).' needs an order reference and an amount.']);
            }
            $rows[] = ['period' => $period, 'reference' => $reference, 'amount_cents' => (int) round((float) $amount * 100), 'source' => 'csv', 'created_at' => now(), 'updated_at' => now()];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows. Use two columns: order reference, amount.']);
        }

        return $this->replaceFigures($period, $rows, $by);
    }

    /**
     * SRE's figures from its API.
     *
     * @throws ValidationException
     */
    public function fetchFromSre(string $period, User $by): int
    {
        $this->assertOpen($period);
        try {
            $lines = $this->client->statement($period);
        } catch (PortalUnavailable $e) {
            throw ValidationException::withMessages(['sre' => $e->getMessage()]);
        }

        return $this->replaceFigures($period, array_map(fn (array $l) => [
            'period' => $period, 'reference' => strtolower($l['reference']), 'amount_cents' => $l['amount_cents'], 'source' => 'api', 'created_at' => now(), 'updated_at' => now(),
        ], $lines), $by);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function replaceFigures(string $period, array $rows, User $by): int
    {
        DB::transaction(function () use ($period, $rows): void {
            DB::table('sre_partner_figures')->where('period', $period)->delete();
            DB::table('sre_partner_figures')->insert($rows);
        });
        $this->audit->log('sre.statement_figures', $this->statement($period), [], ['period' => $period, 'rows' => count($rows)], $by);

        return count($rows);
    }

    public function note(string $period, string $reference, ?string $note, User $by): void
    {
        $statement = $this->assertOpen($period);
        $notes = (array) ($statement->notes ?? []);
        if ($note === null || trim($note) === '') {
            unset($notes[$reference]);
        } else {
            $notes[$reference] = trim($note);
        }
        $statement->forceFill(['notes' => $notes])->save();
        $this->audit->log('sre.statement_note', $statement, [], ['reference' => $reference], $by);
    }

    /**
     * Locks the month, keeps what it said, and emails the SRE team.
     *
     * @throws ValidationException
     */
    public function close(string $period, User $by): SreStatement
    {
        $statement = $this->assertOpen($period);
        [, $to] = $this->range($period);
        if ($to->isFuture()) {
            throw ValidationException::withMessages(['period' => 'A month can be closed once it has ended.']);
        }
        $totals = $this->totals($period);
        if ($totals['unexplained'] > 0) {
            throw ValidationException::withMessages(['period' => "{$totals['unexplained']} lines don't match SRE's figures. Add a note to each before closing."]);
        }
        $statement->forceFill([
            'status' => 'closed',
            'snapshot' => ['lines' => $this->lines($period), 'reconciliation' => $this->reconcile($period), 'agency_orders' => $this->agencyOrders($period), 'totals' => $totals, 'referral_percent' => $this->referralPercent()],
            'owed_cents' => $totals['owed_cents'],
            'referral_cents' => $totals['referral_cents'],
            'closed_at' => now(),
            'closed_by' => $by->id,
        ])->save();
        $this->audit->log('sre.statement_closed', $statement, [], ['period' => $period, 'owed_cents' => $totals['owed_cents']], $by);

        $to = (string) config('sre.statements_email', '');
        if ($to !== '') {
            Notification::route('mail', $to)->notify(new SreStatementClosed($statement));
        }

        return $statement;
    }

    /**
     * The view for the admin page: the snapshot for a closed month, live figures for an open one.
     *
     * @return array<string, mixed>
     */
    public function view(string $period): array
    {
        $statement = $this->statement($period);
        if ($statement->isClosed() && is_array($statement->snapshot)) {
            return ['period' => $period, 'status' => 'closed', 'closed_at' => $statement->closed_at?->toIso8601String(), ...$statement->snapshot];
        }

        return [
            'period' => $period,
            'status' => 'open',
            'closed_at' => null,
            'lines' => $this->lines($period),
            'reconciliation' => $this->reconcile($period),
            'agency_orders' => $this->agencyOrders($period),
            'totals' => $this->totals($period),
            'referral_percent' => $this->referralPercent(),
        ];
    }

    public function csv(string $period): string
    {
        $view = $this->view($period);
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Date', 'Order reference', 'Listing', 'Description', 'Amount (AUD, incl. GST)']);
        foreach ((array) $view['lines'] as $line) {
            fputcsv($out, [$line['date'], $line['reference'], $line['listing'], $line['description'], number_format($line['cents'] / 100, 2, '.', '')]);
        }
        $totals = (array) $view['totals'];
        fputcsv($out, []);
        fputcsv($out, ['', '', '', 'Owed to socialrealestate.ai', number_format(((int) $totals['owed_cents']) / 100, 2, '.', '')]);
        if ((int) $totals['referral_cents'] > 0) {
            fputcsv($out, ['', '', '', ('Referral fee to '.Brand::name()), number_format(-((int) $totals['referral_cents']) / 100, 2, '.', '')]);
            fputcsv($out, ['', '', '', 'Net', number_format(((int) $totals['net_cents']) / 100, 2, '.', '')]);
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public function pdf(string $period): string
    {
        $view = $this->view($period);
        $totals = (array) $view['totals'];
        $money = fn (int $c): string => ($c < 0 ? '-' : '').'$'.number_format(abs($c) / 100, 2);
        $month = Carbon::createFromFormat('Y-m', $period)?->format('F Y') ?? $period;
        $report = (new TextReport("SRE statement {$period}"))
            ->title('socialrealestate.ai statement')
            ->field('Month', $month)
            ->field('Status', $view['status'] === 'closed' ? 'Closed '.Carbon::parse((string) $view['closed_at'])->setTimezone('Australia/Sydney')->format('j M Y') : 'Open')
            ->field('Owed to socialrealestate.ai', $money((int) $totals['owed_cents']));
        if ((int) $totals['referral_cents'] > 0) {
            $report->field(('Referral fee to '.Brand::name()), $money(-(int) $totals['referral_cents']))->field('Net', $money((int) $totals['net_cents']));
        }
        $report->heading((Brand::name().' packages with SRE included'));
        foreach ((array) $view['lines'] as $line) {
            $report->line("{$line['date']}  {$line['reference']}  {$line['listing']}  {$money((int) $line['cents'])}", 9);
        }
        $report->heading('Reconciliation with socialrealestate.ai');
        foreach ((array) $view['reconciliation'] as $row) {
            $report->line("{$row['reference']}: ".str_replace('_', ' ', (string) $row['result']).($row['note'] ? " ({$row['note']})" : ''), 9);
        }
        $report->gap()->line('Amounts in Australian dollars, including GST. socialrealestate.ai issues its own tax invoice.', 8);

        return $report->output();
    }

    private function assertOpen(string $period): SreStatement
    {
        $statement = $this->statement($period);
        if ($statement->isClosed()) {
            throw ValidationException::withMessages(['period' => 'This month is closed.']);
        }

        return $statement;
    }
}
