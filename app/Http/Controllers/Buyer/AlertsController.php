<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\BuyerSearches;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\PushSubscription;
use App\Domain\Buyer\Push\WebPush;
use App\Domain\Buyer\SearchFromWords;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\PropertyType;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's saved searches in their account: full criteria, how often (instant, daily, weekly or
 * off) and how (email, phone notifications), plus turning phone notifications on for a device.
 */
class AlertsController extends Controller
{
    public function __construct(private readonly BuyerSearches $searches) {}

    public function index(Request $request, WebPush $push): Response
    {
        $user = $this->user($request);

        return Inertia::render('areas/buyer/alerts', [
            'searches' => BuyerSearch::query()->where('user_id', $user->id)->with('suburbs')->latest('id')->get()->map(fn (BuyerSearch $s) => [
                'id' => $s->id,
                'label' => $s->label(),
                'summary' => $s->summary(),
                'live' => $s->isLive(),
                'confirmed' => $s->confirmed_at !== null,
                'form' => [
                    'name' => (string) $s->name,
                    'suburbs' => $s->suburbs->map(fn (Suburb $suburb) => ['id' => $suburb->id, 'label' => $suburb->label()])->values(),
                    'radius_km' => $s->radius_km,
                    'property_types' => $s->property_types,
                    'min_price' => $s->min_price,
                    'max_price' => $s->max_price,
                    'min_bedrooms' => $s->min_bedrooms,
                    'min_bathrooms' => $s->min_bathrooms,
                    'min_car_spaces' => $s->min_car_spaces,
                    'min_land_m2' => $s->min_land_m2,
                    'features' => $s->features ?? [],
                    'keywords' => (string) $s->keywords,
                    'sale_methods' => $s->sale_methods ?? [],
                    'private_only' => $s->private_only,
                    'frequency' => $s->frequency,
                    'channels' => $s->channelList(),
                ],
            ])->values(),
            'options' => [
                'types' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
                'features' => $this->featureOptions(),
                'sale_methods' => array_map(fn (SaleMethod $m) => ['value' => $m->value, 'label' => $m->label()], SaleMethod::cases()),
                'max_radius' => (int) config('buyers.max_radius_km', 30),
            ],
            'push' => [
                'key' => $push->configured() ? $push->publicKey() : null,
                'devices' => PushSubscription::query()->where('user_id', $user->id)->count(),
            ],
            'ai' => app(SearchFromWords::class)->available(),
            'emails_stopped' => BuyerProfile::query()->where('user_id', $user->id)->whereNotNull('emails_stopped_at')->exists(),
        ]);
    }

    public function store(Request $request, ConsentRecorder $consents): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(BuyerSearches::rules($request->all()), BuyerSearches::messages());
        $house = Storefront::query()->where('is_house', true)->value('id');
        $this->searches->save($user, $data, null, $house !== null ? (int) $house : null);
        $consents->record('buyer_alerts', 'buyer_account', $request, $user->id, $user->email);

        return back()->with('status', 'Your search is saved.');
    }

    public function update(Request $request, BuyerSearch $search): RedirectResponse
    {
        $user = $this->owned($request, $search);
        $this->searches->save($user, $request->validate(BuyerSearches::rules($request->all()), BuyerSearches::messages()), $search);

        return back()->with('status', 'Your search is updated.');
    }

    public function stop(Request $request, BuyerSearch $search): RedirectResponse
    {
        $this->owned($request, $search);
        $search->forceFill(['stopped_at' => now()])->save();

        return back()->with('status', 'That alert has stopped.');
    }

    public function restart(Request $request, BuyerSearch $search): RedirectResponse
    {
        $this->owned($request, $search);
        $search->forceFill(['stopped_at' => null, 'keep_asked_at' => null, 'last_opened_at' => now(), 'confirmed_at' => $search->confirmed_at ?? now()])->save();

        return back()->with('status', 'That alert is back on.');
    }

    public function destroy(Request $request, BuyerSearch $search): RedirectResponse
    {
        $this->owned($request, $search);
        $search->delete();

        return back()->with('status', 'That search is deleted.');
    }

    /** "Describe what you want": AI turns the buyer's words into criteria for them to check. */
    public function understand(Request $request, SearchFromWords $words): JsonResponse
    {
        $data = $request->validate(['words' => ['required', 'string', 'max:600']]);
        abort_unless($words->available(), 503, 'Describing your search is not available right now.');

        return response()->json(['criteria' => $words->understand((string) $data['words'])]);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:40'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);
        if (strlen(WebPush::unb64((string) $data['keys']['p256dh'])) !== 65 || strlen(WebPush::unb64((string) $data['keys']['auth'])) !== 16) {
            return back()->withErrors(['endpoint' => 'This browser sent keys we could not use.']);
        }
        PushSubscription::query()->updateOrCreate(['endpoint_hash' => hash('sha256', (string) $data['endpoint'])], [
            'user_id' => $user->id,
            'endpoint' => $data['endpoint'],
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
            'label' => $data['label'] ?? null,
        ]);

        return back()->with('status', 'Phone notifications are on for this device.');
    }

    public function unsubscribe(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $endpoint = (string) $request->input('endpoint', '');
        PushSubscription::query()->where('user_id', $user->id)
            ->when($endpoint !== '', fn ($q) => $q->where('endpoint_hash', hash('sha256', $endpoint)))
            ->delete();

        return back()->with('status', 'Phone notifications are off.');
    }

    /**
     * Sprint 71.1: grouped under socialrealestate.ai's headings, so the long list reads in parts.
     *
     * @return list<array{value: string, label: string, group: string}>
     */
    private function featureOptions(): array
    {
        $options = [];
        $headings = (array) config('listing.feature_groups');
        foreach ((array) config('listing.features') as $group => $items) {
            foreach ((array) $items as $key => $label) {
                $options[] = ['value' => (string) $key, 'label' => (string) $label, 'group' => (string) ($headings[$group] ?? $group)];
            }
        }

        return $options;
    }

    private function owned(Request $request, BuyerSearch $search): User
    {
        $user = $this->user($request);
        abort_unless($search->user_id === $user->id, 404);

        return $user;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
