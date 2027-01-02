<?php

namespace App\Domain\Voice\Providers;

use App\Domain\Contact\Phone;
use App\Domain\Voice\Models\ListingPhoneLine;

/** Sprint 73.1: the chosen provider for new private numbers, and the provider each existing line is on. */
class PhoneProviders
{
    public const KEYS = ['twilio', 'plivo'];

    public function current(): PhoneProvider
    {
        return $this->get((string) config('messaging.voice.provider', 'twilio'));
    }

    public function get(?string $key): PhoneProvider
    {
        return $key === 'plivo' ? app(PlivoProvider::class) : app(TwilioProvider::class);
    }

    public function forLine(ListingPhoneLine $line): PhoneProvider
    {
        return $this->get($line->provider ?? 'twilio');
    }

    /** The provider whose shared number this is, if it is one. */
    public function sharing(string $number): ?PhoneProvider
    {
        $number = Phone::normalise($number);
        if ($number === null) {
            return null;
        }
        foreach (self::KEYS as $key) {
            if ($this->get($key)->sharedNumber() === $number) {
                return $this->get($key);
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return ['twilio' => 'Twilio', 'plivo' => 'Plivo'];
    }
}
