<?php

namespace App\Domain\Messaging;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Australian rules for texting a person: a mobile, no STOP, and no automated messages at night. */
final class SmsRules
{
    public const STOP_WORDS = ['stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit', 'opt out', 'optout'];

    public const START_WORDS = ['start', 'unstop', 'yes'];

    public static function ensureCanText(Contact $contact): void
    {
        if (! Phone::isMobile($contact->mobile)) {
            throw ValidationException::withMessages(['body' => 'We have no Australian mobile number for this buyer. Reply by email instead.']);
        }
        if ($contact->sms_opted_out_at !== null) {
            throw ValidationException::withMessages(['body' => 'This buyer replied STOP, so they get no more texts. Reply by email instead.']);
        }
    }

    /** Automated messages (reminders, follow-ups) wait for the morning. */
    public static function inQuietHours(?Carbon $at = null): bool
    {
        $hour = ($at ?? now())->copy()->setTimezone('Australia/Sydney')->hour;
        $start = (int) config('messaging.quiet_hours.start', 20);
        $end = (int) config('messaging.quiet_hours.end', 8);

        return $hour >= $start || $hour < $end;
    }

    /** The next time outside quiet hours. */
    public static function nextSendTime(?Carbon $at = null): Carbon
    {
        $at = ($at ?? now())->copy();
        if (! self::inQuietHours($at)) {
            return $at;
        }
        $local = $at->copy()->setTimezone('Australia/Sydney');
        $morning = $local->copy()->setTime((int) config('messaging.quiet_hours.end', 8), 0);
        if ($local->hour >= (int) config('messaging.quiet_hours.start', 20)) {
            $morning->addDay();
        }

        return $morning->utc();
    }

    public static function isStop(string $body): bool
    {
        return in_array(strtolower(trim($body, " \t\n\r.!")), self::STOP_WORDS, true);
    }

    public static function isStart(string $body): bool
    {
        return in_array(strtolower(trim($body, " \t\n\r.!")), self::START_WORDS, true);
    }
}
