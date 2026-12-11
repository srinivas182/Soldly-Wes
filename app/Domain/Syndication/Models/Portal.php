<?php

namespace App\Domain\Syndication\Models;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalMethod;
use Illuminate\Database\Eloquent\Model;

/**
 * A property portal SoldSolo can publish to (realestate.com.au, Domain, Homely and others).
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property PortalMethod $method
 * @property string|null $website
 * @property bool $is_active
 * @property int $sort_order
 * @property array<string, mixed>|null $settings
 * @property list<string>|null $kinds
 * @property list<string>|null $states
 * @property bool $default_on
 * @property string $group
 * @property string $directory_status
 * @property string $connector
 */
class Portal extends Model
{
    protected $fillable = ['key', 'name', 'method', 'website', 'is_active', 'sort_order', 'settings', 'kinds', 'states', 'default_on', 'group', 'directory_status', 'connector'];

    protected function casts(): array
    {
        return [
            'method' => PortalMethod::class,
            'is_active' => 'boolean',
            'settings' => 'array',
            'kinds' => 'array',
            'states' => 'array',
            'default_on' => 'boolean',
        ];
    }

    /** The kind of listing, as portals group them. */
    public static function kindOf(Listing $listing): string
    {
        if ($listing->listing_type === ListingType::Rental && $listing->category === PropertyCategory::Residential) {
            return 'rental';
        }

        return $listing->category->value;
    }

    public const GROUPS = [
        'main' => 'Main portals',
        'commercial' => 'Commercial',
        'business' => 'Businesses for sale',
        'rural' => 'Rural and farms',
        'new_homes' => 'New homes and land',
        'overseas' => 'Overseas buyers',
        'auction' => 'Online auctions',
        'rental' => 'Rentals and applications',
        'marketing' => 'Marketing tools',
        'new_zealand' => 'New Zealand',
    ];

    public function isReady(): bool
    {
        return $this->directory_status === 'ready';
    }

    /** Whether this portal takes this kind of listing in this state. */
    public function suits(Listing $listing): bool
    {
        $kinds = $this->kinds ?? ['residential', 'rental', 'land', 'rural'];
        $states = $this->states;

        return in_array(self::kindOf($listing), $kinds, true) && ($states === null || $states === [] || in_array($listing->state, $states, true));
    }
}
