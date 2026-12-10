<?php

namespace App\Http\Controllers\Rental;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Start a rental listing (Sprint 17.3): an agency's, or a private landlord leasing their own home. */
class NewRentalController extends Controller
{
    public const TYPES = ['house' => 'House', 'unit' => 'Unit', 'apartment' => 'Apartment', 'townhouse' => 'Townhouse', 'villa' => 'Villa', 'duplex_semi_detached' => 'Duplex or semi', 'terrace' => 'Terrace', 'studio' => 'Studio'];

    public static function routes(string $area): void
    {
        Route::get('rentals/new', [self::class, 'create'])->defaults('area', $area)->name('rentals.create');
        Route::post('rentals', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:20,60')->name('rentals.store');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('listing/new-rental', ['area' => $request->route('area'), 'types' => self::TYPES]);
    }

    public function store(Request $request, SellerStart $start, CurrentAgency $current, AuditLogger $audit): RedirectResponse
    {
        $area = (string) $request->route('area');
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate([
            'street_address' => ['required', 'string', 'max:160'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])],
            'postcode' => ['required', 'digits:4'],
            'property_type' => ['required', Rule::in(array_keys(self::TYPES))],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'car_spaces' => ['nullable', 'integer', 'min:0', 'max:20'],
            'rent_per_week' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        [$unit, $number, $street] = $start->splitStreet((string) $data['street_address']);
        $agencyId = $area === 'seller'
            ? ($user->storefront_id !== null ? Storefront::query()->find($user->storefront_id)?->agency_id : null)
            : $current->id();
        abort_if($area !== 'seller' && $agencyId === null, 404);

        $listing = new Listing([
            'agency_id' => $agencyId, 'seller_id' => $area === 'seller' ? $user->id : null, 'lead_agent_id' => $area === 'seller' ? null : $user->id,
            'listing_type' => ListingType::Rental, 'category' => PropertyCategory::Residential, 'property_type' => $data['property_type'],
            'unit_number' => $unit, 'street_number' => $number, 'street_name' => $street, 'suburb_name' => trim((string) $data['suburb']),
            'state' => $data['state'], 'postcode' => $data['postcode'], 'bedrooms' => $data['bedrooms'] ?? null, 'bathrooms' => $data['bathrooms'] ?? null,
            'car_spaces' => $data['car_spaces'] ?? null, 'rent_per_week' => $data['rent_per_week'] ?? null, 'source' => 'soldly',
        ]);
        $listing->save();
        $audit->log('listing.created', $listing, [], ['type' => 'rental'], $user);

        return redirect("/{$area}/listings/{$listing->public_id}/edit")->with('status', 'Your rental listing is started. Add the details and photos.');
    }
}
