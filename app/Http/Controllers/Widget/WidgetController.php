<?php

namespace App\Http\Controllers\Widget;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\V2\ApiV2;
use App\Domain\Brand\BrandKits;
use App\Domain\Brand\Fonts;
use App\Domain\Contact\Contacts;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Inbox\Inbox;
use App\Domain\Inspection\Inspections;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Shared\Security\Turnstile;
use App\Http\Controllers\Controller;
use App\Rules\HumanVerified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * What the website widget reads and sends (Sprint 13.4): the agency's brand, its listings and
 * sold results as buyers see them, and enquiries and bookings that go through the same steps
 * as the storefront's own forms. Leads count as "Website widget".
 */
class WidgetController extends Controller
{
    /** The consent words the widget shows next to its marketing checkbox. */
    public const CONSENT = 'Yes, :agency can email me about other homes I might like. I can unsubscribe at any time.';

    public function __construct(private readonly ApiV2 $v2, private readonly PublicListings $public) {}

    public function config(Request $request, BrandKits $brands, Turnstile $turnstile): JsonResponse
    {
        $agency = $this->agency($request);
        $brand = $brands->resolve($agency)->toArray();
        $font = Fonts::webFile((string) $brand['body_font'], false);

        return response()->json(['data' => [
            'agency' => $agency->name,
            'brand' => ['colour' => $brand['colour'], 'accent' => $brand['accent'] ?? null, 'text_on' => $brand['text_on'], 'font' => $brand['body_css'], 'font_url' => $font !== null ? url('/brand-fonts/'.$font) : null, 'logo_url' => $brand['logo_url']],
            'legal' => $brand['legal'],
            'consent' => str_replace(':agency', $agency->name, self::CONSENT),
            'turnstile_site_key' => $turnstile->siteKey(),
        ]]);
    }

    public function listings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:buy,rent,sold'], 'suburb' => ['nullable', 'string', 'max:60'], 'min' => ['nullable', 'integer', 'min:0'], 'max' => ['nullable', 'integer', 'min:0'],
            'beds' => ['nullable', 'integer', 'min:0', 'max:10'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $type = $data['type'] ?? 'buy';
        $query = $this->query($request)->with('photos')
            ->when($type === 'sold', fn (Builder $q) => $q->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->where('sold_at', '>=', now()->subYear())->orderByDesc('sold_at'))
            ->when($type !== 'sold', fn (Builder $q) => $q->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])
                ->where('listing_type', $type === 'rent' ? ListingType::Rental->value : ListingType::Sale->value)->orderByDesc('listed_at'))
            ->when(isset($data['suburb']), fn (Builder $q) => $q->whereRaw('lower(suburb_name) like ?', ['%'.mb_strtolower(str_replace(['%', '_'], '', (string) $data['suburb'])).'%']))
            ->when(isset($data['min']), fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('price_max', '>=', $data['min'])->orWhere(fn (Builder $q) => $q->whereNull('price_max')->where('price_min', '>=', $data['min']))))
            ->when(isset($data['max']), fn (Builder $q) => $q->where('price_min', '<=', $data['max']))
            ->when(isset($data['beds']), fn (Builder $q) => $q->where('bedrooms', '>=', $data['beds']));
        $page = $query->paginate(12, ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(function (Listing $l) {
                $p = $this->public->page($l);

                return [
                    'id' => $l->public_id, 'status' => $l->status->value, 'headline' => $l->headline, 'address' => $l->status === ListingStatus::Sold && $l->just_sold_consent !== true ? $l->suburb_name : $l->displayAddress(),
                    'suburb' => $l->suburb_name, 'price' => $p['price'], 'bedrooms' => $l->bedrooms, 'bathrooms' => $l->bathrooms, 'car_spaces' => $l->car_spaces,
                    'photo' => isset($p['photos'][0]) ? ['url' => url($p['photos'][0]['src']), 'alt' => $p['photos'][0]['alt']] : null,
                    'next_inspection' => $l->inspections()->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->value('starts_at'),
                ];
            })->values(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        $model = $this->query($request)->where('public_id', strtolower($listing))->whereIn('status', array_map(fn ($s) => $s->value, PublicListings::VISIBLE))->firstOrFail();

        return response()->json(['data' => $this->v2->listing($model, ['listings:read', 'listings:sold'])]);
    }

    public function enquire(Request $request, ListingEnquiries $enquiries, Contacts $contacts): JsonResponse
    {
        $data = $this->human($request, [
            'listing_id' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'], 'message' => ['nullable', 'string', 'max:2000'],
            'wants_documents' => ['boolean'], 'marketing' => ['boolean'],
        ]);
        $listing = $this->query($request)->where('public_id', strtolower((string) $data['listing_id']))->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->firstOrFail();
        $host = (string) $request->attributes->get('widget')['host'];
        $enquiries->receive($listing, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null, 'documents' => (bool) ($data['wants_documents'] ?? false)], EnquirySource::Widget, null, 'Website widget ('.$host.')');
        if ((bool) ($data['marketing'] ?? false)) {
            $agency = $this->agency($request);
            $contact = $contacts->match(Inbox::ownerFor($listing), (string) $data['name'], (string) $data['email'], $data['phone'] ?? null, 'enquiry:widget');
            $contacts->giveConsent($contact, 'widget:'.$host, null, null, str_replace(':agency', $agency->name, self::CONSENT));
        }

        return response()->json(['message' => 'Thanks. Your enquiry has gone to the agent, who will be in touch soon.'], 201);
    }

    public function book(Request $request, int $inspection, Inspections $inspections): JsonResponse
    {
        $data = $this->human($request, ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'], 'people' => ['nullable', 'integer', 'min:1', 'max:6']]);
        $model = Inspection::query()->whereIn('listing_id', $this->query($request)->select('id'))->whereKey($inspection)->firstOrFail();
        try {
            $inspections->book($model, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null, 'people' => (int) ($data['people'] ?? 1)], 'widget');
        } catch (ValidationException $e) {
            return response()->json(['message' => (string) collect($e->errors())->flatten()->first()], 409);
        }

        return response()->json(['message' => 'Booked. We’ve emailed you the details and a calendar invitation.'], 201);
    }

    /**
     * Validate with the honeypot and the bot check every public form uses.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function human(Request $request, array $rules): array
    {
        return $request->validate([...$rules, 'website' => ['nullable', 'max:0'], 'cf-turnstile-response' => [new HumanVerified($request->ip())]],
            ['website.max' => 'Something went wrong. Please try again.', 'phone.regex' => 'Enter a phone number, or leave it empty.']);
    }

    /**
     * @return Builder<Listing>
     */
    private function query(Request $request): Builder
    {
        return Listing::acrossAgencies()->where('agency_id', $this->agency($request)->id)->where('is_sandbox', false)->whereNotNull('listed_at');
    }

    private function agency(Request $request): Agency
    {
        /** @var array{agency_id: int} $widget */
        $widget = $request->attributes->get('widget');

        return Agency::query()->findOrFail($widget['agency_id']);
    }
}
