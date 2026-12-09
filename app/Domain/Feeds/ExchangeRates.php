<?php

namespace App\Domain\Feeds;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The Australian dollar in US dollars, from the Reserve Bank of Australia's daily rates, for
 * feeds that need US prices (Juwai). The latest stored rate is used; if there has never been
 * one, the configured fallback.
 */
class ExchangeRates
{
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
        // Each item is one currency, with cb:targetCurrency and cb:value: find the USD item.
        $value = null;
        foreach (preg_split('/<item[\s>]/', $xml) ?: [] as $item) {
            if (str_contains($item, '<cb:targetCurrency>USD</cb:targetCurrency>') && preg_match('/<cb:value[^>]*>([0-9.]+)<\/cb:value>/', $item, $m)) {
                $value = $m[1];
                break;
            }
        }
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
