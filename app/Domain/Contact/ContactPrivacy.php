<?php

namespace App\Domain\Contact;

use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Privacy requests from the admin area (Australian Privacy Principles 12 and 13, and deletion on
 * request): find everything SoldSolo holds about one person, across every agency and private sale,
 * export it, or delete it.
 */
class ContactPrivacy
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Contacts matching an email address or a phone number, across every owner.
     *
     * @return Collection<int, Contact>
     */
    public function find(string $query): Collection
    {
        $query = trim($query);
        $email = str_contains($query, '@') ? mb_strtolower($query) : null;
        $phone = $email === null ? Phone::normalise($query) : null;
        if ($email === null && $phone === null) {
            return collect();
        }

        return Contact::withTrashed()
            ->when($email !== null, fn ($q) => $q->where('email', $email))
            ->when($phone !== null, fn ($q) => $q->where('mobile', $phone))
            ->orderBy('id')->get();
    }

    /**
     * Older enquiry records (kept for portal de-duplication) for the same person.
     *
     * @return Collection<int, Enquiry>
     */
    public function enquiries(string $query): Collection
    {
        $query = trim($query);
        if (str_contains($query, '@')) {
            return Enquiry::acrossAgencies()->whereRaw('lower(email) = ?', [mb_strtolower($query)])->get();
        }
        $phone = Phone::normalise($query);
        if ($phone === null) {
            return collect();
        }

        return Enquiry::acrossAgencies()->whereNotNull('phone')->get()->filter(fn (Enquiry $e) => Phone::normalise($e->phone) === $phone)->values();
    }

    /**
     * Everything held about the person, as plain data for a JSON download.
     *
     * @return array<string, mixed>
     */
    public function export(string $query, User $by): array
    {
        $contacts = $this->find($query);
        $ids = $contacts->pluck('id');
        $conversations = Conversation::query()->with(['listing'])->whereIn('contact_id', $ids)->orderBy('id')->get();
        $messages = Message::query()->whereIn('conversation_id', $conversations->pluck('id'))->where('direction', '!=', 'note')->orderBy('id')->get()->groupBy('conversation_id');
        $this->audit->log('privacy.exported', null, [], ['contacts' => $ids->all()], $by);

        return [
            'exported_at' => now()->toIso8601String(),
            'request' => $query,
            'contacts' => $contacts->map(fn (Contact $c) => [
                'name' => $c->name, 'email' => $c->email, 'mobile' => $c->mobile, 'kind' => $c->kind, 'source' => $c->source,
                'held_by' => $c->owner_user_id !== null ? 'A private seller on SoldSolo' : 'Agency #'.$c->agency_id,
                'created_at' => $c->created_at?->toIso8601String(),
                'opted_out_at' => $c->opted_out_at?->toIso8601String(),
                'consents' => DB::table('contact_consents')->where('contact_id', $c->id)->get(['channel', 'purpose', 'given_at', 'source', 'notice_version', 'withdrawn_at'])->all(),
            ])->all(),
            'conversations' => $conversations->map(fn (Conversation $c) => [
                'about' => $c->listing?->displayAddress(),
                'started_at' => $c->created_at?->toIso8601String(),
                'messages' => $messages->get($c->id, collect())->map(fn (Message $m) => [
                    'at' => $m->created_at->toIso8601String(), 'from' => $m->direction === 'in' ? 'You' : ($m->sender_kind === 'ai' ? 'AI assistant' : 'Seller or agent'), 'channel' => $m->channel, 'body' => $m->body,
                ])->values()->all(),
            ])->all(),
            'inspection_bookings' => InspectionBooking::query()->whereIn('contact_id', $ids)->get(['inspection_id', 'status', 'people', 'created_at'])->toArray(),
            'inspection_requests' => InspectionRequest::query()->whereIn('contact_id', $ids)->get(['listing_id', 'preferred_times', 'status', 'created_at'])->toArray(),
            'inspection_attendances' => InspectionAttendance::query()->whereIn('contact_id', $ids)->get(['inspection_id', 'checked_in_at', 'share_with_seller', 'feedback'])->toArray(),
            'enquiries' => $this->enquiries($query)->map(fn (Enquiry $e) => ['name' => $e->name, 'email' => $e->email, 'phone' => $e->phone, 'message' => $e->message, 'received_at' => $e->received_at->toIso8601String()])->all(),
        ];
    }

    /**
     * Delete the person: contacts (with their conversations, bookings and attendances), import
     * history and older enquiry records. The audit log keeps only that a deletion happened.
     *
     * @return array{contacts: int, enquiries: int}
     */
    public function erase(string $query, User $by): array
    {
        $contacts = $this->find($query);
        $enquiries = $this->enquiries($query);
        DB::transaction(function () use ($contacts, $enquiries): void {
            DB::table('contact_import_items')->whereIn('contact_id', $contacts->pluck('id'))->update(['previous' => null]);
            Contact::withTrashed()->whereIn('merged_into_id', $contacts->pluck('id'))->update(['merged_into_id' => null]);
            // Contacts are soft-deleted in everyday use; a privacy request removes them for good,
            // and with them their conversations, messages, bookings, requests and attendances.
            Contact::withTrashed()->whereIn('id', $contacts->pluck('id'))->forceDelete();
            Enquiry::acrossAgencies()->whereIn('id', $enquiries->pluck('id'))->update(['name' => 'Deleted on request', 'email' => null, 'phone' => null, 'message' => null, 'meta' => null]);
        });
        $this->audit->log('privacy.erased', null, [], ['contacts' => $contacts->count(), 'enquiries' => $enquiries->count()], $by);

        return ['contacts' => $contacts->count(), 'enquiries' => $enquiries->count()];
    }
}
