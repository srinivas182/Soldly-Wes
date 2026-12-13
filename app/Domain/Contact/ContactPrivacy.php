<?php

namespace App\Domain\Contact;

use App\Domain\Billing\Models\Order;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * The person's own SoldSolo account, if they have one (Sprint 20.2).
     */
    public function account(string $query): ?User
    {
        $query = trim($query);
        if (str_contains($query, '@')) {
            return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($query)])->first();
        }
        $phone = Phone::normalise($query);

        return $phone === null ? null : User::query()->whereNotNull('phone')->get()->first(fn (User $u) => Phone::normalise((string) $u->phone) === $phone);
    }

    /**
     * Questions and demo or trial requests sent from SoldSolo's own website (Sprint 20.2).
     *
     * @return Collection<int, PartnerEnquiry>
     */
    public function websiteEnquiries(string $query): Collection
    {
        $query = trim($query);
        if (str_contains($query, '@')) {
            return PartnerEnquiry::query()->whereRaw('lower(email) = ?', [mb_strtolower($query)])->orderBy('id')->get();
        }
        $phone = Phone::normalise($query);

        return $phone === null ? collect() : PartnerEnquiry::query()->whereNotNull('phone')->orderBy('id')->get()->filter(fn (PartnerEnquiry $e) => Phone::normalise((string) $e->phone) === $phone)->values();
    }

    /**
     * Payments the person made: kept for five years after a deletion request because tax law
     * requires it (Australian Privacy Principle 11.2 allows this).
     *
     * @return Collection<int, Order>
     */
    public function orders(string $query, ?User $account): Collection
    {
        $email = str_contains($query, '@') ? mb_strtolower(trim($query)) : null;

        return Order::query()
            ->where(fn ($q) => $q->when($account !== null, fn ($q) => $q->where('user_id', $account?->id))
                ->when($email !== null, fn ($q) => $q->orWhereRaw('lower(buyer_email) = ?', [$email])))
            ->when($account === null && $email === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('id')->get();
    }

    /**
     * Why the person's account cannot be deleted yet, or null when it can.
     */
    public function accountBlocker(?User $account): ?string
    {
        if ($account === null) {
            return null;
        }
        if ($account->isPlatformStaff()) {
            return 'This is a '.Brand::name().' staff account. Remove their staff access with soldly:admin --revoke first.';
        }
        if ($account->agencies()->exists()) {
            return 'This person is on an agency team. Ask the agency to remove them from the team first.';
        }
        $open = Listing::acrossAgencies()->where('seller_id', $account->id)
            ->whereIn('status', [ListingStatus::PendingApproval->value, ListingStatus::Active->value, ListingStatus::UnderOffer->value])->count();

        return $open > 0 ? "This person has {$open} listing(s) waiting for approval, live or under offer. Withdraw them first." : null;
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
        $account = $this->account($query);
        $this->audit->log('privacy.exported', null, [], ['contacts' => $ids->all(), 'account' => $account?->id], $by);

        return [
            'exported_at' => now()->toIso8601String(),
            'request' => $query,
            'account' => $account === null ? null : [
                'name' => $account->name, 'email' => $account->email, 'phone' => $account->phone,
                'created_at' => $account->created_at?->toIso8601String(), 'last_login_at' => $account->last_login_at?->toIso8601String(),
                'signs_in_with_google' => $account->google_id !== null,
            ],
            'listings' => $account === null ? [] : Listing::acrossAgencies()->where('seller_id', $account->id)->orderBy('id')->get()->map(fn (Listing $l) => [
                'address' => $l->displayAddress(), 'status' => $l->status->value, 'headline' => $l->headline, 'price' => $l->price_display,
                'created_at' => $l->created_at?->toIso8601String(), 'listed_at' => $l->listed_at?->toIso8601String(),
            ])->all(),
            'payments' => $this->orders($query, $account)->map(fn (Order $o) => [
                'reference' => $o->public_id, 'status' => $o->status->value, 'name' => $o->buyer_name, 'email' => $o->buyer_email,
                'total' => number_format($o->total_cents / 100, 2), 'refunded' => number_format((int) $o->refunded_cents / 100, 2), 'paid_at' => $o->paid_at?->toIso8601String(),
            ])->all(),
            'saved_searches' => $account === null ? [] : DB::table('buyer_searches')->where('user_id', $account->id)
                ->get(['name', 'property_types', 'min_price', 'max_price', 'min_bedrooms', 'frequency', 'channels', 'created_at', 'stopped_at'])->toArray(),
            'website_enquiries' => $this->websiteEnquiries($query)->map(fn (PartnerEnquiry $e) => [
                'type' => $e->type->value, 'name' => $e->name, 'email' => $e->email, 'phone' => $e->phone, 'agency' => $e->agency_name, 'message' => $e->message, 'received_at' => $e->created_at->toIso8601String(),
            ])->all(),
            'contacts' => $contacts->map(fn (Contact $c) => [
                'name' => $c->name, 'email' => $c->email, 'mobile' => $c->mobile, 'kind' => $c->kind, 'source' => $c->source,
                'held_by' => $c->owner_user_id !== null ? 'A private seller on '.Brand::name() : 'Agency #'.$c->agency_id,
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
     * Sprint 20.2: also the person's account (with their saved searches, alerts and the records it
     * owns) and their website enquiries. Payments are kept for five years for tax law.
     *
     * @return array{contacts: int, enquiries: int, website_enquiries: int, account: bool, payments_kept: int}
     */
    public function erase(string $query, User $by): array
    {
        $contacts = $this->find($query);
        $enquiries = $this->enquiries($query);
        $website = $this->websiteEnquiries($query);
        $account = $this->account($query);
        if (($blocker = $this->accountBlocker($account)) !== null) {
            throw ValidationException::withMessages(['q' => $blocker]);
        }
        $kept = $this->orders($query, $account)->count();
        DB::transaction(function () use ($contacts, $enquiries, $website, $account): void {
            PartnerEnquiry::query()->whereIn('id', $website->pluck('id'))->delete();
            if ($account !== null) {
                DB::table('sessions')->where('user_id', $account->id)->delete();
                $account->delete();
            }
            DB::table('contact_import_items')->whereIn('contact_id', $contacts->pluck('id'))->update(['previous' => null]);
            Contact::withTrashed()->whereIn('merged_into_id', $contacts->pluck('id'))->update(['merged_into_id' => null]);
            // Contacts are soft-deleted in everyday use; a privacy request removes them for good,
            // and with them their conversations, messages, bookings, requests and attendances.
            Contact::withTrashed()->whereIn('id', $contacts->pluck('id'))->forceDelete();
            Enquiry::acrossAgencies()->whereIn('id', $enquiries->pluck('id'))->update(['name' => 'Deleted on request', 'email' => null, 'phone' => null, 'message' => null, 'meta' => null]);
        });
        $this->audit->log('privacy.erased', null, [], ['contacts' => $contacts->count(), 'enquiries' => $enquiries->count(), 'website_enquiries' => $website->count(), 'account' => $account !== null], $by);

        return ['contacts' => $contacts->count(), 'enquiries' => $enquiries->count(), 'website_enquiries' => $website->count(), 'account' => $account !== null, 'payments_kept' => $kept];
    }
}
