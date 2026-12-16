<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Sre\SreAgentAccounts;
use App\Domain\Sre\SreMemberships;
use App\Domain\Sre\SrePackages;
use App\Domain\Sre\SreStripe;
use App\Domain\Syndication\Launches\PortalLaunches;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\PortalRequested;
use App\Domain\Syndication\PortalConnections;
use App\Domain\Syndication\SoldlyRoute;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Portals page: agencies on their own account, the SoldSolo team for the licensed partner
 * agency that carries private sales on SoldSolo's storefront.
 */
class PortalsController extends Controller
{
    public function __construct(private readonly PortalConnections $connections, private readonly CurrentAgency $current) {}

    public function agencyIndex(): Response
    {
        return $this->index($this->agency(), 'agency');
    }

    public function adminIndex(): Response
    {
        // Sprint 20.3: explain the set-up instead of a blank 404 when no partner agency is set.
        $id = config('syndication.house_agency_id');
        if ($id === null || $id === '' || Agency::query()->find((int) $id) === null) {
            return Inertia::render('admin/house-portals-setup', [
                'configured' => $id !== null && $id !== '' ? (string) $id : null,
                'agencies' => Agency::query()->orderBy('name')->get(['id', 'name', 'licence_number', 'licence_state', 'licence_verified_at'])
                    ->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name, 'licence' => trim($a->licence_number.' '.$a->licence_state), 'verified' => $a->licence_verified_at !== null])->all(),
            ]);
        }

        return $this->index($this->houseAgency(), 'admin');
    }

    public function agencyUpdate(Request $request, string $portal): RedirectResponse
    {
        return $this->update($request, $this->agency(), $portal);
    }

    public function adminUpdate(Request $request, string $portal): RedirectResponse
    {
        return $this->update($request, $this->houseAgency(), $portal);
    }

    /** Own account or through Soldly's (Sprint 31.1). */
    public function agencyRoute(Request $request, SoldlyRoute $route, string $portal): RedirectResponse
    {
        $data = $request->validate(['via' => ['required', 'in:own,soldly']]);
        $model = $this->portal($portal);
        $account = $route->set($this->agency(), $model, $data['via'] === 'soldly', $this->authUser($request));
        $waiting = $data['via'] === 'soldly' && ($account->settings['soldly'] ?? null) === SoldlyRoute::REQUESTED;

        return back()->with('status', match (true) {
            $waiting => "Thanks. We'll check your agency and let you know by email. Until then your listings keep going to {$model->name} through your own account.",
            $data['via'] === 'soldly' => "Your listings now go to {$model->name} through ".Brand::name()."'s account.",
            default => "Your listings now go to {$model->name} through your own account.",
        });
    }

    /** The agency's default SRE package for new listings (Sprint 31.2). */
    public function agencySreDefault(Request $request, SrePackages $packages): RedirectResponse
    {
        $data = $request->validate(['package' => ['nullable', 'string', 'max:64']]);
        $packages->setDefault($this->agency(), $data['package'] ?? null, $this->authUser($request));

        return back()->with('status', ($data['package'] ?? null) === null ? 'No default SRE package.' : 'Default SRE package saved.');
    }

    /** Whose card pays for SRE packages: the agency's, or the agent's own (Sprint 48.2). */
    public function agencySreBilling(Request $request): RedirectResponse
    {
        $data = $request->validate(['payer' => ['required', 'in:agency,agent']]);
        $agency = $this->agency();
        $agency->forceFill(['sre_billing' => $data['payer']])->save();
        app(AuditLogger::class)->log('agency.sre_billing', $agency, [], ['payer' => $data['payer']], $this->authUser($request));

        return back()->with('status', $data['payer'] === 'agency' ? 'SRE packages are charged to the agency\'s card.' : 'SRE packages are charged to the agent\'s own card.');
    }

    public function agencyFeed(string $portal): RedirectResponse
    {
        return $this->rotate($this->agency(), $portal);
    }

    public function adminFeed(string $portal): RedirectResponse
    {
        return $this->rotate($this->houseAgency(), $portal);
    }

    public function agencyResend(string $portal): RedirectResponse
    {
        $count = $this->connections->resend($this->agency(), $this->portal($portal));

        return back()->with('status', "{$count} listing".($count === 1 ? '' : 's').' queued again.');
    }

    public function agencyRequest(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'website' => ['nullable', 'url', 'max:200']]);
        $agency = $this->agency();
        Notification::route('mail', (string) config('soldly.support_email'))->notify(new PortalRequested($agency->name, $data['name'], $data['website'] ?? null));

        return back()->with('status', 'Thanks. We will contact '.$data['name'].' and let you know when it is ready.');
    }

    private function index(Agency $agency, string $area): Response
    {
        return Inertia::render('portals', [
            'area' => $area,
            'agency' => $agency->name,
            'portals' => $this->connections->overview($agency),
            'groups' => Portal::GROUPS,
            'sre' => $area === 'agency' ? app(SreMemberships::class)->panel(app(SreMemberships::class)->forAgency($agency->id)) : null,
            'launches' => $area === 'agency' ? app(PortalLaunches::class)->summary($agency) : null, // Sprint 31.1
            'sreInvite' => $area === 'agency' && app(SreAgentAccounts::class)->available(), // Sprint 31.3
            'srePackages' => $area === 'agency' && app(SrePackages::class)->enabled() ? ['packages' => app(SrePackages::class)->catalog(), 'default' => $agency->sre_default_package,
                // Sprint 48.2: charged automatically when SRE is paid through Stripe.
                'auto' => app(SreStripe::class)->enabled(), 'payer' => $agency->sre_billing ?? 'agency'] : null, // Sprint 31.2
        ]);
    }

    private function update(Request $request, Agency $agency, string $portal): RedirectResponse
    {
        $model = $this->portal($portal);
        $data = $request->validate([
            'portal_agency_id' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]*$/'],
            'default' => ['boolean'],
            'delivery' => ['nullable', 'in:feed,ftp'],
            'ftp.host' => ['nullable', 'required_if:delivery,ftp', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'ftp.username' => ['nullable', 'string', 'max:120'],
            'ftp.password' => ['nullable', 'string', 'max:190'],
            'ftp.directory' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9_\/.-]*$/'],
        ], ['portal_agency_id.regex' => 'Use the ID exactly as the portal gives it (letters, numbers, dots, dashes).']);
        /** @var array{portal_agency_id?: string|null, default?: bool, delivery?: string|null, ftp?: array<string, mixed>} $data */
        $this->connections->save($agency, $model, $data, $this->authUser($request));

        return back()->with('status', $model->name.' saved.');
    }

    private function rotate(Agency $agency, string $portal): RedirectResponse
    {
        $model = $this->portal($portal);
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('portal_id', $model->id)->first();
        abort_if($account === null, 404);
        $account->rotateFeedToken();

        return back()->with('status', 'New feed address made. Give it to '.$model->name.'; the old one has stopped working.');
    }

    private function portal(string $key): Portal
    {
        return Portal::query()->where('key', $key)->where('is_active', true)->firstOrFail();
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return $agency;
    }

    private function houseAgency(): Agency
    {
        $id = config('syndication.house_agency_id');
        $agency = $id !== null && $id !== '' ? Agency::query()->find((int) $id) : null;
        abort_if($agency === null, 404, 'Set SOLDLY_HOUSE_AGENCY_ID to the licensed partner agency first.');

        return $agency;
    }
}
