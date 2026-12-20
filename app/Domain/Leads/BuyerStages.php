<?php

namespace App\Domain\Leads;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;

/**
 * Where each buyer is with a home (Sprint 50.5): New, Contacted, Inspected, Offer made, Bought or Lost. Buyers move
 * themselves from what actually happened (a reply, an inspection check-in, an offer, an accepted offer); agents can
 * also move a card, and a buyer never moves backwards except to Lost. Kept on the enquiry's meta, so no new table.
 */
final class BuyerStages
{
    public const STAGES = ['new' => 'New', 'contacted' => 'Contacted', 'inspected' => 'Inspected', 'offer' => 'Offer made', 'bought' => 'Bought', 'lost' => 'Lost'];

    private const ORDER = ['new' => 0, 'contacted' => 1, 'inspected' => 2, 'offer' => 3, 'bought' => 4];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The stage for each enquiry, by id, with the offers looked up in one go.
     *
     * @param  iterable<Enquiry>  $enquiries
     * @return array<int, string>
     */
    public function forEnquiries(iterable $enquiries): array
    {
        $list = collect($enquiries);
        $pairs = $list->map(fn (Enquiry $e) => [$e->listing_id, isset($e->meta['contact_id']) ? (int) $e->meta['contact_id'] : null])->filter(fn ($p) => $p[0] !== null && $p[1] !== null);
        $offers = $pairs->isEmpty() ? collect() : Offer::query()->withoutGlobalScopes()
            ->whereIn('listing_id', $pairs->pluck(0)->unique()->all())->whereIn('contact_id', $pairs->pluck(1)->unique()->all())
            ->get(['listing_id', 'contact_id', 'status'])->groupBy(fn (Offer $o) => $o->listing_id.':'.$o->contact_id);

        $stages = [];
        foreach ($list as $e) {
            $key = $e->listing_id.':'.($e->meta['contact_id'] ?? '');
            /** @var list<string> $statuses */
            $statuses = array_values(array_map('strval', $offers->get($key)?->pluck('status')->all() ?? []));
            $stages[(int) $e->id] = $this->stage($e, $statuses);
        }

        return $stages;
    }

    /** @param  list<string>  $offerStatuses */
    public function stage(Enquiry $e, array $offerStatuses = []): string
    {
        $manual = $e->meta['buyer_stage'] ?? null;
        if ($manual === 'lost') {
            return 'lost';
        }
        $derived = match (true) {
            in_array('accepted', $offerStatuses, true) => 'bought',
            $offerStatuses !== [] => 'offer',
            $this->inspected($e) => 'inspected',
            $e->first_replied_at !== null => 'contacted',
            default => 'new',
        };

        return is_string($manual) && isset(self::ORDER[$manual]) && self::ORDER[$manual] > self::ORDER[$derived] ? $manual : $derived;
    }

    public function move(Enquiry $e, string $stage, User $by): void
    {
        abort_unless(array_key_exists($stage, self::STAGES), 422);
        $from = $e->meta['buyer_stage'] ?? null;
        // Every enquiry this buyer made about this home moves together, so the board shows one card per buyer.
        $same = isset($e->meta['contact_id']) ? Enquiry::acrossAgencies()->where('listing_id', $e->listing_id)->where('meta->contact_id', (int) $e->meta['contact_id'])->get() : collect([$e]);
        foreach ($same->push($e)->unique('id') as $one) {
            $one->forceFill(['meta' => [...($one->meta ?? []), 'buyer_stage' => $stage, 'buyer_stage_at' => now()->toIso8601String()]])->save();
        }
        $this->audit->log('buyer.stage_changed', $e, ['buyer_stage' => $from], ['buyer_stage' => $stage], $by);
    }

    private function inspected(Enquiry $e): bool
    {
        $stage = $e->meta['stage'] ?? null;

        return $stage === 'attended'
            || ($e->source === EnquirySource::PrivateInspection && $stage === null)
            || (int) ($e->meta['inspections'] ?? 0) > 0;
    }
}
