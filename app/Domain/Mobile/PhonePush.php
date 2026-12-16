<?php

namespace App\Domain\Mobile;

use App\Domain\Booking\Notifications\BookingNotice;
use App\Domain\Buyer\Notifications\BriefReplyReceived;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Inspection\Notifications\InspectionUpdate;
use App\Domain\Inspection\Notifications\SellerChangedTimes;
use App\Domain\Leads\Notifications\AppraisalToClaim;
use App\Domain\Leads\Notifications\LeadAssigned;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Marketing\Notifications\NewEnquiryReceived;
use App\Domain\Mobile\Jobs\SendPhonePush;
use App\Domain\Mobile\Models\DeviceToken;
use App\Domain\Offer\Notifications\OfferConfirmRequest;
use App\Domain\Offer\Notifications\OfferForVendor;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Notifications\OfferRoundClosed;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Offer\Notifications\VendorMessage;
use App\Domain\Sale\Notifications\SaleMessageReceived;
use App\Domain\Storefront\Notifications\StorefrontEnquiryReceived;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Sprint 15B.2: which bell notifications also go to the person's phones. The bell (Sprint 14.7)
 * already turns every email into a title, a line and a link; this sends that to the app for the
 * kinds the person keeps on (Settings → Phone notifications). Quiet hours 9pm–7am Sydney hold a
 * push until 7am, except offers, which can't wait.
 */
class PhonePush
{
    public const TIMEZONE = 'Australia/Sydney';

    public const KINDS = [
        'enquiries' => 'New enquiries and leads',
        'inspections' => 'Inspection bookings and changes',
        'offers' => 'Offers',
        'messages' => 'Messages from buyers, sellers and agents',
    ];

    /** @var array<class-string, string> */
    public const KIND_OF = [
        ListingEnquiryReceived::class => 'enquiries',
        NewEnquiryReceived::class => 'enquiries',
        StorefrontEnquiryReceived::class => 'enquiries',
        LeadAssigned::class => 'enquiries',
        AppraisalToClaim::class => 'enquiries',
        SellerChangedTimes::class => 'inspections',
        InspectionUpdate::class => 'inspections',
        BookingNotice::class => 'inspections',
        OfferReceived::class => 'offers',
        OfferForVendor::class => 'offers',
        OfferRoundClosed::class => 'offers',
        OfferConfirmRequest::class => 'offers',
        OfferSentToBuyer::class => 'offers',
        BuyerMessageReceived::class => 'messages',
        SaleMessageReceived::class => 'messages',
        VendorMessage::class => 'messages',
        BriefReplyReceived::class => 'messages',
    ];

    public function __construct(private readonly FcmClient $fcm) {}

    /** @return array<string, bool> each kind and whether it is on (all on until the person changes it) */
    public static function preferences(User $user): array
    {
        $saved = is_array($user->push_preferences) ? $user->push_preferences : [];
        $out = [];
        foreach (array_keys(self::KINDS) as $kind) {
            $out[$kind] = (bool) ($saved[$kind] ?? true);
        }

        return $out;
    }

    /**
     * Called for each new bell item. Queues a push to each of the person's phones when the kind is
     * on, phone push is set up, and they have the app.
     *
     * @param  array{title: string, body: string, url: string|null}  $message
     */
    public function bellItem(User $user, string $notificationClass, array $message): void
    {
        $kind = self::KIND_OF[$notificationClass] ?? null;
        if ($kind === null || ! $this->fcm->enabled() || ! (self::preferences($user)[$kind] ?? false)
            || ! DeviceToken::query()->where('user_id', $user->id)->exists()) {
            return;
        }
        $job = SendPhonePush::dispatch($user->id, $message);
        $wait = $kind === 'offers' ? null : self::quietUntil(CarbonImmutable::now(self::TIMEZONE));
        if ($wait !== null) {
            $job->delay($wait);
        }
    }

    /** The end of quiet hours (7am Sydney) when it is now between 9pm and 7am; otherwise null. */
    public static function quietUntil(CarbonImmutable $now): ?CarbonImmutable
    {
        $now = $now->setTimezone(self::TIMEZONE);
        if ($now->hour >= 21) {
            return $now->addDay()->setTime(7, 0);
        }

        return $now->hour < 7 ? $now->setTime(7, 0) : null;
    }
}
