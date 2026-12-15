<?php

namespace App\Domain\Sre;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Events socialrealestate.ai sends SoldSolo: plan changes, buyer enquiries and daily listing
 * statistics. Each event id is handled once.
 */
class SreEvents
{
    public const TYPES = ['account.plan_changed', 'enquiry.created', 'listing.stats', 'listing.updated', 'referral.paid'];

    /** Statuses SRE may set on a listing (Sprint 31.5). */
    public const STATUSES = ['active', 'under_offer', 'sold', 'withdrawn'];

    public function __construct(private readonly SreMemberships $memberships, private readonly ListingEnquiries $enquiries) {}

    /** Signature check: Soldly-Signature t=<unix>,v1=<hex>, within five minutes. */
    public static function verify(string $body, ?string $header, string $secret, ?int $now = null): bool
    {
        if ($secret === '' || $header === null || preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m) !== 1) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $m[1]) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return string what happened, for the response
     *
     * @throws ValidationException
     */
    public function handle(string $eventId, array $event): string
    {
        $type = (string) ($event['type'] ?? '');
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Unknown event type.']);
        }
        if (DB::table('partner_inbound_events')->where('partner', 'sre')->where('event_id', $eventId)->exists()) {
            return 'duplicate';
        }
        /** @var array<string, mixed> $data */
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];

        $result = match ($type) {
            'account.plan_changed' => $this->planChanged($data),
            'enquiry.created' => $this->enquiry($data, $eventId),
            'listing.updated' => $this->listingUpdated($data),
            'referral.paid' => $this->referralPaid($data, $eventId),
            default => $this->stats($data),
        };
        DB::table('partner_inbound_events')->insertOrIgnore(['partner' => 'sre', 'event_id' => $eventId, 'type' => $type, 'created_at' => now()]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function planChanged(array $data): string
    {
        $membership = SreMembership::query()->where('account_id', (string) ($data['account_id'] ?? ''))->first();
        if ($membership === null) {
            return 'not_linked'; // linked later through sign-in
        }
        $this->memberships->applyPlan($membership, $data);

        return 'updated';
    }

    /**
     * A member Soldly referred paid SRE (Sprint 43.3): counted on the monthly statement for Soldly's referral fee.
     *
     * @param  array<string, mixed>  $data
     */
    private function referralPaid(array $data, string $eventId): string
    {
        $valid = Validator::make($data, [
            'account_id' => ['required', 'string', 'max:80'],
            'referrer' => ['nullable', 'string', 'max:16'],
            'plan' => ['nullable', 'string', 'max:80'],
            'amount_cents' => ['required', 'integer', 'between:-10000000,10000000'],
            'paid_at' => ['required', 'date'],
        ])->validate();
        $paid = Carbon::parse((string) $valid['paid_at']);
        DB::table('sre_membership_referrals')->insertOrIgnore([
            'event_id' => $eventId, 'account_id' => $valid['account_id'], 'referrer' => $valid['referrer'] ?? null, 'plan' => $valid['plan'] ?? null,
            'amount_cents' => (int) $valid['amount_cents'], 'paid_at' => $paid->copy()->utc(), 'period' => $paid->copy()->setTimezone('Australia/Sydney')->format('Y-m'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return 'recorded';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function enquiry(array $data, string $eventId): string
    {
        $valid = Validator::make($data, [
            'listing_id' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:5000'],
        ])->validate();
        $listing = $this->listing((string) $valid['listing_id']);
        if ($listing === null) {
            return 'unknown_listing';
        }
        $this->enquiries->receive($listing, [
            'name' => (string) $valid['name'],
            'email' => (string) $valid['email'],
            'phone' => isset($valid['phone']) ? (string) $valid['phone'] : null,
            'message' => isset($valid['message']) ? (string) $valid['message'] : null,
        ], EnquirySource::SocialRealEstate, $eventId);

        return 'enquiry_saved';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function stats(array $data): string
    {
        $valid = Validator::make($data, [
            'listing_id' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'views' => ['integer', 'min:0'], 'saves' => ['integer', 'min:0'], 'shares' => ['integer', 'min:0'], 'video_plays' => ['integer', 'min:0'],
        ])->validate();
        $listing = $this->listing((string) $valid['listing_id']);
        $portal = Portal::query()->where('connector', 'sre')->value('id');
        if ($listing === null || $portal === null) {
            return 'unknown_listing';
        }
        DB::table('listing_portal_stats')->upsert([[
            'listing_id' => $listing->id, 'portal_id' => $portal, 'date' => $valid['date'],
            'views' => (int) ($valid['views'] ?? 0), 'saves' => (int) ($valid['saves'] ?? 0), 'shares' => (int) ($valid['shares'] ?? 0), 'video_plays' => (int) ($valid['video_plays'] ?? 0),
        ]], ['listing_id', 'portal_id', 'date'], ['views', 'saves', 'shares', 'video_plays']);

        return 'stats_saved';
    }

    /**
     * A change made on socialrealestate.ai comes back to the listing (Sprint 31.5): the price shown,
     * the status and a sold price. The newest change wins; an older one is ignored.
     *
     * @param  array<string, mixed>  $data
     */
    private function listingUpdated(array $data): string
    {
        $valid = Validator::make($data, [
            'listing_id' => ['required', 'string'],
            'changed_at' => ['required', 'date'],
            'price_display' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'sold_price' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
        ])->validate();
        $listing = $this->listing((string) $valid['listing_id']);
        if ($listing === null) {
            return 'unknown_listing';
        }
        $changedAt = Carbon::parse((string) $valid['changed_at']);
        if ($listing->updated_at !== null && $changedAt->lte($listing->updated_at)) {
            return 'older_than_soldly'; // Soldly's newer change stands, and goes back to SRE
        }

        $before = $listing->only(['price_display', 'status', 'sold_price']);
        if (array_key_exists('price_display', $valid) && $valid['price_display'] !== null) {
            $listing->price_display = (string) $valid['price_display'];
        }
        $status = isset($valid['status']) ? ListingStatus::from((string) $valid['status']) : null;
        if ($status !== null && $status !== $listing->status && ! $listing->status->canMoveTo($status)) {
            return 'status_not_allowed';
        }
        if ($status === ListingStatus::Sold) {
            $listing->sold_at ??= $changedAt;
            if (isset($valid['sold_price'])) {
                $listing->sold_price = (int) $valid['sold_price'];
            }
        }
        if ($status !== null && $status !== $listing->status) {
            $listing->moveTo($status); // saves the other changes too
        } elseif ($listing->isDirty()) {
            $listing->save();
        } else {
            return 'unchanged';
        }
        app(AuditLogger::class)->log('listing.changed_on_sre', $listing, $before, $listing->only(['price_display', 'status', 'sold_price']));

        return 'updated';
    }

    /** Only listings SRE may see (a member's) are accepted. */
    private function listing(string $publicId): ?Listing
    {
        $listing = Listing::acrossAgencies()->where('public_id', strtolower($publicId))->first();

        return $listing !== null && ($this->memberships->memberFor($listing) !== null || SreFeed::paidBySoldly($listing)) ? $listing : null;
    }
}
