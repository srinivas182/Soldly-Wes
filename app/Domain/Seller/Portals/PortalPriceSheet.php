<?php

namespace App\Domain\Seller\Portals;

use App\Domain\Agency\Move\Import\Csv;
use App\Domain\Agency\Move\Import\XlsxReader;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Syndication\Models\Portal;
use InvalidArgumentException;

/**
 * HQ's portal prices as a spreadsheet (Sprint 75.3, minutes of 2 Jan 2027): download the current prices as CSV, edit
 * them in Excel or any spreadsheet, and upload CSV or Excel back. Reading a file changes nothing: it returns the rows
 * and any errors line by line, so HQ sees a preview and saves through the usual price table.
 */
final class PortalPriceSheet
{
    public const HEADERS = ['portal', 'postcode_from', 'postcode_to', 'asking_price_from', 'asking_price_to', 'package', 'price_before_gst', 'note'];

    private const MAX_ROWS = 500;

    /** The current prices, ready to edit (an example row when there are none). */
    public function download(): string
    {
        $names = $this->portals();
        $rows = PortalPrice::query()->orderBy('portal_key')->orderBy('postcode_from')->orderBy('price_from')->get()
            ->map(fn (PortalPrice $p) => [
                $names[$p->portal_key] ?? $p->portal_key,
                (string) ($p->postcode_from ?? ''), (string) ($p->postcode_to ?? ''),
                (string) ($p->price_from ?? ''), (string) ($p->price_to ?? ''),
                (string) ($p->package_slug ?? ''),
                number_format($p->amount_cents / 100, 2, '.', ''),
                (string) ($p->note ?? ''),
            ])->all();
        if ($rows === []) {
            $first = array_values($names)[0] ?? 'Domain';
            $rows[] = [$first, '2000', '2999', '', '1000000', '', '199.00', 'Example: Sydney postcodes, homes up to $1m. Replace or delete this row.'];
        }

        return Csv::write(self::HEADERS, $rows);
    }

    /**
     * The rows of an uploaded CSV or Excel file, in the shape the price table saves, and the problems found.
     *
     * @return array{rows: list<array{portal_key: string, postcode_from: int|null, postcode_to: int|null, price_from: int|null, price_to: int|null, package_slug: string|null, amount_cents: int, note: string|null}>, errors: list<array{line: int, message: string}>}
     */
    public function read(string $bytes): array
    {
        try {
            [$headers, $lines] = Csv::read(XlsxReader::isXlsx($bytes) ? XlsxReader::toCsv($bytes) : $bytes);
        } catch (InvalidArgumentException $e) {
            return ['rows' => [], 'errors' => [['line' => 1, 'message' => $e->getMessage()]]];
        }
        $at = [];
        foreach ($headers as $i => $h) {
            $at[str_replace(' ', '_', Csv::key($h))] = $i; // "Price before GST" or price_before_gst
        }
        $missing = array_diff(['portal', 'price_before_gst'], array_keys($at));
        if ($missing !== []) {
            return ['rows' => [], 'errors' => [['line' => 1, 'message' => 'The first row must have the column names from the downloaded file. Missing: '.implode(', ', $missing).'.']]];
        }
        if (count($lines) > self::MAX_ROWS) {
            return ['rows' => [], 'errors' => [['line' => 1, 'message' => 'Up to 500 prices at a time. This file has '.count($lines).'.']]];
        }

        $portals = array_change_key_case(array_flip($this->portals()));
        $keys = array_keys($this->portals());
        $packages = $this->packages();
        $rows = [];
        $errors = [];
        foreach ($lines as $n => $line) {
            $get = fn (string $col): string => isset($at[$col]) ? trim((string) ($line[$at[$col]] ?? '')) : '';
            $lineNo = $n + 2;
            $problems = [];

            $portal = $get('portal');
            $key = in_array(strtolower($portal), $keys, true) ? strtolower($portal) : ($portals[strtolower($portal)] ?? null);
            if ($key === null) {
                $problems[] = $portal === '' ? 'the portal is missing' : "\"{$portal}\" is not one of the extra portals (".implode(', ', $this->portals()).')';
            }
            $postcodeFrom = $this->int($get('postcode_from'), 200, 9999, 'the first postcode', $problems);
            $postcodeTo = $this->int($get('postcode_to'), 200, 9999, 'the last postcode', $problems);
            if ($postcodeFrom !== null && $postcodeTo !== null && $postcodeTo < $postcodeFrom) {
                $problems[] = 'the last postcode comes before the first';
            }
            $priceFrom = $this->int($this->money($get('asking_price_from')), 0, 1_000_000_000, 'the lowest asking price', $problems);
            $priceTo = $this->int($this->money($get('asking_price_to')), 0, 1_000_000_000, 'the highest asking price', $problems);
            if ($priceFrom !== null && $priceTo !== null && $priceTo < $priceFrom) {
                $problems[] = 'the highest asking price is below the lowest';
            }
            $package = $get('package');
            $slug = $package === '' ? null : ($packages[strtolower($package)] ?? null);
            if ($package !== '' && $slug === null) {
                $problems[] = "\"{$package}\" is not one of the packages";
            }
            $amount = $this->money($get('price_before_gst'));
            if ($amount === '' || ! is_numeric($amount) || (float) $amount < 0 || (float) $amount > 100000) {
                $problems[] = 'the price before GST must be a dollar amount, for example 199 or 199.50';
            }

            if ($problems !== []) {
                $errors[] = ['line' => $lineNo, 'message' => ucfirst(implode('; ', $problems)).'.'];

                continue;
            }
            $rows[] = [
                'portal_key' => (string) $key,
                'postcode_from' => $postcodeFrom, 'postcode_to' => $postcodeTo,
                'price_from' => $priceFrom, 'price_to' => $priceTo,
                'package_slug' => $slug,
                'amount_cents' => (int) round((float) $amount * 100),
                'note' => ($note = mb_substr($get('note'), 0, 200)) === '' ? null : $note,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /** "$1,000,000" or "1 000 000" as "1000000". */
    private function money(string $value): string
    {
        return str_replace(['$', ',', ' ', 'AUD', 'aud'], '', $value);
    }

    /** @param list<string> $problems */
    private function int(string $value, int $min, int $max, string $what, array &$problems): ?int
    {
        if ($value === '') {
            return null;
        }
        if (! ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            $problems[] = "{$what} must be a whole number from {$min} to ".number_format($max);

            return null;
        }

        return (int) $value;
    }

    /** @return array<string, string> key => name of each extra portal */
    private function portals(): array
    {
        $optional = (array) config('soldly.private_portals.optional');

        return Portal::query()->whereIn('key', $optional)->orderBy('sort_order')->pluck('name', 'key')->all();
    }

    /** @return array<string, string> lower-case slug or name => slug */
    private function packages(): array
    {
        $out = [];
        foreach (SellerPackage::query()->where(fn ($q) => $q->whereNull('storefront_id')->orWhereHas('storefront', fn ($h) => $h->where('is_house', true)))->where('is_addon', false)->get(['slug', 'name']) as $p) {
            $out[strtolower($p->slug)] = $p->slug;
            $out[strtolower($p->name)] = $p->slug;
        }

        return $out;
    }
}
