<?php

namespace App\Domain\Contact\Workspace;

use App\Domain\Booking\Booking;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Plans\PlanEnrolment;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every touch with a contact, newest first (Sprint 33.1): messages, calls and notes, open homes,
 * offers, email campaigns, deals, purchases and consent. Built from the records themselves, so it
 * is never out of step.
 */
class ContactTimeline
{
    public const LIMIT = 100;

    /**
     * @return list<array{at: string, kind: string, title: string, detail: string|null, href: string|null}>
     */
    public function for(Contact $contact, string $area = 'agent', ?int $viewerId = null): array
    {
        $items = [];
        $add = function (?Carbon $at, string $kind, string $title, ?string $detail = null, ?string $href = null) use (&$items): void {
            if ($at !== null) {
                $items[] = ['at' => $at->toIso8601String(), 'kind' => $kind, 'title' => $title, 'detail' => $detail !== null ? Str::limit(trim($detail), 240) : null, 'href' => $href];
            }
        };
        $address = fn (object $row): string => trim(trim(($row->street_number ?? '').' '.($row->street_name ?? '')).', '.($row->suburb_name ?? ''), ', ');

        $add($contact->first_contact_at ?? $contact->created_at, 'added', $contact->first_contact_at !== null ? 'First contact (old system)' : 'Added to '.Brand::name(), 'From '.str_replace('_', ' ', $contact->source));

        foreach (ContactActivity::query()->with('user:id,name')->where('contact_id', $contact->id)->latest('happened_at')->limit(self::LIMIT)->get() as $a) {
            $title = (ContactActivity::KINDS[$a->kind] ?? ContactActivity::HISTORY_KINDS[$a->kind] ?? ucfirst($a->kind)).($a->outcome !== null ? ': '.strtolower(ContactActivity::OUTCOMES[$a->outcome] ?? $a->outcome) : '');
            $add($a->happened_at, $a->kind, $title.($a->user !== null ? " ({$a->user->name})" : ''), $a->body);
        }

        $messages = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.contact_id', $contact->id)->where('messages.direction', '!=', 'note')
            ->orderByDesc('messages.created_at')->limit(self::LIMIT)
            ->get(['messages.created_at', 'messages.direction', 'messages.channel', 'messages.body', 'messages.meta', 'conversations.id as conversation_id']);
        foreach ($messages as $m) {
            $channel = ['sms' => 'Text', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'portal' => 'Portal enquiry', 'web' => 'Website enquiry'][$m->channel] ?? 'Message';
            $plan = is_string($m->meta) && str_contains($m->meta, '"plan_enrolment"') ? ' by a follow-up plan' : ''; // Sprint 33.4
            $add(Carbon::parse($m->created_at), 'message', $m->direction === 'in' ? "{$channel} from them" : "{$channel} sent{$plan}", $m->body, "/{$area}/inbox/{$m->conversation_id}");
        }

        $bookings = DB::table('inspection_bookings')->join('inspections', 'inspections.id', '=', 'inspection_bookings.inspection_id')
            ->join('listings', 'listings.id', '=', 'inspections.listing_id')->where('inspection_bookings.contact_id', $contact->id)
            ->get(['inspection_bookings.status', 'inspection_bookings.created_at', 'inspections.starts_at', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        foreach ($bookings as $b) {
            $add(Carbon::parse($b->created_at), 'inspection', 'Booked an inspection: '.$address($b), 'For '.Carbon::parse($b->starts_at)->setTimezone('Australia/Sydney')->format('D j M, g:ia')
                .($b->status === 'no_show' ? ' (did not come)' : ($b->status === 'cancelled' ? ' (cancelled)' : '')));
        }
        $attended = DB::table('inspection_attendances')->join('listings', 'listings.id', '=', 'inspection_attendances.listing_id')->where('inspection_attendances.contact_id', $contact->id)
            ->get(['inspection_attendances.checked_in_at', 'inspection_attendances.followed_up_at', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        foreach ($attended as $a) {
            $add(Carbon::parse($a->checked_in_at), 'inspection', 'Came to an open home: '.$address($a), $a->followed_up_at === null ? 'Not followed up yet' : 'Followed up');
        }

        $offers = DB::table('offers')->join('listings', 'listings.id', '=', 'offers.listing_id')->where('offers.contact_id', $contact->id)
            ->get(['offers.status', 'offers.created_at', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        foreach ($offers as $o) {
            $add(Carbon::parse($o->created_at), 'offer', 'Made an offer: '.$address($o), 'Now '.str_replace('_', ' ', $o->status));
        }

        $sales = DB::table('sales')->join('listings', 'listings.id', '=', 'sales.listing_id')->where('sales.buyer_contact_id', $contact->id)
            ->get(['sales.status', 'sales.created_at', 'sales.settled_at', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        foreach ($sales as $s) {
            $add(Carbon::parse($s->settled_at ?? $s->created_at), 'sale', ($s->settled_at !== null ? 'Bought and settled: ' : 'Buying: ').$address($s));
        }

        $emails = DB::table('campaign_recipients')->join('campaign_items', 'campaign_items.id', '=', 'campaign_recipients.campaign_item_id')
            ->join('campaigns', 'campaigns.id', '=', 'campaign_items.campaign_id')->join('listings', 'listings.id', '=', 'campaigns.listing_id')
            ->where('campaign_recipients.contact_id', $contact->id)->whereNotNull('campaign_recipients.sent_at')->orderByDesc('campaign_recipients.sent_at')->limit(30)
            ->get(['campaign_recipients.sent_at', 'campaign_recipients.opened_at', 'campaign_recipients.clicked_at', 'campaigns.moment', 'listings.street_number', 'listings.street_name', 'listings.suburb_name']);
        foreach ($emails as $e) {
            $what = str_replace('_', ' ', ucfirst((string) $e->moment)).' email: '.$address($e);
            $add(Carbon::parse($e->sent_at), 'campaign', $what, $e->clicked_at !== null ? 'Opened and clicked' : ($e->opened_at !== null ? 'Opened' : null));
        }

        // Emails from agents' own mailboxes (Sprint 33.6); private threads only for their owner.
        foreach (DB::table('contact_emails')->join('users', 'users.id', '=', 'contact_emails.user_id')->where('contact_emails.contact_id', $contact->id)
            ->where(fn ($q) => $q->where('contact_emails.private', false)->when($viewerId !== null, fn ($q) => $q->orWhere('contact_emails.user_id', $viewerId)))
            ->orderByDesc('contact_emails.sent_at')->limit(self::LIMIT)->get(['contact_emails.direction', 'contact_emails.subject', 'contact_emails.snippet', 'contact_emails.sent_at', 'contact_emails.private', 'users.name']) as $e) {
            $add(Carbon::parse($e->sent_at), 'email', ($e->direction === 'in' ? "Email from them to {$e->name}" : "Email from {$e->name}").($e->private ? ' (private)' : '').($e->subject !== null && $e->subject !== '' ? ': '.$e->subject : ''), $e->snippet);
        }
        foreach (PlanEnrolment::query()->with('plan:id,name')->where('contact_id', $contact->id)->latest('started_at')->limit(20)->get() as $e) { // Sprint 33.4
            $add($e->started_at, 'plan', 'Started follow-up plan: '.$e->plan->name, $e->status === 'stopped' ? 'Stopped: '.$e->stop_reason : ($e->status === 'done' ? 'Finished' : null));
        }
        foreach (Booking::query()->where('contact_id', $contact->id)->latest('starts_at')->limit(30)->get() as $b) { // Sprint 33.3
            $add($b->created_at, 'booking', 'Booked a '.strtolower($b->label()).' for '.$b->when(), $b->status === 'booked' ? $b->notes : 'Now '.str_replace('_', ' ', $b->status));
        }
        foreach (PipelineDeal::query()->withoutGlobalScopes()->where('contact_id', $contact->id)->get() as $d) {
            $add($d->created_at, 'deal', 'Deal: '.$d->address, 'Now '.strtolower(PipelineDeal::STAGES[$d->stage] ?? $d->stage), "/{$area}/pipeline/{$d->id}");
        }

        foreach ($contact->consents()->get() as $c) {
            $add($c->given_at, 'consent', 'Agreed to '.($c->channel !== null ? "{$c->channel} " : '').$c->purpose, $c->source);
            $add($c->withdrawn_at, 'consent', 'Withdrew '.($c->channel !== null ? "{$c->channel} " : '').$c->purpose);
        }
        $add($contact->opted_out_at, 'consent', 'Opted out of marketing');

        usort($items, fn (array $a, array $b) => strcmp($b['at'], $a['at']) ?: (($a['kind'] === 'added') <=> ($b['kind'] === 'added'))); // "added" is always the first thing

        return array_slice($items, 0, self::LIMIT);
    }
}
