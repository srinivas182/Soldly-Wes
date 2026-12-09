<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\Alerts;
use App\Domain\Buyer\BuyerProfiles;
use App\Domain\Buyer\BuyerSearches;
use App\Domain\Buyer\Matching\MatchScores;
use App\Domain\Buyer\Models\BuyerProfile;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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
        $suburbs = $suburbId > 0 ? Suburb::query()->whereKey($suburbId)->get() : new Collection;
        // "Get alerts for this search" from the results page passes its filters (Sprint 9.2).
        $name = trim((string) $request->query('suburb_name', ''));
        if ($suburbs->isEmpty() && $name !== '' && mb_strlen($name) <= 60) {
            $suburbs = Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orWhere('postcode', $name)->orderBy('name')->limit(3)->get();
        }
        $group = collect((array) config('buyers.type_groups'))->search(fn ($types) => in_array((string) $request->query('property_type', ''), (array) $types, true));
        $int = fn (string $key) => is_numeric($request->query($key)) ? max(0, (int) $request->query($key)) : null;

        return Inertia::render('storefront/buyer-alerts', [
            'initialSuburbs' => $suburbs->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values(),
            'initial' => [
                'property_types' => is_string($group) ? [$group] : [],
                'min_price' => $int('min'),
                'max_price' => $int('max'),
                'min_bedrooms' => $int('beds'),
            ],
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
        app(MatchScores::class)->searchChanged($search);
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

    /** The page every alert email links to: how often, stop this alert, or stop every email. */
    public function manage(string $token, Request $request, Alerts $alerts): Response
    {
        $search = $this->search($token);
        $search->load('suburbs');
        $alerts->opened($search);

        return Inertia::render('storefront/buyer-alert-manage', [
            'token' => $search->token,
            'label' => $search->label(),
            'summary' => $search->summary(),
            'frequency' => $search->frequency,
            'live' => $search->isLive(),
            'emails_stopped' => BuyerProfile::query()->where('user_id', $search->user_id)->whereNotNull('emails_stopped_at')->exists(),
            'focus_all' => $request->boolean('all'),
        ]);
    }

    public function frequency(string $token, Request $request): RedirectResponse
    {
        $search = $this->search($token);
        $data = $request->validate(['frequency' => ['required', Rule::in(BuyerSearches::FREQUENCIES)]]);
        $search->forceFill(['frequency' => $data['frequency']])->save();

        return back()->with('status', match ($data['frequency']) {
            'instant' => 'You will hear about new homes straight away.',
            'daily' => 'You will get one email a day with new homes.',
            'weekly' => 'You will get one email a week with new homes.',
            default => 'This alert is paused. Nothing is sent until you turn it back on.',
        });
    }

    /** One-click unsubscribe from the mail app (RFC 8058): no page, no questions. */
    public function unsubscribe(string $token, ConsentRecorder $consents): HttpResponse
    {
        $search = $this->search($token);
        if ($search->stopped_at === null) {
            $search->forceFill(['stopped_at' => now()])->save();
            if (! BuyerSearch::query()->where('user_id', $search->user_id)->live()->exists()) {
                $consents->withdraw('buyer_alerts', $search->user_id, $search->user->email);
            }
        }

        return response('Unsubscribed.', 200, ['Content-Type' => 'text/plain']);
    }

    /** "Stop all alert emails" from any alert email. */
    public function stopAll(string $token, BuyerProfiles $profiles, ConsentRecorder $consents): Response
    {
        $search = $this->search($token);
        $profiles->stopEmails($search->user);
        $consents->withdraw('buyer_alerts', $search->user_id, $search->user->email);

        return Inertia::render('storefront/buyer-alert-status', ['state' => 'all_stopped']);
    }

    /** "Keep my alert" from the yearly "still looking?" email. */
    public function keep(string $token, Alerts $alerts): Response
    {
        $search = $this->search($token);
        $alerts->opened($search);

        return Inertia::render('storefront/buyer-alert-status', ['state' => $search->isLive() ? 'kept' : 'stopped']);
    }

    private function search(string $token): BuyerSearch
    {
        abort_unless(strlen($token) === 48, 404);

        return BuyerSearch::query()->where('token', $token)->with('user')->firstOrFail();
    }
}
