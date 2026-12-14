<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\SoldlyRoute;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Agencies listing through Soldly's portal accounts: requests, approvals and agent IDs (Sprint 32.2). */
class PortalLinksController extends Controller
{
    public function __construct(private readonly SoldlyRoute $route) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('portal-links', [self::class, 'index'])->name('portal-links');
            Route::post('portal-links/{agency}/{portal}/approve', [self::class, 'approve'])->whereNumber('agency')->name('portal-links.approve');
            Route::post('portal-links/{agency}/{portal}/decline', [self::class, 'decline'])->whereNumber('agency')->name('portal-links.decline');
            Route::post('portal-links/{agency}/{portal}/suspend', [self::class, 'suspend'])->whereNumber('agency')->name('portal-links.suspend');
            Route::put('portal-links/{agency}/{portal}/agents', [self::class, 'agents'])->whereNumber('agency')->name('portal-links.agents');
        });
    }

    public function index(): Response
    {
        $portals = Portal::query()->whereIn('key', SoldlyRoute::PORTALS)->get()->keyBy('id');
        $links = AgencyPortalAccount::query()->withoutGlobalScopes()->whereIn('portal_id', $portals->keys())->get()
            ->filter(fn (AgencyPortalAccount $a) => isset($a->settings['soldly']) || ($a->settings['via'] ?? 'own') === 'soldly')
            ->map(function (AgencyPortalAccount $a) use ($portals): ?array {
                $agency = Agency::query()->find($a->agency_id);
                $portal = $portals->get($a->portal_id);
                if ($agency === null || $portal === null || $agency->id === SoldlyRoute::houseAgencyId()) {
                    return null;
                }
                $settings = (array) ($a->settings ?? []);
                $ids = (array) ($settings['agent_ids'] ?? []);
                $agents = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->with('user')->get()
                    ->filter(fn (AgentProfile $p) => $p->user !== null)
                    ->map(fn (AgentProfile $p) => ['user_id' => $p->user_id, 'name' => (string) $p->user?->name, 'id' => $ids[(string) $p->user_id] ?? null])->values()->all();

                return [
                    'agency_id' => $agency->id,
                    'agency' => $agency->name,
                    'licence' => trim((string) $agency->licence_number.' '.(string) $agency->licence_state),
                    'licence_verified' => $agency->isLicenceVerified(),
                    'portal' => $portal->key,
                    'portal_name' => $portal->name,
                    'state' => (string) ($settings['soldly'] ?? SoldlyRoute::APPROVED),
                    'note' => $settings['soldly_note'] ?? null,
                    'requested_at' => $settings['soldly_requested_at'] ?? null,
                    'in_use' => ($settings['via'] ?? 'own') === 'soldly',
                    'agents' => $agents,
                    'missing_ids' => count(array_filter($agents, fn (array $x) => $x['id'] === null)),
                ];
            })->filter()->sortBy(fn (array $l) => [$l['state'] === SoldlyRoute::REQUESTED ? 0 : 1, $l['agency']])->values()->all();

        return Inertia::render('admin/portal-links', ['links' => $links]);
    }

    public function approve(Request $request, int $agency, string $portal): RedirectResponse
    {
        $data = $request->validate(['agents' => ['nullable', 'array'], 'agents.*' => ['nullable', 'string', 'max:60']]);
        $this->route->approve($this->agency($agency), $this->portal($portal), $this->user($request), (array) ($data['agents'] ?? []));

        return back()->with('status', ('Approved. Their listings are moving to '.Brand::name().'\'s account.'));
    }

    public function decline(Request $request, int $agency, string $portal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->route->decline($this->agency($agency), $this->portal($portal), $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Declined. The agency has been told why.');
    }

    public function suspend(Request $request, int $agency, string $portal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->route->suspend($this->agency($agency), $this->portal($portal), $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Paused. The agency has been told, and its listings are moving back.');
    }

    public function agents(Request $request, int $agency, string $portal): RedirectResponse
    {
        $data = $request->validate(['agents' => ['array'], 'agents.*' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]*$/']]);
        $this->route->setAgentIds($this->agency($agency), $this->portal($portal), (array) ($data['agents'] ?? []), $this->user($request));

        return back()->with('status', 'Agent IDs saved.');
    }

    private function agency(int $id): Agency
    {
        return Agency::query()->findOrFail($id);
    }

    private function portal(string $key): Portal
    {
        abort_unless(in_array($key, SoldlyRoute::PORTALS, true), 404);

        return Portal::query()->where('key', $key)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
