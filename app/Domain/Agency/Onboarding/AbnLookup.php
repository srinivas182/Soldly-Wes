<?php

namespace App\Domain\Agency\Onboarding;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks an ABN against the Australian Business Register's ABN Lookup JSON web service, to fill
 * in the legal name and confirm GST registration. Needs a free GUID from the ABR
 * (services.abr.guid); without one, or if the ABR is down, sign-up carries on and the SoldSolo team
 * checks the ABN by hand.
 */
class AbnLookup
{
    private const URL = 'https://abr.business.gov.au/json/AbnDetails.aspx';

    /** Digits only, or null when the number fails the ABN check-digit test. */
    public static function normalise(string $abn): ?string
    {
        $digits = preg_replace('/\D/', '', $abn) ?? '';
        if (strlen($digits) !== 11) {
            return null;
        }

        $weights = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $sum += ((int) $digit - ($i === 0 ? 1 : 0)) * $weights[$i];
        }

        return $sum % 89 === 0 ? $digits : null;
    }

    /** "51824753556" → "51 824 753 556". */
    public static function format(string $digits): string
    {
        return substr($digits, 0, 2).' '.substr($digits, 2, 3).' '.substr($digits, 5, 3).' '.substr($digits, 8, 3);
    }

    public function configured(): bool
    {
        return filled(config('services.abr.guid'));
    }

    public function lookup(string $abn): ?AbnDetails
    {
        $digits = self::normalise($abn);
        if ($digits === null || ! $this->configured()) {
            return null;
        }

        /** @var array<string, mixed>|null $data */
        $data = Cache::remember('abr:'.$digits, now()->addDay(), function () use ($digits): ?array {
            try {
                $body = Http::timeout(6)->get(self::URL, [
                    'abn' => $digits,
                    'callback' => 'c',
                    'guid' => config('services.abr.guid'),
                ])->throw()->body();
            } catch (Throwable $e) {
                Log::warning('ABN Lookup failed', ['error' => $e->getMessage()]);

                return null;
            }

            // The service answers JSONP: c({...})
            $json = preg_replace('/^\s*c\((.*)\)\s*;?\s*$/s', '$1', $body);
            $decoded = json_decode((string) $json, true);

            return is_array($decoded) ? $decoded : null;
        });

        if ($data === null || ($data['Message'] ?? '') !== '' || ($data['Abn'] ?? '') === '') {
            return null;
        }

        $names = array_values(array_filter((array) ($data['BusinessName'] ?? []), 'is_string'));

        return new AbnDetails(
            abn: self::format($digits),
            entityName: (string) ($data['EntityName'] ?? ''),
            active: ($data['AbnStatus'] ?? '') === 'Active',
            gstRegistered: filled($data['Gst'] ?? null),
            businessNames: $names,
            state: is_string($data['AddressState'] ?? null) && $data['AddressState'] !== '' ? $data['AddressState'] : null,
            postcode: is_string($data['AddressPostcode'] ?? null) && $data['AddressPostcode'] !== '' ? $data['AddressPostcode'] : null,
        );
    }
}
