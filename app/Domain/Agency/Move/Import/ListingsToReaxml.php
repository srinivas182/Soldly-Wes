<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Geo\Models\Suburb;
use DOMDocument;
use DOMElement;
use SimpleXMLElement;

/**
 * Listings from a spreadsheet, and from several REAXML files, become one REAXML document, so they
 * follow exactly the 34.1 rules: current listings wait as drafts, sold and leased ones arrive as
 * silent history, and re-running updates rather than duplicates (Sprint 34.2).
 */
final class ListingsToReaxml
{
    private const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    /**
     * @param  list<array{headers: list<string>, rows: array<int, list<string>>, map: array<string, string|null>}>  $sheets
     * @param  list<string>  $reaxml
     */
    public function document(array $sheets, array $reaxml): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;
        $list = $doc->createElement('propertyList');
        $doc->appendChild($list);
        foreach ($sheets as $sheet) {
            foreach ($sheet['rows'] as $row) {
                $values = $this->values($sheet['headers'], $row, $sheet['map']);
                if ($values !== null) {
                    $list->appendChild($this->element($doc, $values));
                }
            }
        }
        foreach ($reaxml as $xml) {
            if (preg_match('/<!(DOCTYPE|ENTITY)/i', $xml) === 1) {
                continue;
            }
            $previous = libxml_use_internal_errors(true);
            $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            libxml_use_internal_errors($previous);
            if ($root === false) {
                continue;
            }
            foreach ($root->children() as $child) {
                $node = dom_import_simplexml($child);
                $list->appendChild($doc->importNode($node, true));
            }
        }

        return (string) $doc->saveXML();
    }

    /**
     * Rows whose address we read but can't be sure of (shown for checking), and rows whose address
     * we can't read at all (left out, with the reason).
     *
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     * @param  array<string, string|null>  $map
     * @return array{unsure: list<array{row: int, address: string, street: string, suburb: string}>, unreadable: list<array{row: int, address: string}>}
     */
    public function review(array $headers, array $rows, array $map): array
    {
        $out = ['unsure' => [], 'unreadable' => []];
        $at = array_search('address', $map, true);
        $index = $at === false ? false : array_search($at, $headers, true);
        foreach ($rows as $r => $row) {
            $v = $this->values($headers, $row, $map);
            $written = $index !== false ? (string) ($row[$index] ?? '') : '';
            if ($v === null) {
                $out['unreadable'][] = ['row' => $r + 2, 'address' => $written !== '' ? $written : '(no address)'];
            } elseif (isset($v['_unsure'])) {
                $out['unsure'][] = ['row' => $r + 2, 'address' => $written, 'street' => trim(($v['unit'] ?? '') !== '' ? $v['unit'].'/' : '').trim(($v['street_number'] ?? '').' '.($v['street'] ?? '')), 'suburb' => $v['suburb']];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $row
     * @param  array<string, string|null>  $map
     * @return array<string, string>|null
     */
    public function values(array $headers, array $row, array $map): ?array
    {
        $v = [];
        foreach ($headers as $i => $header) {
            $field = $map[$header] ?? null;
            $value = trim((string) ($row[$i] ?? ''));
            if ($field !== null && $value !== '' && ! isset($v[$field])) {
                $v[$field] = $value;
            }
        }
        if (isset($v['address']) && (! isset($v['suburb']) || ! isset($v['street']))) {
            $parts = $this->address($v['address']);
            if ($parts['sure'] !== true) {
                $v['_unsure'] = '1';
            }
            unset($parts['sure']);
            $v += array_map('strval', $parts);
        }
        if (! isset($v['suburb']) || ! isset($v['state'])) {
            return null;
        }
        $v['state'] = strtoupper($v['state']);

        return $v;
    }

    /** Street types, to tell where the street ends when an address has no commas. */
    private const STREET_TYPES = ['st', 'street', 'rd', 'road', 'ave', 'avenue', 'av', 'dr', 'drive', 'ct', 'court', 'cres', 'crescent', 'pl', 'place',
        'pde', 'parade', 'tce', 'terrace', 'ln', 'lane', 'way', 'hwy', 'highway', 'blvd', 'boulevard', 'cl', 'close', 'cct', 'circuit', 'gr', 'grove',
        'esp', 'esplanade', 'sq', 'square', 'bvd', 'rise', 'loop', 'mews', 'row', 'track', 'trail', 'walk', 'view', 'vista', 'gardens', 'gdns', 'link', 'chase'];

    /**
     * "12/34 Smith St, Busselton WA 6280" in its parts. "sure" is false when the street and the
     * suburb can't be told apart for certain (no comma, and no single street type to split on); the
     * agency then checks those addresses before anything comes in.
     *
     * @return array<string, string|bool>
     */
    public function address(string $address): array
    {
        $parts = ['sure' => false];
        $address = trim(preg_replace('/\s+/', ' ', $address) ?? $address);
        if (preg_match('/^(.*?),?\s+('.implode('|', self::STATES).')\b,?\s*(\d{4})?$/i', $address, $m) !== 1) {
            return $parts;
        }
        $parts['state'] = strtoupper($m[2]);
        if (($m[3] ?? '') !== '') {
            $parts['postcode'] = $m[3];
        }
        $rest = trim($m[1], ' ,');
        if (str_contains($rest, ',')) {
            $pieces = array_map('trim', explode(',', $rest));
            $parts['suburb'] = (string) array_pop($pieces);
            $street = implode(', ', $pieces);
            $parts['sure'] = $parts['suburb'] !== '' && $street !== '';
        } else {
            $words = explode(' ', $rest);
            $splits = [];
            foreach ($words as $i => $word) {
                if ($i > 0 && $i < count($words) - 1 && in_array(strtolower(rtrim($word, '.')), self::STREET_TYPES, true)) {
                    $splits[] = $i;
                }
            }
            $at = $splits[0] ?? null;
            $known = $this->knownSuburb($words, $parts['state'], $parts['postcode'] ?? null);
            if ($known !== null) {
                $at = count($words) - $known - 1;
                $parts['sure'] = true;
            } else {
                $parts['sure'] = count($splits) === 1;
            }
            if ($at === null) {
                return ['sure' => false] + $parts;
            }
            $street = implode(' ', array_slice($words, 0, $at + 1));
            $parts['suburb'] = implode(' ', array_slice($words, $at + 1));
        }
        $parts['suburb'] = ucwords(strtolower($parts['suburb']));
        if (preg_match('#^(?:(?:unit|apt|apartment|lot)\s*)?(\w+)\s*/\s*(\d+[A-Za-z]?)\s+(.+)$#i', $street, $s) === 1) {
            [$parts['unit'], $parts['street_number'], $parts['street']] = [$s[1], $s[2], $s[3]];
        } elseif (preg_match('/^(\d+[A-Za-z]?(?:-\d+)?)\s+(.+)$/', $street, $s) === 1) {
            [$parts['street_number'], $parts['street']] = [$s[1], $s[2]];
        } else {
            $parts['street'] = $street;
        }

        return $parts;
    }

    /**
     * How many words at the end are a suburb Soldly knows for that state (and postcode), if any.
     *
     * @param  list<string>  $words
     */
    private function knownSuburb(array $words, string $state, ?string $postcode): ?int
    {
        for ($n = min(4, count($words) - 1); $n >= 1; $n--) {
            $name = implode(' ', array_slice($words, -$n));
            $query = Suburb::query()->where('state', $state)->whereRaw('lower(name) = ?', [strtolower($name)]);
            if ($postcode !== null) {
                $query->where('postcode', $postcode);
            }
            if ($query->exists()) {
                return $n;
            }
        }

        return null;
    }

    /** @param  array<string, string>  $v */
    private function element(DOMDocument $doc, array $v): DOMElement
    {
        $type = strtolower(($v['property_type'] ?? '').' '.($v['kind'] ?? ''));
        $status = $this->status($v['status'] ?? '', isset($v['sold_price']) || isset($v['sold_date']));
        $rental = preg_match('/\b(rent|rental|lease|leased|let)\b/', strtolower($v['kind'] ?? '')) === 1 || isset($v['rent']) || $status === 'leased';
        [$element, $category] = match (true) {
            $rental => ['rental', $this->category($type)],
            preg_match('/commercial|retail|office|industrial|warehouse|showroom/', $type) === 1 => ['commercial', $this->commercial($type)],
            preg_match('/rural|farm|acreage|lifestyle/', $type) === 1 && ! str_contains($type, 'semi') => ['rural', 'Lifestyle'],
            preg_match('/\bland\b|vacant|block/', $type) === 1 => ['land', 'Residential'],
            default => ['residential', $this->category($type)],
        };
        $e = $doc->createElement($element);
        $e->setAttribute('status', $status);
        /** @param  array<string, string>  $attributes */
        $add = function (DOMElement $parent, string $name, ?string $text = null, array $attributes = []) use ($doc): DOMElement {
            $child = $doc->createElement($name);
            if ($text !== null) {
                $child->appendChild($doc->createTextNode($text));
            }
            foreach ($attributes as $key => $value) {
                $child->setAttribute($key, $value);
            }
            $parent->appendChild($child);

            return $child;
        };
        $add($e, 'uniqueID', mb_substr($v['id'] ?? 'csv-'.substr(sha1(strtolower(($v['unit'] ?? '').'/'.($v['street_number'] ?? '').' '.($v['street'] ?? '').' '.$v['suburb'].' '.$v['state'].' '.$element)), 0, 20), 0, 64));
        if (isset($v['agent']) || isset($v['agent_email'])) {
            $agent = $add($e, 'listingAgent');
            $add($agent, 'name', $v['agent'] ?? $v['agent_email'] ?? '');
            if (isset($v['agent_email'])) {
                $add($agent, 'email', $v['agent_email']);
            }
        }
        if ($rental) {
            if (($rent = Values::money($v['rent'] ?? $v['price'] ?? null)) !== null) {
                $add($e, 'rent', (string) $rent, ['period' => 'week', 'display' => 'yes']);
            }
        } else {
            $price = Values::money($v['price'] ?? null);
            $add($e, 'price', $price !== null ? (string) $price : '', ['display' => $price !== null ? 'yes' : 'no']);
        }
        if (isset($v['price_text']) || (! $rental && isset($v['price']) && Values::money($v['price']) === null)) {
            $add($e, 'priceView', $v['price_text'] ?? $v['price']);
        }
        $address = $add($e, 'address', null, ['display' => 'yes']);
        foreach (['unit' => 'subNumber', 'street_number' => 'streetNumber', 'street' => 'street', 'suburb' => 'suburb', 'state' => 'state', 'postcode' => 'postcode'] as $field => $tag) {
            $add($address, $tag, $v[$field] ?? '');
        }
        $add($e, $element === 'commercial' ? 'commercialCategory' : ($element === 'land' ? 'landCategory' : ($element === 'rural' ? 'ruralCategory' : 'category')), null, ['name' => $category]);
        foreach (['headline', 'description'] as $field) {
            if (isset($v[$field])) {
                $add($e, $field, $v[$field]);
            }
        }
        $features = $add($e, 'features');
        foreach (['bedrooms' => 'bedrooms', 'bathrooms' => 'bathrooms', 'cars' => 'garages'] as $field => $tag) {
            if (isset($v[$field]) && is_numeric($v[$field])) {
                $add($features, $tag, (string) (int) $v[$field]);
            }
        }
        if (isset($v['land']) && preg_match('/([\d.,]+)\s*(ha|hectare|acre)?/i', $v['land'], $m) === 1) {
            $land = $add($e, 'landDetails');
            $unit = strtolower($m[2] ?? '');
            $add($land, 'area', str_replace(',', '', $m[1]), ['unit' => str_starts_with($unit, 'h') ? 'hectare' : ($unit === 'acre' ? 'acre' : 'squareMeter')]);
        }
        if ($status === 'sold') {
            $sold = $add($e, 'soldDetails');
            $soldPrice = Values::money($v['sold_price'] ?? null);
            if ($soldPrice !== null) {
                $add($sold, 'price', (string) $soldPrice, ['display' => 'no']); // kept private until the agency chooses
            }
            if (($date = Values::date($v['sold_date'] ?? null)) !== null) {
                $add($sold, 'date', $date->toDateString());
            }
        }
        $photos = array_values(array_filter(preg_split('/[\s,;|]+/', $v['photos'] ?? '') ?: [], fn ($u) => preg_match('#^https://#i', $u) === 1));
        if ($photos !== []) {
            $images = $add($e, 'images');
            foreach (array_slice($photos, 0, 40) as $i => $url) {
                $add($images, 'img', null, ['id' => $i === 0 ? 'm' : chr(96 + min($i, 26)), 'url' => $url]);
            }
        }

        return $e;
    }

    private function status(string $status, bool $hasSale): string
    {
        $status = strtolower($status);

        return match (true) {
            preg_match('/under (offer|contract)|conditional|deposit taken|pending/', $status) === 1 && ! str_contains($status, 'uncond') => 'under_offer',
            preg_match('/sold|settled|unconditional|exchanged/', $status) === 1 => 'sold',
            preg_match('/leased|\blet\b|rented/', $status) === 1 => 'leased',
            preg_match('/withdrawn|off market|off-market|expired|archived|appraisal|prospect|cancel|inactive|deleted/', $status) === 1 => 'withdrawn',
            $status === '' && $hasSale => 'sold',
            default => 'current',
        };
    }

    private function category(string $type): string
    {
        foreach (['townhouse' => 'Townhouse', 'apartment' => 'Apartment', 'apt' => 'Apartment', 'unit' => 'Unit', 'villa' => 'Villa', 'duplex' => 'DuplexSemi-detached', 'semi' => 'DuplexSemi-detached',
            'terrace' => 'Terrace', 'studio' => 'Studio', 'flat' => 'Flat', 'acreage' => 'AcreageSemi-rural', 'retirement' => 'Retirement'] as $word => $name) {
            if (str_contains($type, $word)) {
                return $name;
            }
        }

        return 'House';
    }

    private function commercial(string $type): string
    {
        foreach (['retail' => 'Retail', 'office' => 'Offices', 'industrial' => 'Industrial/Warehouse', 'warehouse' => 'Industrial/Warehouse', 'showroom' => 'Showrooms/Bulky Goods', 'medical' => 'Medical/Consulting'] as $word => $name) {
            if (str_contains($type, $word)) {
                return $name;
            }
        }

        return 'Other';
    }
}
