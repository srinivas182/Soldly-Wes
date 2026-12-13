<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agent\Calendar\CalendarFailed;
use App\Domain\Agent\Calendar\CalendarProviders;
use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Agent\Models\CalendarConnection;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Connecting an agent's Google or Microsoft 365 calendar (Sprint 14.4). */
class CalendarController extends Controller
{
    public function __construct(private readonly CalendarProviders $providers, private readonly CalendarSync $sync) {}

    public function connect(Request $request, string $provider): RedirectResponse
    {
        if (! $this->providers->for($provider)->configured()) {
            return back()->with('status', $this->providers->for($provider)->label().' is available soon.');
        }
        $state = Str::random(40);
        $request->session()->put('calendar_state', ['state' => $state, 'provider' => $provider, 'back' => url()->previous('/agent')]);

        return redirect()->away($this->providers->for($provider)->authUrl($state, $this->redirect($provider)));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $saved = (array) $request->session()->pull('calendar_state', []);
        $back = (string) ($saved['back'] ?? '/agent');
        if (($saved['state'] ?? null) === null || ! hash_equals((string) $saved['state'], (string) $request->query('state', '')) || ($saved['provider'] ?? '') !== $provider) {
            return redirect($back)->with('status', 'That didn’t work. Try connecting your calendar again.');
        }
        if ($request->query('error') !== null || ! is_string($request->query('code'))) {
            return redirect($back)->with('status', 'Your calendar wasn’t connected.');
        }
        try {
            $tokens = $this->providers->for($provider)->exchange((string) $request->query('code'), $this->redirect($provider));
        } catch (CalendarFailed $e) {
            return redirect($back)->with('status', $e->getMessage());
        }
        $connection = CalendarConnection::query()->updateOrCreate(['user_id' => $this->user($request)->id, 'provider' => $provider], [
            'account_email' => $tokens['email'], 'tokens' => ['access' => $tokens['access'], 'refresh' => $tokens['refresh'], 'expires_at' => $tokens['expires_at']],
            'status' => 'active', 'sync_token' => null, 'last_error' => null,
        ]);
        $this->sync->sync($connection);

        return redirect($back)->with('status', $this->providers->for($provider)->label().' connected. Your appointments are in it, and your busy times block booking times in '.Brand::name().'.');
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        CalendarConnection::query()->where('user_id', $this->user($request)->id)->where('provider', $provider)->delete();

        return back()->with('status', 'Calendar disconnected. '.Brand::name().' no longer reads or changes it.');
    }

    private function redirect(string $provider): string
    {
        return url("/calendar/{$provider}/callback");
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
