<?php

namespace App\Domain\Feeds;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The Australian dollar in other currencies, from the Reserve Bank of Australia's daily rates, for
 * overseas feeds (Juwai, Sprint 13.3; others, Sprint 18.5) and prices shown to overseas buyers. The
 * latest stored rate is used; if there has never been one, the configured fallback.
 */
class ExchangeRates
{
    private const CACHE_KEY = 'feeds:currency-rates';

    /** Currencies overseas buyers can see prices in, with a rough fallback for one AUD. */
    public const CURRENCIES = [
        'USD' => 0.65, 'CNY' => 4.7, 'GBP' => 0.52, 'EUR' => 0.6, 'SGD' => 0.87, 'HKD' => 5.1, 'MYR' => 3.0, 'JPY' => 98.0,
        'INR' => 55.0, 'NZD' => 1.1, 'KRW' => 900.0, 'VND' => 16500.0, 'CAD' => 0.9, 'AED' => 2.4,
    ];

    /** One AUD in this currency. */
    public function rate(string $currency): float
    {
        $currency = strtoupper($currency);
        if ($currency === 'AUD') {
            return 1.0;
        }
        $rate = $this->stored()[$currency] ?? null;
        if ($rate !== null) {
            return $rate;
        }

        return $currency === 'USD' ? $this->audUsd() : (float) (self::CURRENCIES[$currency] ?? 1.0);
    }

    /**
     * Each currency's latest stored rate, in one query and kept for an hour: rates change once a
     * day, and a property page shows prices in every currency (Sprint 22.2).
     *
     * @return array<string, float>
     */
    private function stored(): array
    {
        /** @var array<string, float> */
        return Cache::remember(self::CACHE_KEY, 3600, fn (): array => DB::table('currency_rates')
            ->selectRaw('distinct on (currency) currency, rate')->orderBy('currency')->orderByDesc('date')
            ->pluck('rate', 'currency')->map(fn ($r): float => (float) $r)->all());
    }

    /** @return array<string, float> every currency's latest rate */
    public function all(): array
    {
        return array_map(fn (string $c) => $this->rate($c), array_combine(array_keys(self::CURRENCIES), array_keys(self::CURRENCIES)));
    }

    /** An amount in AUD converted, rounded to a sensible figure for display. */
    public function convert(int $aud, string $currency): int
    {
        $value = $aud * $this->rate($currency);

        return (int) round($value, $value >= 1000000 ? -3 : -2);
    }

    public const RBA_FEED = 'https://www.rba.gov.au/rss/rss-cb-exchange-rates.xml';

    public function audUsd(): float
    {
        $rate = DB::table('exchange_rates')->orderByDesc('date')->value('aud_usd');

        return $rate !== null ? (float) $rate : (float) config('feeds.fallback_aud_usd', 0.65);
    }

    /** @return array{rate: float, date: string|null} */
    public function latest(): array
    {
        $row = DB::table('exchange_rates')->orderByDesc('date')->first();

        return $row !== null ? ['rate' => (float) $row->aud_usd, 'date' => (string) $row->date] : ['rate' => $this->audUsd(), 'date' => null];
    }

    /** Fetch today's rate. Returns the rate, or null when the RBA couldn't be read. */
    public function refresh(): ?float
    {
        try {
            $xml = Http::timeout(20)->get(self::RBA_FEED)->throw()->body();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        // Each item is one currency, with cb:targetCurrency and cb:value.
        $value = null;
        $today = now('Australia/Sydney')->toDateString();
        foreach (preg_split('/<item[\s>]/', $xml) ?: [] as $item) {
            if (! preg_match('/<cb:targetCurrency>([A-Z]{3})<\/cb:targetCurrency>/', $item, $c) || ! preg_match('/<cb:value[^>]*>([0-9.]+)<\/cb:value>/', $item, $m)) {
                continue;
            }
            if ($c[1] === 'USD') {
                $value = $m[1];
            }
            $fallback = self::CURRENCIES[$c[1]] ?? null;
            // Stored when believable: within a factor of three of the usual rate.
            if ($fallback !== null && (float) $m[1] > $fallback / 3 && (float) $m[1] < $fallback * 3) {
                DB::table('currency_rates')->updateOrInsert(['date' => $today, 'currency' => $c[1]], ['rate' => (float) $m[1], 'updated_at' => now(), 'created_at' => now()]);
            }
        }
        Cache::forget(self::CACHE_KEY);
        if ($value === null) {
            return null;
        }
        $rate = (float) $value;
        if ($rate <= 0.2 || $rate >= 2) {
            return null; // not believable: keep yesterday's
        }
        DB::table('exchange_rates')->updateOrInsert(['date' => now('Australia/Sydney')->toDateString()], ['aud_usd' => $rate, 'updated_at' => now(), 'created_at' => now()]);

        return $rate;
    }
}
