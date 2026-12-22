<?php

namespace App\Domain\Inspection;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Support\Brand;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Service messages to buyers about inspections: email always (when we have one), and a text when
 * Twilio is set up and the buyer has not replied STOP. Automated texts wait out quiet hours;
 * urgent ones (cancelled, running late) go straight away.
 */
class BuyerMessages
{
    public function __construct(private readonly TwilioClient $twilio, private readonly MessageUsage $usage) {}

    public function email(Contact $contact, BaseNotification $notification): void
    {
        if ($contact->email !== null) {
            // Sprint 53.7: the email goes out in the agency's name and look.
            $to = Notification::route('mail', [$contact->email => $contact->displayName()]);
            if ($contact->agency_id !== null) {
                $to->route('agency', $contact->agency_id);
            }
            $to->notify($notification);
        }
    }

    /** Returns false when no text was sent (no mobile, STOP, quiet hours, not set up). */
    public function text(Contact $contact, ?Conversation $conversation, string $body, bool $urgent = false): bool
    {
        if (! $this->twilio->configured() || (string) config('messaging.twilio.sms_from') === '' || ! Phone::isMobile($contact->mobile) || $contact->sms_opted_out_at !== null) {
            return false;
        }
        if (! $urgent && SmsRules::inQuietHours()) {
            return false;
        }
        $body = rtrim($body)."\n– ".($conversation?->owner_user_id !== null ? 'Seller' : 'Agent').' via '.Brand::name().'. Reply STOP to opt out.';
        $from = (bool) config('messaging.sender_id_registered') && ! $urgent ? (string) config('messaging.sender_id') : (string) config('messaging.twilio.sms_from');
        try {
            if ($conversation !== null) {
                $this->usage->ensureAllowed($conversation, Segments::count($body));
            }
            $this->twilio->send(['To' => (string) $contact->mobile, 'From' => $from, 'Body' => $body]);
            if ($conversation !== null) {
                $this->usage->record($conversation, 'sms', Segments::count($body));
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
