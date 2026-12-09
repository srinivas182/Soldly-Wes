<?php

namespace App\Domain\Buyer;

use App\Domain\Ai\AiClient;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Valuation\PropertyType;
use Throwable;

/**
 * "Describe what you want": turns a buyer's own words ("3 bed house near the beach in Manly or
 * Freshwater, under $2.5m, needs a pool") into search criteria for them to check before saving.
 * Amazon Bedrock in Sydney. It sees only the buyer's words; nothing is saved until the buyer
 * saves the search themselves. Suburbs are matched to real ones; anything unclear is left empty.
 */
class SearchFromWords
{
    private const SYSTEM = <<<'TXT'
        You turn an Australian home buyer's description of what they want into search filters.
        Answer with JSON only, no other text, using exactly these keys:
        {"suburbs": [names, with state if given], "property_types": subset of ["house","unit","townhouse","land"],
         "min_price": whole dollars or null, "max_price": whole dollars or null, "min_bedrooms": number or null,
         "min_bathrooms": number or null, "min_car_spaces": number or null, "features": subset of the feature keys given,
         "keywords": short comma-separated words for anything else that matters, or ""}
        Leave anything the buyer did not say as null, [] or "". Never guess a suburb they did not name.
        TXT;

    public function __construct(private readonly AiClient $ai) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * @return array{suburbs: list<array{id: int, label: string}>, property_types: list<string>, min_price: int|null, max_price: int|null, min_bedrooms: int|null, min_bathrooms: int|null, min_car_spaces: int|null, features: list<string>, keywords: string}
     */
    public function understand(string $words): array
    {
        $features = array_keys(array_merge(...array_values((array) config('listing.features'))));
        try {
            $data = $this->ai->complete(
                (string) config('ai.models.checker'),
                self::SYSTEM,
                [['type' => 'text', 'text' => 'Feature keys: '.implode(', ', $features)."\n\nThe buyer wrote:\n".mb_substr(trim($words), 0, 600)]],
                400,
            )->json();
        } catch (Throwable) { // the AI is unavailable or answered badly: the buyer fills the form in
            $data = [];
        }

        $int = fn (mixed $v, int $max) => is_numeric($v) && (int) $v > 0 ? min((int) $v, $max) : null;
        $suburbs = [];
        foreach (array_slice((array) ($data['suburbs'] ?? []), 0, 10) as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            [$suburbName, $state] = array_pad(array_map('trim', preg_split('/[,\s]+(?=(NSW|VIC|QLD|SA|WA|TAS|ACT|NT)$)/i', $name) ?: [$name]), 2, null);
            $found = Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower((string) $suburbName)])
                ->when($state !== null, fn ($q) => $q->where('state', strtoupper((string) $state)))
                ->orderBy('id')->first();
            if ($found !== null && ! in_array($found->id, array_column($suburbs, 'id'), true)) {
                $suburbs[] = ['id' => $found->id, 'label' => $found->label()];
            }
        }
        $types = array_map(fn (PropertyType $t) => $t->value, PropertyType::cases());

        return [
            'suburbs' => $suburbs,
            'property_types' => array_values(array_intersect($types, (array) ($data['property_types'] ?? []))),
            'min_price' => $int($data['min_price'] ?? null, 100_000_000),
            'max_price' => $int($data['max_price'] ?? null, 100_000_000),
            'min_bedrooms' => $int($data['min_bedrooms'] ?? null, 10),
            'min_bathrooms' => $int($data['min_bathrooms'] ?? null, 10),
            'min_car_spaces' => $int($data['min_car_spaces'] ?? null, 10),
            'features' => array_values(array_intersect($features, (array) ($data['features'] ?? []))),
            'keywords' => mb_substr(trim((string) ($data['keywords'] ?? '')), 0, 190),
        ];
    }
}
