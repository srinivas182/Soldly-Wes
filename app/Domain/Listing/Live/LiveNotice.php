<?php

namespace App\Domain\Listing\Live;

use App\Domain\Contact\Phone;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Syndication\PortalStatus;
use App\Support\Brand;
use Throwable;

/**
 * "Your listing is live" (Sprint 71.4, Wes's minutes point 5): the panel on the seller's home the first time they
 * come back after approval, and the text that goes with the email.
 */
class LiveNotice
{
    /** The panel shows for this many days after approval, until the seller closes it. */
    public const DAYS = 14;

    public function __construct(
        private readonly PublicListings $public,
        private readonly PortalStatus $portals,
        private readonly TwilioClient $twilio,
    ) {}

    /**
     * @return array{address: string, photo: string|null, url: string, live_since: string, portals: list<array{name: string, status: string, label: string, ad_url: string|null}>, open_home_url: string, sign_url: string}|null
     */
    public function panel(Listing $listing, ?ListingReview $review): ?array
    {
        if ($listing->seller_id === null || $listing->live_seen_at !== null || $listing->status !== ListingStatus::Active
            || $review === null || $review->status !== ReviewStatus::Approved || $review->reviewed_at === null
            || $review->reviewed_at->lt(now()->subDays(self::DAYS))) {
            return null;
        }

        return [
            'address' => $listing->displayAddress(),
            'photo' => $this->public->card($listing)['photo'],
            'url' => $this->public->absoluteUrl($listing),
            'live_since' => $review->reviewed_at->toIso8601String(),
            'portals' => array_map(fn (array $p) => ['name' => $p['name'], 'status' => $p['status'], 'label' => $p['label'], 'ad_url' => $p['ad_url']], $this->portals->for($listing)),
            'open_home_url' => '/seller/inspections',
            'sign_url' => "/seller/listings/{$listing->public_id}/edit#marketing",
        ];
    }

    public function seen(Listing $listing): void
    {
        $listing->forceFill(['live_seen_at' => now()])->save();
    }

    /** The text to the seller's mobile when their listing goes live. Quiet hours and missing numbers skip it; the email still goes. */
    public function text(Listing $listing): bool
    {
        $mobile = Phone::normalise($listing->seller?->phone);
        if (! Phone::isMobile($mobile) || ! $this->twilio->configured() || (string) config('messaging.twilio.sms_from') === '' || SmsRules::inQuietHours()) {
            return false;
        }
        $body = self::textBody($listing->displayAddress(), $this->public->absoluteUrl($listing));
        try {
            $this->twilio->send(['To' => (string) $mobile, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => $body]);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function textBody(string $address, string $url): string
    {
        return "Your listing for {$address} is live on ".Brand::name().": {$url} Share it, set an open home and print your QR sign from your account.";
    }
}
