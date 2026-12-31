<?php

namespace App\Domain\Billing\Partners;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The monthly partner revenue statement (Sprint 35.8, vision §5.4). SoldSolo's own revenue for a
 * month (orders paid to SoldSolo's Stripe account, by kind), platform fees from agency sales,
 * refunds, GST and Stripe's fees give the amount to share; each partner's share follows the split
 * HQ sets (50/50 to start). Stripe's figures for the month are set beside SoldSolo's records, with
 * the payouts that reached the bank, so any gap shows. For the partners' records: their
 * accountant confirms the final figures.
 */
class PartnerStatements
{
    public const SETTINGS = ['partner_a_name' => 'Mayura Consultancy Services', 'partner_a_email' => '', 'partner_b_name' => 'Australian partner',
        'partner_b_email' => '', 'split_a_percent' => 50];

    private const KIND_LABELS = ['subscription' => 'Agency plans', 'seller_package' => 'Private-seller packages', 'website_work' => 'Website work', 'extra_portals' => 'Private-seller extra portals'];

    public function __construct(private readonly StripeClient $stripe, private readonly Settings $settings, private readonly AuditLogger $audit) {}

    /** @return array{partner_a_name: string, partner_a_email: string, partner_b_name: string, partner_b_email: string, split_a_percent: int} */
    public function settings(): array
    {
        $out = [];
        foreach (self::SETTINGS as $key => $default) {
            $v = $this->settings->get('partners.'.$key, $default);
            $out[$key] = is_int($default) ? (int) $v : (string) $v;
        }

        /** @var array{partner_a_name: string, partner_a_email: string, partner_b_name: string, partner_b_email: string, split_a_percent: int} $out */
        return $out;
    }

    /** @param  array<string, mixed>  $data */
    public function saveSettings(array $data, User $by): void
    {
        $old = $this->settings();
        foreach (self::SETTINGS as $key => $default) {
            if (array_key_exists($key, $data)) {
                $this->settings->set('partners.'.$key, is_int($default) ? (int) $data[$key] : trim((string) $data[$key]));
            }
        }
        $this->audit->log('partners.settings_saved', null, $old, $this->settings(), $by);
    }

    /** @return array{0: Carbon, 1: Carbon} the month's start and end in UTC */
    public function bounds(string $period): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw ValidationException::withMessages(['period' => 'Use a month like 2027-03.']);
        }
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $period.'-01 00:00:00', 'Australia/Sydney');
        abort_if($start === null, 422);

        return [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()];
    }

    /**
     * Work out the statement for a month and keep it.
     *
     * @return array<string, mixed>
     */
    public function generate(string $period, ?User $by = null): array
    {
        [$from, $to] = $this->bounds($period);
        abort_if($from->isFuture(), 422, 'That month has not started.');
        $settled = [OrderStatus::Paid, OrderStatus::PartlyRefunded, OrderStatus::Refunded];
        $orders = Order::query()->whereNull('stripe_account')->whereIn('status', $settled)->whereBetween('paid_at', [$from, $to]);

        $revenue = [];
        // Soldly's own kinds only: success fees (15C.4) are paid to agencies, never to Soldly.
        foreach (self::KIND_LABELS as $kind => $label) {
            $q = (clone $orders)->where('kind', $kind);
            $revenue[] = ['kind' => $kind, 'label' => $label, 'orders' => (clone $q)->count(),
                'total_cents' => (int) (clone $q)->sum('total_cents'), 'gst_cents' => (int) (clone $q)->sum('gst_cents')];
        }
        $refunds = Refund::query()->with('order:id,total_cents,gst_cents')->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])
            ->whereHas('order', fn ($q) => $q->whereNull('stripe_account'))->get();
        $refundCents = (int) $refunds->sum('amount_cents');
        $refundGst = (int) $refunds->sum(fn (Refund $r) => $r->order->total_cents > 0 ? (int) round($r->amount_cents * $r->order->gst_cents / $r->order->total_cents) : 0);

        $stripe = $this->fromStripe($from, $to);
        $gross = array_sum(array_column($revenue, 'total_cents'));
        $gst = array_sum(array_column($revenue, 'gst_cents')) - $refundGst;
        $net = $gross + $stripe['application_fees_cents'] - $refundCents - $gst - $stripe['fees_cents'];
        $s = $this->settings();
        $aCents = (int) round($net * $s['split_a_percent'] / 100);

        $data = [
            'period' => $period,
            'revenue' => $revenue,
            'gross_cents' => $gross,
            'application_fees_cents' => $stripe['application_fees_cents'],
            'refunds_cents' => $refundCents,
            'refunds' => $refunds->count(),
            'gst_cents' => $gst,
            'stripe_fees_cents' => $stripe['fees_cents'],
            'net_cents' => $net,
            'partners' => [
                ['name' => $s['partner_a_name'], 'percent' => $s['split_a_percent'], 'cents' => $aCents],
                ['name' => $s['partner_b_name'], 'percent' => 100 - $s['split_a_percent'], 'cents' => $net - $aCents],
            ],
            'reconciliation' => [
                'stripe_available' => $stripe['available'],
                'stripe_charges_cents' => $stripe['charges_cents'],
                'soldsolo_orders_cents' => $gross,
                'difference_cents' => $stripe['available'] ? $stripe['charges_cents'] - $gross : null,
                'stripe_refunds_cents' => $stripe['refunds_cents'],
                'payouts_cents' => $stripe['payouts_cents'],
                'payouts' => $stripe['payouts'],
            ],
        ];
        DB::table('partner_statements')->updateOrInsert(['period' => $period], ['data' => json_encode($data), 'generated_at' => now(), 'generated_by' => $by?->id,
            'updated_at' => now(), 'created_at' => now()]);
        $this->audit->log('partners.statement_generated', null, [], ['period' => $period, 'net_cents' => $net], $by);

        return $data;
    }

    /**
     * Stripe's own figures for the month: charges, refunds, platform fees, Stripe's fees and the
     * payouts that arrived. Zeros, marked unavailable, when Stripe isn't set up or can't be reached.
     *
     * @return array{available: bool, charges_cents: int, refunds_cents: int, application_fees_cents: int, fees_cents: int, payouts_cents: int, payouts: int}
     */
    public function fromStripe(Carbon $from, Carbon $to): array
    {
        $out = ['available' => false, 'charges_cents' => 0, 'refunds_cents' => 0, 'application_fees_cents' => 0, 'fees_cents' => 0, 'payouts_cents' => 0, 'payouts' => 0];
        if (! $this->stripe->configured()) {
            return $out;
        }
        try {
            foreach ($this->all('/v1/balance_transactions', ['created[gte]' => $from->timestamp, 'created[lte]' => $to->timestamp]) as $t) {
                $type = (string) ($t['type'] ?? '');
                $amount = (int) ($t['amount'] ?? 0);
                if ($type === 'payout') {
                    continue; // payouts are counted by arrival date below
                }
                $out['fees_cents'] += (int) ($t['fee'] ?? 0);
                match ($type) {
                    'charge', 'payment' => $out['charges_cents'] += $amount,
                    'refund', 'payment_refund' => $out['refunds_cents'] += -$amount,
                    'application_fee' => $out['application_fees_cents'] += $amount,
                    'application_fee_refund' => $out['application_fees_cents'] += $amount, // negative
                    'stripe_fee' => $out['fees_cents'] += -$amount,
                    default => null,
                };
            }
            foreach ($this->all('/v1/payouts', ['arrival_date[gte]' => $from->timestamp, 'arrival_date[lte]' => $to->timestamp]) as $p) {
                if (($p['status'] ?? '') === 'paid') {
                    $out['payouts_cents'] += (int) ($p['amount'] ?? 0);
                    $out['payouts']++;
                }
            }
            $out['available'] = true;
        } catch (\Throwable $e) {
            Log::warning('Partner statement: Stripe figures unavailable: '.$e->getMessage());

            return ['available' => false] + array_fill_keys(['charges_cents', 'refunds_cents', 'application_fees_cents', 'fees_cents', 'payouts_cents', 'payouts'], 0);
        }

        return $out;
    }

    /**
     * Every item of a Stripe list, page by page (at most 50 pages of 100).
     *
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function all(string $path, array $params): array
    {
        $items = [];
        $after = null;
        for ($page = 0; $page < 50; $page++) {
            $res = $this->stripe->get($path, [...$params, 'limit' => 100, ...($after !== null ? ['starting_after' => $after] : [])]);
            $data = array_values(array_filter((array) ($res['data'] ?? []), 'is_array'));
            foreach ($data as $item) {
                $items[] = $item;
            }
            if (! (bool) ($res['has_more'] ?? false) || $data === []) {
                break;
            }
            $after = (string) ($data[count($data) - 1]['id'] ?? '');
        }

        return $items;
    }

    /** @return array<string, mixed>|null */
    public function find(string $period): ?array
    {
        $row = DB::table('partner_statements')->where('period', $period)->first();
        if ($row === null) {
            return null;
        }
        $data = json_decode((string) $row->data, true);

        return is_array($data) ? [...$data, 'generated_at' => (string) $row->generated_at, 'sent_at' => $row->sent_at] : null;
    }

    /** The statement as CSV, one line per figure. */
    public function csv(string $period): string
    {
        $s = $this->find($period) ?? $this->generate($period);
        $money = fn (int $cents) => number_format($cents / 100, 2, '.', '');
        $rows = [['Partner revenue statement', $period], [], ['Line', 'Amount (AUD)', 'Count']];
        foreach ($s['revenue'] as $r) {
            $rows[] = [$r['label'].' (incl. GST)', $money($r['total_cents']), $r['orders']];
        }
        $rows[] = ['Platform fees from agency sales', $money($s['application_fees_cents']), ''];
        $rows[] = ['Refunds', '-'.$money($s['refunds_cents']), $s['refunds']];
        $rows[] = ['GST (owed to the ATO)', '-'.$money($s['gst_cents']), ''];
        $rows[] = ['Stripe fees', '-'.$money($s['stripe_fees_cents']), ''];
        $rows[] = ['Amount to share', $money($s['net_cents']), ''];
        foreach ($s['partners'] as $p) {
            $rows[] = [$p['name'].' ('.$p['percent'].'%)', $money($p['cents']), ''];
        }
        $rec = $s['reconciliation'];
        $rows[] = [];
        $rows[] = ['Check against Stripe', $rec['stripe_available'] ? '' : 'Stripe figures not available', ''];
        $rows[] = ['Charges in Stripe', $money($rec['stripe_charges_cents']), ''];
        $rows[] = ['Orders in '.Brand::name(), $money($rec['soldsolo_orders_cents']), ''];
        $rows[] = ['Difference', $rec['difference_cents'] === null ? '' : $money($rec['difference_cents']), ''];
        $rows[] = ['Payouts to the bank', $money($rec['payouts_cents']), $rec['payouts']];
        $rows[] = [];
        $rows[] = ['For the partners\' records. Your accountant confirms the final figures.'];

        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+@]/', (string) $v) === 1 ? "'".$v : $v, $row), escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** Email the statement, with its CSV, to both partners. Returns how many were sent. */
    public function send(string $period, ?User $by = null): int
    {
        $statement = $this->find($period) ?? $this->generate($period, $by);
        $s = $this->settings();
        $emails = array_values(array_filter([$s['partner_a_email'], $s['partner_b_email']], fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
        if ($emails === []) {
            throw ValidationException::withMessages(['partner_a_email' => 'Add the partners\' email addresses first.']);
        }
        foreach ($emails as $email) {
            Notification::route('mail', $email)->notify(new PartnerStatementReady($statement, $this->csv($period)));
        }
        DB::table('partner_statements')->where('period', $period)->update(['sent_at' => now()]);
        $this->audit->log('partners.statement_sent', null, [], ['period' => $period, 'to' => count($emails)], $by);

        return count($emails);
    }

    /** On the 2nd of each month: last month's statement, worked out and sent. */
    public function monthly(): int
    {
        $period = now('Australia/Sydney')->subMonthNoOverflow()->format('Y-m');
        $this->generate($period);
        try {
            return $this->send($period);
        } catch (ValidationException) {
            return 0; // no partner emails yet: the statement is still kept for HQ
        }
    }
}
