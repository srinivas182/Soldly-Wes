<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Contact\Contacts;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Import\ContactImportItem;
use App\Domain\Contact\Import\ContactImports;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Import\ReaxmlParser;
use App\Domain\Listing\Models\Listing;
use Illuminate\Support\Facades\Storage;

/**
 * After an import, reads every record back and compares it with the file, field by field
 * (Sprint 34.2): "2,140 of 2,140 contacts match the file exactly". Any difference is listed.
 */
final class Verifier
{
    public const MAX_LISTED = 50;

    public function __construct(private readonly ReaxmlParser $parser) {}

    /** @return array{checked: int, matched: int, merged: int, differences: list<array{record: string, field: string, file: string, soldly: string}>} */
    public function contacts(MoveImport $import): array
    {
        $checked = $matched = $merged = 0;
        $differences = [];
        $owned = ['agency_id' => $import->agency_id, 'owner_user_id' => null];
        $label = fn (string $field): string => ContactImports::FIELDS[$field][0];
        foreach (ContactImport::query()->whereIn('id', $import->contact_import_ids ?? [])->where('status', 'done')->get() as $contactImport) {
            $created = ContactImportItem::query()->where('contact_import_id', $contactImport->id)->where('action', 'created')->pluck('contact_id')->flip();
            [$headers, $rows] = Csv::read((string) Storage::disk('local')->get($contactImport->file_path));
            $at = array_flip($headers);
            $get = fn (array $row, string $field): string => isset($at[$label($field)]) ? trim((string) ($row[$at[$label($field)]] ?? '')) : '';
            $seen = [];
            foreach ($rows as $row) {
                $email = mb_strtolower($get($row, 'email'));
                $mobile = Phone::normalise($get($row, 'mobile'));
                if ($email === '' && $mobile === null) {
                    continue; // left out, and listed as such
                }
                $checked++;
                $contact = ($email !== '' ? Contacts::owned($owned)->where('email', $email)->first() : null)
                    ?? ($mobile !== null ? Contacts::owned($owned)->where('mobile', $mobile)->first() : null);
                $record = $email !== '' ? $email : (string) Phone::display($mobile);
                if ($contact === null) {
                    $this->difference($differences, $record, 'Contact', 'In the file', 'Not found');

                    continue;
                }
                if (! isset($created[$contact->id]) || isset($seen[$contact->id])) {
                    $merged++; // joined with a contact you already had (or one earlier in the file): blanks filled only
                    $seen[$contact->id] = true;

                    continue;
                }
                $seen[$contact->id] = true;
                $name = $get($row, 'name') !== '' ? $get($row, 'name') : trim($get($row, 'first_name').' '.$get($row, 'last_name'));
                $expected = ['Name' => [$name, (string) $contact->name], 'Email' => [$email, (string) $contact->email], 'Mobile' => [(string) $mobile, (string) $contact->mobile]];
                $ok = true;
                foreach ($expected as $field => [$file, $soldly]) {
                    if ($file !== '' && mb_substr($file, 0, 160) !== $soldly) {
                        $this->difference($differences, $record, $field, $file, $soldly);
                        $ok = false;
                    }
                }
                $matched += $ok ? 1 : 0;
            }
        }

        return ['checked' => $checked, 'matched' => $matched, 'merged' => $merged, 'differences' => $differences];
    }

    /** @return array{checked: int, matched: int, differences: list<array{record: string, field: string, file: string, soldly: string}>}|null  null while listings are still coming in */
    public function listings(MoveImport $import): ?array
    {
        $listingImport = $import->listing_import_id !== null ? ListingImport::query()->find($import->listing_import_id) : null;
        if ($listingImport === null) {
            return ['checked' => 0, 'matched' => 0, 'differences' => []];
        }
        if ($listingImport->status !== 'done') {
            return in_array($listingImport->status, ['preview', 'importing'], true) ? null : ['checked' => 0, 'matched' => 0, 'differences' => []];
        }
        $checked = $matched = 0;
        $differences = [];
        $items = ListingImportItem::query()->where('listing_import_id', $listingImport->id)->get()->keyBy('unique_id');
        foreach ($this->parser->parse((string) Storage::disk('local')->get($listingImport->file_path)) as $item) {
            $imported = $items->get($item['unique_id']);
            if ($imported === null) {
                continue; // left out (with its reason in the preview) or a repeat in the file
            }
            $checked++;
            $listing = $imported->listing_id !== null ? Listing::acrossAgencies()->withTrashed()->whereKey($imported->listing_id)->first() : null;
            $record = $item['address'];
            if ($listing === null || $listing->agency_id !== $import->agency_id) {
                $this->difference($differences, $record, 'Listing', 'In the file', 'Not found');

                continue;
            }
            $a = $item['attributes'];
            $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
            $rental = ($a['listing_type'] ?? null) === ListingType::Rental;
            $expected = [
                'Suburb' => [$text($a['suburb_name'] ?? null), $listing->suburb_name],
                'State' => [$text($a['state'] ?? null), $listing->state],
                'Postcode' => [$text($a['postcode'] ?? null), $listing->postcode],
                'Bedrooms' => [$text($a['bedrooms'] ?? null), $text($listing->bedrooms)],
                'Bathrooms' => [$text($a['bathrooms'] ?? null), $text($listing->bathrooms)],
                $rental ? 'Rent' : 'Price' => [$text($a[$rental ? 'rent_per_week' : 'price_min'] ?? null), $text($rental ? $listing->rent_per_week : $listing->price_min)],
                'Sold price' => [$text($a['sold_price'] ?? null), $text($listing->sold_price)],
            ];
            $ok = true;
            foreach ($expected as $field => [$file, $soldly]) {
                if ($file !== '' && strcasecmp($file, $soldly) !== 0) {
                    $this->difference($differences, $record, $field, $file, $soldly);
                    $ok = false;
                }
            }
            $matched += $ok ? 1 : 0;
        }

        return ['checked' => $checked, 'matched' => $matched, 'differences' => $differences];
    }

    /** @return array{expected: int, found: int} */
    public function notes(MoveImport $import): array
    {
        return [
            'expected' => (int) ($import->summary['notes'] ?? 0) + (int) ($import->summary['history']['open_homes'] ?? 0) + (int) ($import->summary['history']['enquiries'] ?? 0),
            'found' => ContactActivity::query()->where('move_import_id', $import->id)->count(),
        ];
    }

    /** @param  list<array{record: string, field: string, file: string, soldly: string}>  $differences */
    private function difference(array &$differences, string $record, string $field, string $file, string $soldly): void
    {
        if (count($differences) < self::MAX_LISTED) {
            $differences[] = ['record' => mb_substr($record, 0, 120), 'field' => $field, 'file' => mb_substr($file, 0, 120), 'soldly' => mb_substr($soldly, 0, 120)];
        }
    }
}
