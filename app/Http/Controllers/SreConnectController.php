<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Partners;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Sre\SreClient;
use App\Domain\Sre\SreMemberships;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Connect socialrealestate.ai": sign in on SRE (OAuth 2.0 with PKCE), then SoldSolo reads the
 * account's plan. Agencies connect from the Portals page; private sellers from their home page.
 */
class SreConnectController extends Controller
{
    public function __construct(
        private readonly SreClient $client,
        private readonly SreMemberships $memberships,
        private readonly CurrentAgency $current,
    ) {}

    public function start(Request $request, string $area): RedirectResponse
    {
        $this->owner($request, $area);
        abort_unless($this->client->configured(), 503, 'socialrealestate.ai is not set up yet.');
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('sre_link', ['state' => $state, 'verifier' => $verifier, 'area' => $area]);

        return redirect()->away($this->client->authorizeUrl($this->callbackUrl($area), $state, $verifier));
    }

    public function callback(Request $request, string $area): RedirectResponse
    {
        $owner = $this->owner($request, $area);
        $saved = (array) $request->session()->pull('sre_link', []);
        $back = $this->back($area);
        if (! is_string($request->query('state')) || ($saved['state'] ?? null) === null || ! hash_equals((string) $saved['state'], (string) $request->query('state')) || ($saved['area'] ?? null) !== $area) {
            return redirect($back)->with('status', 'That sign-in link has expired. Please connect socialrealestate.ai again.');
        }
        if (! is_string($request->query('code'))) {
            return redirect($back)->with('status', 'socialrealestate.ai was not connected.');
        }

        try {
            $account = $this->client->linkedAccount((string) $request->query('code'), (string) $saved['verifier'], $this->callbackUrl($area));
            $membership = $this->memberships->link($owner, $account, $this->authUser($request));
        } catch (PortalUnavailable $e) {
            return redirect($back)->with('status', $e->getMessage());
        } catch (ValidationException $e) {
            return redirect($back)->with('status', (string) collect($e->errors())->flatten()->first());
        }

        return redirect($back)->with('status', $membership->isMember()
            ? 'socialrealestate.ai connected. Your listings go there and the member price applies.'
            : 'socialrealestate.ai connected. Choose a paid plan there to list on it and get the member price.');
    }

    public function disconnect(Request $request, string $area): RedirectResponse
    {
        $owner = $this->owner($request, $area);
        $membership = $owner instanceof Agency ? $this->memberships->forAgency($owner->id) : $this->memberships->forUser($owner->id);
        if ($membership !== null) {
            $this->memberships->unlink($membership, $this->authUser($request));
        }

        return redirect($this->back($area))->with('status', 'socialrealestate.ai disconnected. The member price ends at your next renewal.');
    }

    /** The plan sign-up on SRE, pre-filled, coming back here afterwards. */
    public function join(Request $request, string $area): RedirectResponse
    {
        $owner = $this->owner($request, $area);
        $user = $this->authUser($request);
        $name = $owner instanceof Agency ? $owner->name : $user->name;

        $referrer = $owner instanceof Agency ? app(Partners::class)->forAgency($owner)->code : null;

        return redirect()->away($this->client->joinUrl($user->email, $name, url($this->back($area)), null, $referrer));
    }

    private function owner(Request $request, string $area): Agency|User
    {
        if ($area === 'agency') {
            $agency = $this->current->get();
            abort_if($agency === null, 404);

            return $agency;
        }

        return $this->authUser($request);
    }

    private function callbackUrl(string $area): string
    {
        return url("/{$area}/socialrealestate/callback");
    }

    private function back(string $area): string
    {
        return $area === 'agency' ? '/agency/portals' : '/seller';
    }
}
