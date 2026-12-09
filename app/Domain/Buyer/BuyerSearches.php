<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Matching\MatchScores;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Valuation\PropertyType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Saved searches made in the buyer's account: the full criteria, how often to hear and how.
 */
class BuyerSearches
{
    public const FREQUENCIES = ['instant', 'daily', 'weekly', 'off'];

    /**
     * @param  array<string, mixed>  $input  the request input: the top price is only compared with a lowest price that was given
     * @return array<string, mixed>
     */
    public static function rules(array $input = []): array
    {
        $features = array_keys(array_merge(...array_values((array) config('listing.features'))));

        return [
            'name' => ['nullable', 'string', 'max:80'],
            'suburb_ids' => ['required', 'array', 'min:1', 'max:10'],
            'suburb_ids.*' => ['integer', 'distinct', Rule::exists('suburbs', 'id')],
            'radius_km' => ['nullable', 'integer', 'min:0', 'max:'.(int) config('buyers.max_radius_km', 30)],
            'property_types' => ['array', 'max:4'],
            'property_types.*' => [Rule::enum(PropertyType::class)],
            'min_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'max_price' => ['nullable', 'integer', 'min:0', 'max:100000000', ...(is_numeric($input['min_price'] ?? null) ? ['gte:min_price'] : [])],
            'min_bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
            'min_bathrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
            'min_car_spaces' => ['nullable', 'integer', 'min:0', 'max:10'],
            'min_land_m2' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'features' => ['array', 'max:10'],
            'features.*' => ['string', Rule::in($features)],
            'keywords' => ['nullable', 'string', 'max:190'],
            'sale_methods' => ['array', 'max:5'],
            'sale_methods.*' => [Rule::enum(SaleMethod::class)],
            'private_only' => ['boolean'],
            'frequency' => ['required', Rule::in(self::FREQUENCIES)],
            'channels' => ['array', 'min:1', 'max:2'],
            'channels.*' => [Rule::in(['email', 'push'])],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'suburb_ids.required' => 'Choose at least one suburb.',
            'max_price.gte' => 'The highest price must be more than the lowest.',
            'channels.min' => 'Choose email, phone notifications or both.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function save(User $user, array $data, ?BuyerSearch $search = null, ?int $storefrontId = null): BuyerSearch
    {
        return DB::transaction(function () use ($user, $data, $search, $storefrontId): BuyerSearch {
            $attributes = [
                'name' => isset($data['name']) && trim((string) $data['name']) !== '' ? trim((string) $data['name']) : null,
                'radius_km' => ($data['radius_km'] ?? null) ?: null,
                'property_types' => array_values(array_unique((array) ($data['property_types'] ?? []))),
                'min_price' => $data['min_price'] ?? null,
                'max_price' => $data['max_price'] ?? null,
                'min_bedrooms' => ($data['min_bedrooms'] ?? null) ?: null,
                'min_bathrooms' => ($data['min_bathrooms'] ?? null) ?: null,
                'min_car_spaces' => ($data['min_car_spaces'] ?? null) ?: null,
                'min_land_m2' => ($data['min_land_m2'] ?? null) ?: null,
                'features' => array_values(array_unique((array) ($data['features'] ?? []))),
                'keywords' => isset($data['keywords']) && trim((string) $data['keywords']) !== '' ? Str::limit(trim((string) $data['keywords']), 190, '') : null,
                'sale_methods' => array_values(array_unique((array) ($data['sale_methods'] ?? []))),
                'private_only' => (bool) ($data['private_only'] ?? false),
                'frequency' => (string) $data['frequency'],
                'channels' => array_values(array_unique((array) ($data['channels'] ?? ['email']))) ?: ['email'],
            ];

            if ($search === null) {
                $search = BuyerSearch::query()->create($attributes + [
                    'user_id' => $user->id,
                    'storefront_id' => $storefrontId,
                    'token' => Str::random(48),
                    'confirmed_at' => now(),
                ]);
            } else {
                $search->fill($attributes)->save();
            }
            $search->suburbs()->sync((array) $data['suburb_ids']);
            app(MatchScores::class)->searchChanged($search);

            return $search;
        });
    }
}
