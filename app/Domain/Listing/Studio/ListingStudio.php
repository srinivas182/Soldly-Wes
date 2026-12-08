<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the listing form. Called on every autosave with only the fields that changed, so
 * nothing is required here; what a listing needs before it goes live is shown in the review
 * step and checked by the approval pre-checks.
 */
class ListingStudio
{
    public function __construct(private readonly ListingSchema $schema, private readonly ListingChecks $checks, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(Listing $listing, array $input, User $by): Listing
    {
        $data = [];
        foreach ($this->schema->keys($listing) as $key) {
            if (Arr::has($input, $key)) {
                $value = Arr::get($input, $key);
                Arr::set($data, $key, $value === '' ? null : $value);
            }
        }

        $rules = array_filter(
            $this->schema->rules(),
            fn (string $key) => Arr::has($data, str_ends_with($key, '.*') ? substr($key, 0, -2) : $key),
            ARRAY_FILTER_USE_KEY,
        );
        $validated = Validator::make($data, $rules)->validate();

        $min = array_key_exists('price_min', $validated) ? $validated['price_min'] : $listing->price_min;
        $max = array_key_exists('price_max', $validated) ? $validated['price_max'] : $listing->price_max;
        $mode = array_key_exists('price_mode', $validated) ? $validated['price_mode'] : $listing->price_mode;
        if ($mode === 'range' && $min !== null && $max !== null && (int) $min > (int) $max) {
            throw ValidationException::withMessages(['price_max' => 'The top of the range must be more than the bottom.']);
        }

        foreach (['lease_details', 'business_details'] as $json) {
            if (isset($validated[$json]) && is_array($validated[$json])) {
                $existing = $listing->getAttribute($json);
                $validated[$json] = array_merge(is_array($existing) ? $existing : [], $validated[$json]);
            }
        }

        $listing->fill($validated);

        if (array_key_exists('property_type', $validated)) {
            $listing->category = ListingSchema::categoryFor((string) $validated['property_type']);
        }
        if ($listing->price_mode !== 'range') {
            $listing->price_max = $listing->price_mode === 'exact' ? $listing->price_min : null;
        }
        if ($listing->listing_type === ListingType::Sale) {
            $listing->show_price = $listing->price_mode !== 'hidden';
            $listing->price_display = PriceRules::display($listing);
        }

        $changed = array_keys($listing->getDirty());
        $listing->save();
        if ($changed !== []) {
            $this->audit->log('listing.edited', $listing, [], ['fields' => $changed], $by);
        }

        return $listing;
    }

    /**
     * Everything the studio page needs about a listing.
     *
     * @return array<string, mixed>
     */
    public function state(Listing $listing): array
    {
        $values = [];
        foreach ($this->schema->keys($listing) as $key) {
            $value = data_get($listing, $key);
            $values[$key] = $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value);
        }
        $values['features'] = $listing->features ?? [];

        $missing = collect($this->checks->run($listing))->firstWhere('key', 'details');

        return [
            'id' => $listing->public_id,
            'address' => $listing->displayAddress(),
            'category' => $listing->category->value,
            'listing_type' => $listing->listing_type->value,
            'status' => $listing->status->value,
            'status_label' => $listing->status->label(),
            'state' => $listing->state,
            'sections' => $this->schema->sections($listing),
            'values' => $values,
            'price_display' => $listing->price_display,
            'warnings' => PriceRules::warnings($listing),
            'missing' => $missing !== null && ! $missing['passed'] ? $missing['detail'] : null,
            'photos' => $listing->media()->where('type', MediaType::Photo->value)->count(),
            'has_package' => $listing->seller_package_id !== null,
        ];
    }
}
