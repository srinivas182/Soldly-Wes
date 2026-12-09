<?php

namespace App\Http\Controllers\Campaigns;

use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Campaigns;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Campaigns\SocialConnect;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * "Brand and marketing" → Campaigns and Social accounts (Sprint 12.5), for principals: what each
 * moment does, the agency's campaigns with results, and the connected pages.
 */
class CampaignSettingsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Campaigns $campaigns, private readonly SocialConnect $social) {}

    public function index(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/marketing/campaigns', [
            'moments' => collect(Campaign::MOMENTS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, ...$this->campaigns->settings($agency, $key)])->values(),
            'channels' => config('campaigns.channels'),
            'groups' => config('campaigns.groups'),
            'smsMoments' => config('campaigns.sms_moments'),
            'campaigns' => Campaign::query()->with('listing')->where('agency_id', $agency->id)->latest('id')->limit(50)->get()->map(fn (Campaign $c) => [
                'id' => $c->id, 'moment' => $c->label(), 'status' => $c->status, 'address' => $c->listing?->displayAddress(), 'created_at' => $c->created_at?->toDateString(),
                'results' => $this->campaigns->results($c),
            ])->values(),
            'connected' => count($this->social->present($agency)) > 0,
        ]);
    }

    public function update(Request $request, string $moment): RedirectResponse
    {
        $data = $request->validate([
            'approval' => ['required', Rule::in(['agent', 'automatic', 'off'])],
            'channels' => ['array'], 'channels.*' => ['string'],
            'groups' => ['array'], 'groups.*' => ['string'],
            'nearby' => ['boolean'],
            'send_hour' => ['required', 'integer', 'between:7,19'],
        ]);
        $this->campaigns->saveSettings($this->agency(), $moment, [
            'approval' => $data['approval'], 'channels' => array_values($data['channels'] ?? []), 'groups' => array_values($data['groups'] ?? []),
            'nearby' => (bool) ($data['nearby'] ?? false), 'send_hour' => (int) $data['send_hour'],
        ], $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function social(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/marketing/social', [
            'accounts' => $this->social->present($agency),
            'meta' => $this->social->configured('meta'),
            'linkedin' => $this->social->configured('linkedin'),
        ]);
    }

    public function connect(Request $request, string $platform): SymfonyResponse
    {
        abort_unless(in_array($platform, ['meta', 'linkedin'], true), 404);
        $state = Str::random(40);
        $request->session()->put('social_connect', ['state' => $state, 'platform' => $platform, 'agency' => $this->agency()->id]);

        return Inertia::location($this->social->authorizeUrl($platform, $state, url("/agency/marketing/social/{$platform}/callback")));
    }

    public function callback(Request $request, string $platform): RedirectResponse
    {
        $saved = (array) $request->session()->pull('social_connect', []);
        $agency = $this->agency();
        if (($saved['state'] ?? null) === null || ! hash_equals((string) $saved['state'], (string) $request->query('state', '')) || ($saved['platform'] ?? null) !== $platform || ($saved['agency'] ?? null) !== $agency->id) {
            return redirect('/agency/marketing/social')->with('status', 'That sign-in didn\'t match. Please try again.');
        }
        if (! is_string($request->query('code'))) {
            return redirect('/agency/marketing/social')->with('status', 'Nothing was connected.');
        }
        try {
            $count = $this->social->connect($platform, $agency, (string) $request->query('code'), url("/agency/marketing/social/{$platform}/callback"), $this->user($request));
        } catch (ValidationException $e) {
            return redirect('/agency/marketing/social')->with('status', (string) collect($e->errors())->flatten()->first());
        }

        return redirect('/agency/marketing/social')->with('status', "Connected {$count} ".($count === 1 ? 'account' : 'accounts').'. Turn off any you don\'t want campaigns to post to.');
    }

    public function toggle(Request $request, int $account): RedirectResponse
    {
        $a = SocialAccount::query()->where('agency_id', $this->agency()->id)->whereKey($account)->firstOrFail();
        $a->forceFill(['enabled' => $request->boolean('enabled')])->save();

        return back()->with('status', 'Saved.');
    }

    public function disconnect(Request $request, int $account): RedirectResponse
    {
        $this->social->disconnect(SocialAccount::query()->where('agency_id', $this->agency()->id)->whereKey($account)->firstOrFail(), $this->user($request));

        return back()->with('status', 'Disconnected.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
