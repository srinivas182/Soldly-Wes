<?php

namespace App\Domain\Crm;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;
use Illuminate\Support\Carbon;

/**
 * SoldSolo's changes to the agency's CRM (Sprint 14.1). Contacts, listings, prospects and notes are
 * synced; enquiries, open-home visits, offers and sale dates go in as notes.
 */
class CrmConsumer implements OutboxConsumer
{
    private const EVENTS = [
        'contact.changed', 'contact.deleted', 'deal.changed', 'note.added', 'task.changed',
        'listing.created', 'listing.updated', 'listing.status_changed',
        'enquiry.received', 'inspection.checked_in', 'offer.submitted', 'offer.accepted', 'sale.unconditional', 'sale.settled',
    ];

    public function __construct(private readonly CrmSync $sync) {}

    public function key(): string
    {
        return 'crm';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->agency_id !== null && in_array($event->event_type, self::EVENTS, true)
            && CrmConnection::query()->where('agency_id', $event->agency_id)->whereIn('status', CrmConnection::LIVE)->exists();
    }

    public function handle(OutboxEvent $event): void
    {
        foreach (CrmConnection::query()->where('agency_id', $event->agency_id)->whereIn('status', CrmConnection::LIVE)->get() as $c) {
            try {
                $this->one($c, $event);
                $this->sync->ok($c);
            } catch (CrmUnavailable $e) {
                $this->sync->failing($c, $e->getMessage());

                throw $e; // the outbox tries again later
            }
        }
    }

    private function one(CrmConnection $c, OutboxEvent $event): void
    {
        $payload = $event->payload ?? [];
        $id = $event->aggregate_id;
        match ($event->event_type) {
            'contact.changed' => $this->sync->push($c, 'contact', $id),
            'contact.deleted' => $this->sync->deletedHere($c, 'contact', $id),
            'deal.changed' => $this->sync->push($c, 'deal', $id),
            'task.changed' => $this->sync->push($c, 'task', $id),
            'note.added' => ($note = PipelineActivity::query()->find($id)) !== null ? $this->sync->pushNote($c, $note) : null,
            // Sold history brought from an old system is never written back to a CRM (Sprint 34.1).
            'listing.created', 'listing.updated', 'listing.status_changed' => Listing::acrossAgencies()->find($id)?->isImportedHistory() === true ? null : $this->sync->push($c, 'listing', $id),
            'enquiry.received' => $this->enquiry($c, $id),
            'inspection.checked_in' => $this->attended($c, (int) ($payload['attendance_id'] ?? 0)),
            'offer.submitted', 'offer.accepted' => $this->offer($c, $id, $event->event_type === 'offer.accepted'),
            'sale.unconditional', 'sale.settled' => $this->sale($c, $id, $event->event_type === 'sale.settled'),
            default => null,
        };
    }

    private function enquiry(CrmConnection $c, int $id): void
    {
        $e = Enquiry::query()->withoutGlobalScopes()->find($id);
        if ($e === null) {
            return;
        }
        $listing = Listing::acrossAgencies()->whereKey($e->listing_id)->first();
        $contact = $this->contact($c, $e->email, $e->phone);
        $source = $e->source->label();
        $this->sync->activity($c, $contact, $listing, "Enquiry ({$source}) from {$e->name} about ".($listing?->displayAddress() ?? 'a listing').': '.trim((string) $e->message));
    }

    private function attended(CrmConnection $c, int $attendanceId): void
    {
        $a = InspectionAttendance::query()->find($attendanceId);
        if ($a === null) {
            return;
        }
        $listing = Listing::acrossAgencies()->whereKey($a->listing_id)->first();
        $this->sync->activity($c, Contact::query()->find($a->contact_id), $listing, 'Came to the open home at '.($listing?->displayAddress() ?? 'a listing').' on '.Carbon::now('Australia/Sydney')->format('j M Y').'.'
            .($a->interest !== null ? ' Interest: '.$a->interest.'.' : ''));
    }

    private function offer(CrmConnection $c, int $id, bool $accepted): void
    {
        $o = Offer::query()->withoutGlobalScopes()->with('current')->find($id);
        if ($o === null) {
            return;
        }
        $listing = Listing::acrossAgencies()->whereKey($o->listing_id)->first();
        $price = $o->current?->price_cents !== null ? '$'.number_format(intdiv((int) $o->current->price_cents, 100)) : 'an amount';
        $this->sync->activity($c, Contact::query()->find($o->contact_id), $listing, ($accepted ? 'Offer accepted: ' : 'Offer made: ').$price.' for '.($listing?->displayAddress() ?? 'a listing').'.');
    }

    private function sale(CrmConnection $c, int $saleId, bool $settled): void
    {
        $listingId = Sale::query()->withoutGlobalScopes()->whereKey($saleId)->value('listing_id');
        $listing = $listingId !== null ? Listing::acrossAgencies()->whereKey((int) $listingId)->first() : null;
        if ($listing === null) {
            return;
        }
        if ($c->sendsOut('listing')) {
            $this->sync->push($c, 'listing', $listing->id);
        }
        $this->sync->activity($c, null, $listing, ($settled ? 'Settled on ' : 'Sale unconditional on ').Carbon::now('Australia/Sydney')->format('j M Y').'.'
            .($listing->sold_price_disclosed && $listing->sold_price !== null ? ' Price $'.number_format((int) $listing->sold_price).'.' : ''));
    }

    private function contact(CrmConnection $c, ?string $email, ?string $phone): ?Contact
    {
        $q = Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id');
        if ($email !== null && $email !== '' && ($m = (clone $q)->whereRaw('lower(email) = ?', [strtolower($email)])->first()) !== null) {
            return $m;
        }
        $mobile = Phone::normalise($phone);

        return $mobile !== null ? $q->where('mobile', $mobile)->first() : null;
    }
}
