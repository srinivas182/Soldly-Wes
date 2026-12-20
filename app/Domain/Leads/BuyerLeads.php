<?php

namespace App\Domain\Leads;

use App\Domain\Billing\Invoices\SimplePdf;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\InspectionReport;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Buyer leads across listings (Sprint 47.4): one row per buyer per listing, with the likelihood score
 * and its reasons, searchable and filterable, plus the per-listing report (PDF for the vendor, CSV for
 * the agency). Contact details never reach the vendor; private sellers see their own buyers except
 * those who kept their details private at check-in.
 */
class BuyerLeads
{
    public const SOURCES = [
        'open_inspection' => 'Open inspection', 'private_inspection' => 'Private inspection', 'booked' => 'Booked, not yet come', 'enquiry' => 'Enquiry',
    ];

    public const PER_PAGE = 50;

    /**
     * @param  Builder<Listing>  $listings  the listings this person may see
     * @param  array<string, mixed>  $f  q, listing, agent, source, band, min, max, from, to, followed, tag, sort, page
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(Builder $listings, string $area, array $f): array
    {
        $ids = (clone $listings)->pluck('id');
        $q = Enquiry::acrossAgencies()->with('listing')->whereIn('listing_id', $ids)->whereNotIn('status', ['spam']);
        if (($f['listing'] ?? '') !== '') {
            $q->whereIn('listing_id', (clone $listings)->where('public_id', (string) $f['listing'])->pluck('id'));
        }
        if (($f['agent'] ?? '') !== '' && $area !== 'seller') {
            $q->where('assigned_to', (int) $f['agent']);
        }
        if (($f['q'] ?? '') !== '') {
            $term = '%'.mb_strtolower(trim((string) $f['q'])).'%';
            $digits = preg_replace('/\D/', '', (string) $f['q']);
            // Mobiles are kept as +61…: "0412 111" also finds "+61412111…".
            $variants = strlen((string) $digits) >= 4 ? array_unique([(string) $digits, str_starts_with((string) $digits, '0') ? '61'.substr((string) $digits, 1) : (string) $digits]) : [];
            $q->where(function ($w) use ($term, $variants) {
                $w->whereRaw('lower(name) like ?', [$term])->orWhereRaw('lower(email) like ?', [$term]);
                foreach ($variants as $v) {
                    $w->orWhereRaw("regexp_replace(coalesce(phone, ''), '[^0-9]', '', 'g') like ?", ['%'.$v.'%']);
                }
            });
        }
        match ($f['source'] ?? '') {
            'open_inspection' => $q->where('source', EnquirySource::OpenInspection->value)->where('meta->stage', 'attended'),
            'private_inspection' => $q->where('source', EnquirySource::PrivateInspection->value)->where(fn ($w) => $w->where('meta->stage', 'attended')->orWhereNull('meta->stage')),
            'booked' => $q->whereIn('meta->stage', ['booked', 'requested']),
            'enquiry' => $q->whereNotIn('source', [EnquirySource::OpenInspection->value, EnquirySource::PrivateInspection->value]),
            default => null,
        };
        if (in_array($f['band'] ?? '', ['hot', 'warm', 'cold'], true)) {
            $q->where('score_band', $f['band']);
        }
        if (is_numeric($f['min'] ?? null)) {
            $q->where('score', '>=', (int) $f['min']);
        }
        if (is_numeric($f['max'] ?? null)) {
            $q->where('score', '<=', (int) $f['max']);
        }
        if (($f['from'] ?? '') !== '') {
            $q->where('received_at', '>=', (string) $f['from']);
        }
        if (($f['to'] ?? '') !== '') {
            $q->where('received_at', '<', date('Y-m-d', (int) strtotime($f['to'].' +1 day')));
        }
        if (($f['followed'] ?? '') === 'yes') {
            $q->whereNotNull('first_replied_at');
        } elseif (($f['followed'] ?? '') === 'no') {
            $q->whereNull('first_replied_at');
        }
        if (($f['tag'] ?? '') !== '') {
            $q->whereJsonContains('meta->tags', (string) $f['tag']);
        }

        // One row per buyer per listing: their best-scored enquiry, with how many they made.
        $grouped = $q->orderByDesc('received_at')->limit(3000)->get()
            ->groupBy(fn (Enquiry $e) => $e->listing_id.'|'.($this->who($e)))
            ->map(fn (Collection $g) => ['lead' => $g->sortByDesc(fn (Enquiry $e) => [$e->score ?? -1, $e->received_at->getTimestamp()])->first(), 'count' => $g->count(),
                'last' => $g->max('received_at')])
            ->values();
        $sorted = ($f['sort'] ?? 'score') === 'recent'
            ? $grouped->sortByDesc(fn (array $r) => $r['last']?->getTimestamp())
            : $grouped->sortByDesc(fn (array $r) => [$r['lead']->score ?? -1, $r['last']?->getTimestamp()]);
        $total = $sorted->count();
        $per = ($f['all'] ?? false) === true ? max(1, $total) : self::PER_PAGE; // the CSV takes every row
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $hidden = $area === 'seller' ? $this->keptPrivate(array_values(array_map('intval', $ids->all()))) : [];
        $agents = User::query()->whereIn('id', $sorted->pluck('lead.assigned_to')->filter()->unique()->all())->pluck('name', 'id');

        $slice = $sorted->slice(($page - 1) * $per, $per)->filter(fn (array $r) => $r['lead'] instanceof Enquiry);
        $stages = app(BuyerStages::class)->forEnquiries($slice->pluck('lead')); // Sprint 50.5

        return [
            'rows' => array_values($slice->map(fn (array $r) => [...$this->row($r['lead'], $r['count'], $hidden, $agents->all()), 'buyer_stage' => $stages[$r['lead']->id] ?? 'new'])->all()),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ];
    }

    /**
     * @param  list<int>  $hidden  contacts who kept their details from the private seller
     * @param  array<int, string>  $agents
     * @return array<string, mixed>
     */
    private function row(Enquiry $e, int $count, array $hidden, array $agents): array
    {
        $private = isset($e->meta['contact_id']) && in_array((int) $e->meta['contact_id'], $hidden, true);
        $stage = $e->meta['stage'] ?? null;

        return [
            'id' => $e->id,
            'name' => $private ? 'A buyer who kept their details private' : ($e->name ?? 'Buyer'),
            'email' => $private ? null : $e->email,
            'phone' => $private ? null : $e->phone,
            'listing' => ['id' => $e->listing?->public_id, 'address' => $e->listing?->displayAddress()],
            'agent' => $e->assigned_to !== null ? ($agents[$e->assigned_to] ?? null) : null,
            'source' => $e->source->label(),
            'stage' => $stage,
            'score' => $e->score, 'band' => $e->score_band, 'reasons' => $e->score_reasons ?? [],
            'visits' => (int) ($e->meta['visits'] ?? 0),
            'enquiries' => $count,
            'tags' => array_values((array) ($e->meta['tags'] ?? [])),
            'received_at' => $e->received_at->toIso8601String(),
            'answered' => $e->first_replied_at !== null,
            'next' => $this->next($e),
        ];
    }

    /** A plain next step for the agent. */
    private function next(Enquiry $e): string
    {
        $keys = array_column($e->score_reasons ?? [], 'key');

        return match (true) {
            in_array('offer', $keys, true) => 'Work the offer',
            in_array('wants_contract', $keys, true) => 'Send the contract',
            $e->first_replied_at === null => 'Reply today',
            ($e->meta['stage'] ?? null) === 'booked' => 'Remind them before the inspection',
            $e->score_band === 'hot' => 'Call today',
            $e->score_band === 'warm' => 'Follow up this week',
            default => 'Keep in touch',
        };
    }

    private function who(Enquiry $e): string
    {
        if (is_string($e->email) && $e->email !== '') {
            return 'e:'.mb_strtolower($e->email);
        }
        if (is_string($e->phone) && $e->phone !== '') {
            return 'p:'.preg_replace('/\D/', '', $e->phone);
        }

        return 'id:'.$e->id;
    }

    /**
     * Contacts who chose not to share their details with the private seller at check-in.
     *
     * @param  list<int>  $listingIds
     * @return list<int>
     */
    private function keptPrivate(array $listingIds): array
    {
        $shared = InspectionAttendance::query()->whereIn('listing_id', $listingIds)->where('share_with_seller', true)->pluck('contact_id')->all();

        return array_values(InspectionAttendance::query()->whereIn('listing_id', $listingIds)->where('share_with_seller', false)->whereNotIn('contact_id', $shared)
            ->pluck('contact_id')->map(fn ($id) => (int) $id)->unique()->all());
    }

    /**
     * The listing's buyers for the CSV (agency staff only): contact details included.
     *
     * @return string CSV text
     */
    public function csv(Listing $listing): string
    {
        $all = $this->search(Listing::acrossAgencies()->whereKey($listing->id), 'agency', ['sort' => 'score', 'all' => true])['rows'];
        $out = fopen('php://temp', 'r+');
        abort_if($out === false, 500);
        fputcsv($out, ['Name', 'Email', 'Mobile', 'Source', 'Stage', 'Score', 'Band', 'Why', 'Visits', 'Agent', 'First contact', 'Answered', 'Next step'], ',', '"', '');
        foreach ($all as $r) {
            fputcsv($out, [
                $this->safe((string) $r['name']), $this->safe((string) ($r['email'] ?? '')), $this->safe((string) ($r['phone'] ?? '')), $r['source'], $r['stage'] ?? '',
                $r['score'] ?? '', $r['band'] ?? '', $this->safe(implode('; ', array_map(fn ($x) => $x['label'].' ('.$x['points'].')', $r['reasons']))),
                $r['visits'], $this->safe((string) ($r['agent'] ?? '')), substr((string) $r['received_at'], 0, 10), $r['answered'] ? 'Yes' : 'No', $r['next'],
            ], ',', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** Spreadsheet programs run cells that start with = + - @ as formulas; quote them. */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * The vendor's report as a one-page PDF: counts, recent weeks, how keen buyers are, feedback.
     * Never an email or phone number. Names only when the agency lets the seller see them.
     */
    public function pdf(Listing $listing): string
    {
        $report = app(InspectionReport::class)->for($listing);
        $bands = Enquiry::acrossAgencies()->where('listing_id', $listing->id)->whereNotNull('score_band')->selectRaw('score_band, count(*) as n')->groupBy('score_band')->pluck('n', 'score_band');
        $pdf = new SimplePdf;
        $y = 60;
        $pdf->text(50, $y, 'Buyer report: '.$listing->displayAddress(), 15, true);
        $pdf->text(50, $y += 20, 'From '.Brand::name().', '.now('Australia/Sydney')->format('j M Y').'.', 9);
        $pdf->text(50, $y += 30, 'So far', 12, true);
        $t = $report['totals'];
        $pdf->text(50, $y += 18, "{$t['enquiries']} enquiries · {$t['inspections']} inspections held · {$t['attendees']} visits · {$t['repeat']} came back", 10);
        $pdf->text(50, $y += 16, 'How keen buyers are: '.(int) ($bands['hot'] ?? 0).' very keen, '.(int) ($bands['warm'] ?? 0).' interested, '.(int) ($bands['cold'] ?? 0).' not yet', 10);
        $pdf->text(50, $y += 30, 'Recent weeks', 12, true);
        $pdf->text(50, $y += 18, 'Week', 9, true)->textRight(330, $y, 'Enquiries', 9, true)->textRight(410, $y, 'Inspections', 9, true)->textRight(480, $y, 'Visits', 9, true)->textRight(545, $y, 'Offers', 9, true);
        $pdf->line(50, $y + 5, 545, $y + 5);
        foreach (array_slice($report['weeks'], 0, 8) as $w) {
            $pdf->text(50, $y += 15, $w['week'], 9)->textRight(330, $y, (string) $w['enquiries'], 9)->textRight(410, $y, (string) $w['inspections'], 9)->textRight(480, $y, (string) $w['attendees'], 9)->textRight(545, $y, (string) $w['offers'], 9);
        }
        $pdf->text(50, $y += 30, 'What buyers said', 12, true);
        $pdf->text(50, $y += 18, implode(' · ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($report['opinions']), $report['opinions'])), 9);
        $pdf->text(50, $y += 14, 'Price: '.implode(' · ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($report['prices']), $report['prices'])), 9);
        foreach (array_slice($report['comments'], 0, 6) as $c) {
            $pdf->text(50, $y += 14, '"'.mb_strimwidth($c, 0, 110, '…').'"', 9);
        }
        $pdf->text(50, $y += 30, 'Offers', 12, true);
        $o = $report['offers'];
        $pdf->text(50, $y += 18, "{$o['count']} offers, {$o['open']} open".($o['highest'] !== null ? ", highest {$o['highest']}" : '').'. '.$o['status'], 9);
        if ($listing->agency_id === null || $listing->show_buyer_names_to_seller) {
            // Private sellers: only buyers who shared their name. Agency listings: everyone, as the agency chose.
            $names = InspectionAttendance::query()->with('contact')->where('listing_id', $listing->id)->when($listing->agency_id === null, fn ($q) => $q->where('share_with_seller', true))
                ->get()->groupBy('contact_id')->map(fn ($g) => ($g->first()?->contact?->displayName() ?? 'Buyer').($g->count() > 1 ? " ({$g->count()} visits)" : ''))->values();
            if ($names->isNotEmpty() && $y < 760) {
                $pdf->text(50, $y += 30, 'Who came', 12, true);
                $line = '';
                foreach ($names->take(40) as $name) {
                    if (mb_strlen($line.$name) > 100) {
                        $pdf->text(50, $y += 14, rtrim($line, ', '), 9);
                        $line = '';
                        if ($y > 800) {
                            break;
                        }
                    }
                    $line .= $name.', ';
                }
                if ($line !== '') {
                    $pdf->text(50, $y += 14, rtrim($line, ', ').($names->count() > 40 ? ' and '.($names->count() - 40).' more' : ''), 9);
                }
            }
        }

        return $pdf->output();
    }
}
