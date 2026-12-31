<?php

namespace App\Domain\Listing\Models;

use App\Domain\Agency\Models\Office;
use App\Domain\Geo\Location;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Exceptions\InvalidListingStatusChange;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Outbox\SavesInTransaction;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Database\Factories\ListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One listing for any kind of property: house, unit, land, rural, rental, holiday, commercial or business.
 *
 * Owned by a private seller, an agency, or both (a private sale supported by a licensed agency).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $agency_id
 * @property int|null $seller_id
 * @property int|null $lead_agent_id
 * @property int|null $office_id
 * @property ListingType $listing_type
 * @property PropertyCategory $category
 * @property string $property_type
 * @property ListingStatus $status
 * @property SaleMethod|null $sale_method
 * @property string|null $unit_number
 * @property string|null $street_number
 * @property string|null $street_name
 * @property int|null $suburb_id
 * @property string $suburb_name
 * @property string $state
 * @property string $postcode
 * @property bool $display_street_address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $headline
 * @property string|null $description
 * @property string|null $price_display
 * @property int|null $price_min
 * @property int|null $price_max
 * @property int|null $first_price_min the price guide when first live (Sprint 17.2)
 * @property int|null $first_price_max
 * @property bool $show_price
 * @property bool|null $just_sold_consent
 * @property bool $show_seller_phone
 * @property bool $show_repayments
 * @property bool|null $seller_manages_inspections null: the agency's default (Sprint 47.1)
 * @property list<string>|null $package_jobs_done the package's jobs the agent has done (Sprint 15C.3)
 * @property bool $show_buyer_names_to_seller the seller sees buyers' names, never contact details (Sprint 47.4)
 * @property int|null $rent_per_week
 * @property int|null $bond
 * @property int|null $bedrooms
 * @property int|null $bathrooms
 * @property int|null $ensuites
 * @property int|null $toilets
 * @property int|null $car_spaces
 * @property int|null $garages
 * @property int|null $carports
 * @property string|null $land_area
 * @property string|null $land_area_unit
 * @property string|null $building_area
 * @property string|null $building_area_unit
 * @property int|null $year_built
 * @property string|null $energy_rating
 * @property list<string>|null $features
 * @property string|null $accessibility_details
 * @property bool $photos_arranged
 * @property list<string>|null $extra_portals
 * @property Carbon|null $privacy_consent_at the seller agreed to the Privacy Notice for their private number (Sprint 71.5)
 * @property Carbon|null $live_seen_at when the seller closed "Your listing is live" (Sprint 71.4)
 * @property Carbon|null $auction_at
 * @property Carbon|null $available_from
 * @property Carbon|null $listed_at
 * @property Carbon|null $under_offer_at
 * @property Carbon|null $sold_at
 * @property bool $new_dwelling never lived in (Sprint 18.5)
 * @property string $country AU or US (Sprint 18.5)
 * @property string $currency AUD or USD (Sprint 18.5)
 * @property int|null $sold_price
 * @property bool $sold_price_disclosed
 * @property Carbon|null $withdrawn_at
 * @property string $source
 * @property int|null $seller_package_id
 * @property int $photo_enhancements_used enhanced photos counted against the seller's package (Sprint 44.1)
 * @property string|null $price_mode exact | range | offers_over | hidden
 * @property string|null $zoning
 * @property array<string, mixed>|null $lease_details
 * @property array<string, mixed>|null $business_details
 * @property list<string>|null $highlights
 * @property int|null $listing_score
 * @property array<string, string>|null $ai_assisted field => fingerprint of the AI-written text used
 * @property-read SellerPackage|null $package
 * @property Carbon|null $package_paid_at
 * @property string|null $reaxml_unique_id
 * @property string|null $checkin_token
 * @property bool|null $assistant_enabled
 * @property array<string, string>|null $external_ids
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Listing extends Model
{
    /** @use HasFactory<ListingFactory> */
    use Auditable, BelongsToAgency, HasFactory, HasUlids, SavesInTransaction, SoftDeletes;

    /** Property types used across categories (REAXML category names where they exist). */
    public const PROPERTY_TYPES = [
        'house', 'unit', 'apartment', 'townhouse', 'villa', 'duplex_semi_detached', 'terrace', 'studio',
        'flat', 'acreage_semi_rural', 'block_of_units', 'retirement', 'serviced_apartment',
        'residential_land', 'rural_land', 'farm', 'cropping', 'dairy', 'livestock', 'horticulture',
        'retail', 'office', 'industrial_warehouse', 'hotel_leisure', 'medical_consulting', 'showroom',
        'business', 'other',
    ];

    protected $fillable = [
        'agency_id', 'seller_id', 'lead_agent_id', 'office_id', 'listing_type', 'category', 'property_type',
        'sale_method', 'unit_number', 'street_number', 'street_name', 'suburb_id', 'suburb_name', 'state',
        'postcode', 'display_street_address', 'latitude', 'longitude', 'headline', 'description',
        'price_display', 'price_min', 'price_max', 'show_price', 'show_seller_phone', 'show_repayments', 'accessibility_details', 'seller_manages_inspections', 'show_buyer_names_to_seller', 'rent_per_week', 'bond', 'bedrooms',
        'bathrooms', 'ensuites', 'toilets', 'car_spaces', 'garages', 'carports', 'land_area',
        'land_area_unit', 'building_area', 'building_area_unit', 'year_built', 'energy_rating', 'features', 'new_dwelling', 'country', 'currency',
        'auction_at', 'available_from', 'sold_price', 'sold_price_disclosed', 'source', 'reaxml_unique_id',
        'external_ids', 'price_mode', 'zoning', 'lease_details', 'business_details', 'highlights',
    ];

    protected $attributes = [
        'status' => 'draft',
        'country' => 'AU',
        'currency' => 'AUD',
        'new_dwelling' => false,
        'source' => 'soldly',
        'display_street_address' => true,
        'show_price' => true,
        'show_repayments' => true,
        'sold_price_disclosed' => false,
    ];

    protected function casts(): array
    {
        return [
            'package_jobs_done' => 'array',
            'just_sold_consent' => 'boolean',
            'listing_type' => ListingType::class,
            'category' => PropertyCategory::class,
            'status' => ListingStatus::class,
            'sale_method' => SaleMethod::class,
            'display_street_address' => 'boolean',
            'show_price' => 'boolean',
            'assistant_enabled' => 'boolean',
            'show_seller_phone' => 'boolean',
            'show_repayments' => 'boolean',
            'photos_arranged' => 'boolean',
            'extra_portals' => 'array',
            'live_seen_at' => 'datetime',
            'privacy_consent_at' => 'datetime',
            'seller_manages_inspections' => 'boolean',
            'show_buyer_names_to_seller' => 'boolean',
            'sold_price_disclosed' => 'boolean',
            'features' => 'array',
            'external_ids' => 'array',
            'lease_details' => 'array',
            'business_details' => 'array',
            'highlights' => 'array',
            'listing_score' => 'integer',
            'ai_assisted' => 'array',
            'auction_at' => 'datetime',
            'available_from' => 'date',
            'listed_at' => 'datetime',
            'under_offer_at' => 'datetime',
            'sold_at' => 'datetime',
            'new_dwelling' => 'boolean',
            'withdrawn_at' => 'datetime',
            'package_paid_at' => 'datetime',
        ];
    }

    /**
     * The public id is a ULID, used in URLs and APIs instead of the database id.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function newFactory(): ListingFactory
    {
        return ListingFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (Listing $listing): void {
            if ($listing->price_min !== null && $listing->price_max !== null && $listing->price_min > $listing->price_max) {
                throw new \InvalidArgumentException('The lowest price cannot be higher than the highest price.');
            }

            if (! in_array($listing->property_type, self::PROPERTY_TYPES, true)) {
                throw new \InvalidArgumentException("Unknown property type [{$listing->property_type}].");
            }

            $listing->state = strtoupper($listing->state);
        });

        static::saved(function (Listing $listing): void {
            if ($listing->wasChanged(['latitude', 'longitude']) || $listing->wasRecentlyCreated) {
                Location::sync($listing->getTable(), $listing->id, $listing->latitude, $listing->longitude);
            }

        });

        static::created(function (Listing $listing): void {
            $listing->recordEvent('listing.created', ['status' => $listing->status->value]);
        });

        static::updated(function (Listing $listing): void {
            $listing->recordChangeEvent();
        });

        static::deleted(function (Listing $listing): void {
            $listing->recordEvent('listing.deleted', ['force' => $listing->isForceDeleting()]);
        });

        static::restored(function (Listing $listing): void {
            $listing->recordEvent('listing.restored');
        });
    }

    /**
     * Write an outbox event for this listing. Runs inside the save/delete transaction.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(string $type, array $payload = []): void
    {
        app(Outbox::class)->record('listing', $this->id, $type, $payload, $this->agency_id);
    }

    private function recordChangeEvent(): void
    {
        // restore() saves with deleted_at = null; the restored event covers that.
        $fields = array_values(array_diff(array_keys($this->getChanges()), ['updated_at', 'deleted_at']));

        if ($fields === []) {
            return;
        }

        if (in_array('status', $fields, true)) {
            $from = $this->getOriginal('status');
            $this->recordEvent('listing.status_changed', [
                'from' => $from instanceof ListingStatus ? $from->value : $from,
                'to' => $this->status->value,
                'fields' => $fields,
            ]);

            return;
        }

        $this->recordEvent('listing.updated', ['fields' => $fields]);
    }

    /**
     * The seller package this listing is on.
     *
     * @return BelongsTo<SellerPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SellerPackage::class, 'seller_package_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leadAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_agent_id');
    }

    /**
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }

    /**
     * @return HasMany<ListingMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(ListingMedia::class)->orderBy('position');
    }

    /**
     * @return HasMany<ListingMedia, $this>
     */
    public function photos(): HasMany
    {
        return $this->media()->where('type', MediaType::Photo->value);
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderBy('starts_at');
    }

    /**
     * @return HasMany<ListingPortalState, $this>
     */
    public function portalStates(): HasMany
    {
        return $this->hasMany(ListingPortalState::class);
    }

    /** A private sale (owned by a seller), whether or not an agency supports it. */
    public function isPrivateSale(): bool
    {
        return $this->seller_id !== null;
    }

    /**
     * Move to a new status, stamping the matching date. Refuses moves that make no sense.
     *
     * @throws InvalidListingStatusChange
     */
    public function moveTo(ListingStatus $next): void
    {
        if (! $this->status->canMoveTo($next)) {
            throw InvalidListingStatusChange::from($this->status, $next);
        }

        $this->status = $next;

        if ($next === ListingStatus::Active) {
            $this->firstLive();
        }
        match ($next) {
            ListingStatus::UnderOffer => $this->under_offer_at = now(),
            ListingStatus::Sold, ListingStatus::Leased => $this->sold_at ??= now(),
            ListingStatus::Withdrawn => $this->withdrawn_at = now(),
            default => null,
        };

        $this->save();
    }

    /**
     * A sold or leased listing brought from an agency's old system as history (Sprint 34.1): it
     * was never live on Soldly, so it is never sent to the portals or back to an old CRM.
     */
    public function isImportedHistory(): bool
    {
        return $this->source === 'import' && $this->listed_at === null && in_array($this->status, [ListingStatus::Sold, ListingStatus::Leased], true);
    }

    /** First time live: the listing date, and the price guide results compare the sale with (Sprint 17.2). */
    private function firstLive(): void
    {
        if ($this->listed_at === null) {
            $this->listed_at = now();
            $this->first_price_min ??= $this->price_min;
            $this->first_price_max ??= $this->price_max;
        }
    }

    /**
     * The address as buyers see it. With the street hidden: "Seaview QLD 4000".
     */
    public function displayAddress(): string
    {
        $area = trim("{$this->suburb_name} {$this->state} {$this->postcode}");

        if (! $this->display_street_address || $this->street_name === null) {
            return $area;
        }

        $number = $this->unit_number !== null ? "{$this->unit_number}/{$this->street_number}" : (string) $this->street_number;

        return trim("{$number} {$this->street_name}").', '.$area;
    }

    /**
     * @param  Builder<Listing>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value]);
    }

    /**
     * Listings whose price range overlaps the given budget.
     *
     * @param  Builder<Listing>  $query
     */
    public function scopePriceBetween(Builder $query, ?int $min, ?int $max): void
    {
        if ($max !== null) {
            $query->where(fn (Builder $q) => $q->whereNull('price_min')->orWhere('price_min', '<=', $max));
        }

        if ($min !== null) {
            $query->where(fn (Builder $q) => $q->whereNull('price_max')->orWhere('price_max', '>=', $min));
        }
    }

    /**
     * Listings within a radius of a point (PostGIS when available, a bounding box otherwise).
     *
     * @param  Builder<Listing>  $query
     */
    public function scopeNear(Builder $query, float $latitude, float $longitude, float $kilometres): void
    {
        Location::whereWithin($query, $latitude, $longitude, $kilometres);
    }
}
