<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Sre\SreConnect;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * socialrealestate.ai in the agency and agent back offices (Sprint 63.2): the steps to connect, and once
 * connected, who connected, when SRE last read the listings, how many were shared and SRE's own status for
 * them, with Send everything again and Disconnect. Connecting from here or from SRE ends in the same place.
 */
class SreConnectionController extends Controller
{
    public function __construct(private readonly SreConnect $sre, private readonly CurrentAgency $current) {}

    public static function agencyRoutes(): void
    {
        Route::get('connect-socialrealestate', [self::class, 'agency'])->name('sre.connection');
        Route::post('connect-socialrealestate/{client}/resync', [self::class, 'resync'])->whereNumber('client')->middleware('throttle:6,1')->name('sre.connection.resync');
        Route::delete('connect-socialrealestate/{client}', [self::class, 'disconnect'])->whereNumber('client')->name('sre.connection.disconnect');
    }

    public static function agentRoutes(): void
    {
        Route::get('connect-socialrealestate', [self::class, 'agent'])->name('sre.connection');
        Route::post('connect-socialrealestate/{client}/resync', [self::class, 'resync'])->whereNumber('client')->middleware('throttle:6,1')->name('sre.connection.resync');
        Route::delete('connect-socialrealestate/{client}', [self::class, 'disconnect'])->whereNumber('client')->name('sre.connection.disconnect');
    }

    public function agency(Request $request): Response
    {
        $agency = $this->agencyOrFail();
        $user = $this->user($request);

        return Inertia::render('sre-connection', [
            'area' => 'agency',
            'configured' => $this->sre->app() !== null,
            'connectUrl' => self::connectUrl('agency'),
            'connections' => $this->sre->connections($agency->id)->map(fn (ApiClient $c) => $this->row($c, $user, $agency))->values(),
            'canManage' => $this->manages($user, $agency),
            'feedsUrl' => '/agency/feeds',
            'status' => $request->session()->get('status'),
        ]);
    }

    public function agent(Request $request): Response
    {
        $agency = $this->agencyOrFail();
        $user = $this->user($request);
        $mine = $this->sre->connection($agency->id, $user->id);
        $agencyWide = $this->sre->connection($agency->id);

        return Inertia::render('sre-connection', [
            'area' => 'agent',
            'configured' => $this->sre->app() !== null,
            'connectUrl' => self::connectUrl('agent'),
            'connections' => $mine !== null ? [$this->row($mine, $user, $agency)] : [],
            'agencyConnected' => $agencyWide !== null, // the agency already shares every listing, the agent's included
            'canManage' => true,
            'feedsUrl' => null,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function resync(Request $request, int $client): RedirectResponse
    {
        $connection = $this->mayChange($request, $client);
        $this->sre->requestResync($connection, $this->user($request));

        return back()->with('status', 'socialrealestate.ai has been asked to read every listing again. It usually takes a minute or two.');
    }

    public function disconnect(Request $request, int $client): RedirectResponse
    {
        $connection = $this->mayChange($request, $client);
        $this->sre->disconnect($connection, $this->user($request));

        return back()->with('status', 'Disconnected. socialrealestate.ai has been told and no longer gets your listings.');
    }

    /**
     * One connection, as the page shows it.
     *
     * @return array<string, mixed>
     */
    private function row(ApiClient $c, User $viewer, Agency $agency): array
    {
        $endpoint = WebhookEndpoint::query()->where('api_client_id', $c->id)->first();
        $problem = $endpoint === null ? null : WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)
            ->whereIn('status', ['failed', 'gave_up'])->where('updated_at', '>=', now()->subDay())->latest('id')->first();
        $grantedBy = $c->granted_by !== null ? User::query()->whereKey($c->granted_by)->value('name') : null;

        return [
            'id' => $c->id,
            'type' => $c->user_id === null ? 'agency' : 'agent',
            'connection_id' => $c->client_id, // Sprint 63.3: the same ID socialrealestate.ai shows, for support
            'name' => $c->user_id === null ? $agency->name : ($c->user->name ?? 'An agent'),
            'connected_by' => is_string($grantedBy) ? $grantedBy : null,
            'connected_at' => $c->granted_at?->toIso8601String(),
            'last_read_at' => $c->last_used_at?->toIso8601String(),
            'full_sync_at' => $c->full_sync_at?->toIso8601String(),
            'resync_requested_at' => $c->resync_requested_at?->toIso8601String(),
            'shared' => $this->sre->sharedCount($c),
            'counts' => $this->sre->statusCounts($c),
            'problem' => $problem === null ? null : ['at' => $problem->updated_at?->toIso8601String(), 'message' => 'socialrealestate.ai didn’t accept our last update ('.($problem->last_error ?? 'no answer').'). It will be sent again; nothing is lost.'],
            'can_change' => $this->manages($viewer, $agency) || $c->user_id === $viewer->id,
        ];
    }

    /** The connection, if this person may resync or disconnect it: principals and admins, or the agent it belongs to. */
    private function mayChange(Request $request, int $client): ApiClient
    {
        $agency = $this->agencyOrFail();
        $user = $this->user($request);
        $connection = $this->sre->ownedBy($agency, $client);
        abort_if($connection === null, 404);
        abort_unless($this->manages($user, $agency) || $connection->user_id === $user->id, 403);

        return $connection;
    }

    private function manages(User $user, Agency $agency): bool
    {
        return in_array($user->roleIn($agency), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /** SRE's page that starts "Connect Soldly"; it brings the person back to Soldly's approval screen. */
    public static function connectUrl(string $who): string
    {
        $base = (string) config('sre.connect_url');

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query(['who' => $who, 'from' => 'soldly']);
    }

    private function agencyOrFail(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return $agency;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
