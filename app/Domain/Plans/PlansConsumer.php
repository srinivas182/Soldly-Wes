<?php

namespace App\Domain\Plans;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;
use Illuminate\Support\Facades\DB;

/** Starts follow-up plans when something happens: an enquiry, an open-home visit, a settlement (Sprint 33.4). */
class PlansConsumer implements OutboxConsumer
{
    public function __construct(private readonly FollowUpPlans $plans) {}

    public function key(): string
    {
        return 'plans';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->agency_id !== null && in_array($event->event_type, ['enquiry.received', 'inspection.checked_in', 'sale.settled'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $agencyId = (int) $event->agency_id;
        $listingId = (int) ($event->payload['listing_id'] ?? 0);
        $agentId = $listingId > 0 ? DB::table('listings')->where('id', $listingId)->value('lead_agent_id') : null;
        $agentId = $agentId !== null ? (int) $agentId : null;
        [$trigger, $contactId] = match ($event->event_type) {
            'enquiry.received' => ['enquiry', DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('messages.enquiry_id', $event->aggregate_id)->value('conversations.contact_id')],
            'inspection.checked_in' => ['open_home', DB::table('inspection_attendances')->where('id', (int) ($event->payload['attendance_id'] ?? 0))->value('contact_id')],
            default => ['settled', DB::table('sales')->where('id', $event->aggregate_id)->value('buyer_contact_id')],
        };
        $contact = $contactId !== null ? Contact::query()->where('agency_id', $agencyId)->find((int) $contactId) : null;
        if ($contact === null && $trigger === 'enquiry') {
            $contact = $this->enquirer($agencyId, $event->aggregate_id); // the inbox may not have filed the message yet
        }
        if ($contact !== null) {
            $this->plans->trigger($agencyId, $trigger, $contact, $agentId, $listingId > 0 ? $listingId : null);
        }
    }

    private function enquirer(int $agencyId, int $enquiryId): ?Contact
    {
        $enquiry = DB::table('enquiries')->where('id', $enquiryId)->first(['email', 'phone']);
        if ($enquiry === null) {
            return null;
        }
        $q = Contact::query()->where('agency_id', $agencyId)->whereNull('merged_into_id');
        if (is_string($enquiry->email) && $enquiry->email !== '' && ($m = (clone $q)->whereRaw('lower(email) = ?', [strtolower($enquiry->email)])->first()) !== null) {
            return $m;
        }
        $mobile = Phone::normalise(is_string($enquiry->phone) ? $enquiry->phone : null);

        return $mobile !== null ? $q->where('mobile', $mobile)->first() : null;
    }
}
