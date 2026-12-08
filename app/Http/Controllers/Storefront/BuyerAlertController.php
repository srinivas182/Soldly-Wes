<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Notifications\ConfirmBuyerAlert;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbSearch;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\PropertyType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Get alerts for homes like this": buyers save a search on any storefront. Confirmed alerts
 * are the real buyers counted on sellers' estimates.
 */
class BuyerAlertController extends Controller
{
    public function create(Request $request, Seo $seo): Response
    {
        $seo->set([
            'title' => 'Home alerts',
            'description' => 'Hear first about homes for sale in the suburbs you want, including private sales. Free, and you can stop at any time.',
            'indexable' => true,
            'canonical' => '/buyer-alerts',
        ]);

        $suburbId = $request->integer('suburb');
        $suburb = $suburbId > 0 ? Suburb::query()->find($suburbId) : null;

        return Inertia::render('storefront/buyer-alerts', [
            'initialSuburbs' => $suburb !== null ? [['id' => $suburb->id, 'label' => $suburb->label()]] : [],
            'propertyTypes' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
            'consentText' => config('consent.buyer_alerts.text'),
        ]);
    }

    public function suburbs(Request $request, SuburbSearch $search): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        return response()->json([
            'data' => mb_strlen($query) > 60 ? [] : $search->search($query, 8)
                ->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values(),
        ]);
    }

    public function store(Request $request, CurrentStorefront $storefront, ConsentRecorder $consents, Funnel $funnel): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'suburb_ids' => ['required', 'array', 'min:1', 'max:10'],
            'suburb_ids.*' => ['integer', 'distinct', Rule::exists('suburbs', 'id')],
            'property_types' => ['array', 'max:4'],
            'property_types.*' => [Rule::enum(PropertyType::class)],
            'min_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'max_price' => ['nullable', 'integer', 'min:0', 'max:100000000', 'gte:min_price'],
            'min_bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
            'consent' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], [
            'suburb_ids.required' => 'Choose at least one suburb.',
            'consent.accepted' => 'Tick the box to agree to alert emails.',
            'max_price.gte' => 'The highest price must be more than the lowest.',
        ]);

        $email = mb_strtolower((string) $data['email']);
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $email,
                'password' => Hash::make(Str::password(32)),
            ]);
            $user->forceFill(['storefront_id' => $storefront->id()])->save();
            event(new Registered($user));
        }

        $search = BuyerSearch::query()->create([
            'user_id' => $user->id,
            'storefront_id' => $storefront->id(),
            'property_types' => array_values(array_unique($data['property_types'] ?? [])),
            'min_price' => $data['min_price'] ?? null,
            'max_price' => $data['max_price'] ?? null,
            'min_bedrooms' => $data['min_bedrooms'] ?? null,
            'token' => Str::random(48),
        ]);
        $search->suburbs()->sync($data['suburb_ids']);
        $funnel->record($request, 'alert_created');

        // A signed-in buyer adding an alert to their own verified account needs no second step.
        $signedIn = $request->user();
        if ($signedIn instanceof User && $signedIn->id === $user->id && $user->hasVerifiedEmail()) {
            $search->forceFill(['confirmed_at' => now()])->save();
            $consents->record('buyer_alerts', 'buyer_alert_form', $request, $user->id, $user->email);

            return back()->with('status', 'buyer-alert-saved');
        }

        $user->notify(new ConfirmBuyerAlert($search, $search->suburbs->map(fn (Suburb $s) => $s->name)->join(', ', ' and ')));

        return back()->with('status', 'buyer-alert-check-email');
    }

    public function confirm(string $token, Request $request, ConsentRecorder $consents): Response
    {
        $search = $this->search($token);

        if ($search->confirmed_at === null && $search->stopped_at === null) {
            $search->forceFill(['confirmed_at' => now()])->save();
            if (! $search->user->hasVerifiedEmail()) {
                $search->user->markEmailAsVerified();
            }
            $consents->record('buyer_alerts', 'buyer_alert_confirm', $request, $search->user_id, $search->user->email);
        }

        return Inertia::render('storefront/buyer-alert-status', ['state' => $search->stopped_at === null ? 'confirmed' : 'stopped']);
    }

    public function stop(string $token, ConsentRecorder $consents): Response
    {
        $search = $this->search($token);

        if ($search->stopped_at === null) {
            $search->forceFill(['stopped_at' => now()])->save();
            if (! BuyerSearch::query()->where('user_id', $search->user_id)->live()->exists()) {
                $consents->withdraw('buyer_alerts', $search->user_id, $search->user->email);
            }
        }

        return Inertia::render('storefront/buyer-alert-status', ['state' => 'stopped']);
    }

    private function search(string $token): BuyerSearch
    {
        abort_unless(strlen($token) === 48, 404);

        return BuyerSearch::query()->where('token', $token)->with('user')->firstOrFail();
    }
}
