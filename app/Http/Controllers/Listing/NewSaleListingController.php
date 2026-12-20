<?php

namespace App\Http\Controllers\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Studio\PriceRules;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Rental\NewRentalController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Start a sale listing from the back office (Sprint 48.25): an agent's own, or one the principal or
 * admin starts for an agent. The address and the basics, then the Listing Studio. Before, a sale
 * listing could only come from a seller, a CRM sync or an import.
 */
class NewSaleListingController extends Controller
{
    public const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    private const LEADS = [AgencyRole::Principal, AgencyRole::Admin, AgencyRole::Agent];

    public function __construct(private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        Route::get('listings/new', [self::class, 'create'])->defaults('area', $area)->name('listings.create');
        Route::post('listings/new', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:30,60')->name('listings.store');
    }

    public function create(Request $request): Response
    {
        $area = (string) $request->route('area');
        $agency = $this->agency();

        return Inertia::render('listing/new-listing', [
            'area' => $area,
            'types' => NewRentalController::TYPES,
            'methods' => collect(SaleMethod::cases())->mapWithKeys(fn (SaleMethod $m) => [$m->value => $m->label()]),
            'states' => self::STATES,
            'defaultState' => in_array($agency->licence_state, self::STATES, true) ? $agency->licence_state : 'NSW',
            // The principal or admin chooses who leads it; an agent's listing is their own.
            'agents' => $area === 'agency' ? $this->agents($agency) : [],
            'me' => $request->user()?->id,
        ]);
    }

    public function store(Request $request, SellerStart $start, AuditLogger $audit): RedirectResponse
    {
        $area = (string) $request->route('area');
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $agency = $this->agency();
        $data = $request->validate([
            'street_address' => ['required', 'string', 'max:160'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(self::STATES)],
            'postcode' => ['required', 'digits:4'],
            'property_type' => ['required', Rule::in(array_keys(NewRentalController::TYPES))],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'car_spaces' => ['nullable', 'integer', 'min:0', 'max:20'],
            'sale_method' => ['required', Rule::enum(SaleMethod::class)],
            'price_min' => ['nullable', 'integer', 'min:1000', 'max:100000000'],
            'price_max' => ['nullable', 'integer', 'min:1000', 'max:100000000', 'gte:price_min'],
            'lead_agent_id' => ['nullable', 'integer'],
        ], [
            'postcode.digits' => 'Enter the 4-digit postcode.',
            'price_max.gte' => 'The top of the price guide must be at least the bottom.',
        ]);

        $lead = (int) $user->id;
        if ($area === 'agency' && ($data['lead_agent_id'] ?? null) !== null) {
            $lead = (int) $data['lead_agent_id'];
            if (! collect($this->agents($agency))->contains('id', $lead)) {
                throw ValidationException::withMessages(['lead_agent_id' => 'Choose someone on your team.']);
            }
        }

        [$unit, $number, $street] = $start->splitStreet((string) $data['street_address']);
        $min = $data['price_min'] ?? null;
        $listing = new Listing([
            'agency_id' => $agency->id, 'lead_agent_id' => $lead,
            'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => $data['property_type'],
            'unit_number' => $unit, 'street_number' => $number, 'street_name' => $street, 'suburb_name' => trim((string) $data['suburb']),
            'state' => $data['state'], 'postcode' => $data['postcode'],
            'bedrooms' => $data['bedrooms'] ?? null, 'bathrooms' => $data['bathrooms'] ?? null, 'car_spaces' => $data['car_spaces'] ?? null,
            'sale_method' => $data['sale_method'], 'price_min' => $min, 'price_max' => $data['price_max'] ?? $min,
            'source' => 'soldly',
        ]);
        // How buyers see the price follows what was entered, so the studio and the listing show it at once.
        $listing->price_mode = match (true) {
            $min === null => null,
            $data['sale_method'] === SaleMethod::OffersOver->value => 'offers_over',
            ($data['price_max'] ?? $min) > $min => 'range',
            default => 'exact',
        };
        if ($listing->price_mode === 'exact' || $listing->price_mode === 'offers_over') {
            $listing->price_max = null;
        }
        $listing->price_display = PriceRules::display($listing);
        $listing->save();
        $audit->log('listing.created', $listing, [], ['type' => 'sale', 'lead_agent_id' => $lead], $user);

        return redirect("/{$area}/listings/{$listing->public_id}/edit")->with('status', 'Your listing is started. Add the description and photos, then send it for approval.');
    }

    /** @return list<array{id: int, name: string}> people who can lead a listing: principals, admins and agents */
    private function agents(Agency $agency): array
    {
        $ids = AgencyMembership::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('status', 'active')
            ->get()->filter(fn (AgencyMembership $m) => in_array($m->role, self::LEADS, true))->pluck('user_id')->all();

        return array_values(User::query()->whereIn('id', $ids)->orderBy('name')->get()
            ->map(fn (User $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->all());
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        abort_if($this->current->role() === AgencyRole::Assistant, 403);

        return $agency;
    }
}
