<?php

namespace App\Domain\Offer;

use App\Domain\Contact\Phone;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The seller or agent hears about offers at once: always by email, and by text for a new offer or an
 * accepted counter when they have a mobile on their profile. Texts wait for the morning in quiet
 * hours. Sealed offers never show their terms.
 */
class OfferAlerts
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly TwilioClient $twilio,
        private readonly MessageUsage $usage,
        private readonly Offers $offers,
    ) {}

    public function seller(Offer $offer, string $what): void
    {
        $conversation = $offer->conversation;
        if ($conversation === null) {
            return;
        }
        $recipients = $this->inbox->recipients($conversation);
        if ($recipients->isEmpty()) {
            return;
        }
        Notification::send($recipients, new OfferReceived($offer, $what));
        if (! in_array($what, ['new', 'accepted'], true) || ! $this->twilio->configured() || (string) config('messaging.twilio.sms_from') === '' || SmsRules::inQuietHours()) {
            return;
        }
        $listing = $offer->listing;
        $address = $listing?->displayAddress() ?? 'your listing';
        $sealed = $listing !== null ? OfferRoom::sealed($listing) : null;
        foreach ($recipients as $user) {
            /** @var User $user */
            $mobile = Phone::normalise($user->phone);
            if (! Phone::isMobile($mobile)) {
                continue;
            }
            $url = url('/'.InboxAccess::areaFor($user, $conversation).'/offers');
            $body = match (true) {
                $what === 'accepted' => ($offer->contact?->displayName() ?? 'A buyer')." accepted your counter-offer on {$address}. {$url}",
                $sealed !== null => "New sealed offer on {$address}. It opens when offers close. {$url}",
                default => "New offer on {$address}: ".$this->offers->summary($offer).'. Answer it in '.Brand::name().": {$url}",
            };
            try {
                $this->twilio->send(['To' => (string) $mobile, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => $body]);
                $this->usage->record($conversation, 'sms', Segments::count($body));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
