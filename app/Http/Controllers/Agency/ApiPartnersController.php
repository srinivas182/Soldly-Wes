<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Api\ApiClients;
use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\V2Events;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Partners and API: the agency approves each partner, chooses what it can do, sees its calls and
 * switches it off in one click. The secret is shown once, when it is made.
 */
class ApiPartnersController extends Controller
{
    public function __construct(private readonly ApiClients $clients, private readonly Webhooks $webhooks, private readonly CurrentAgency $current) {}

    public function index(Request $request): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $clients = ApiClient::query()->with('developerApp.developer')->where('agency_id', $agency->id)->orderBy('name')->get();
        $month = DB::table('api_request_logs')->whereIn('api_client_id', $clients->pluck('id'))->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('api_client_id, count(*) as n')->groupBy('api_client_id')->pluck('n', 'api_client_id');
        $endpoints = WebhookEndpoint::query()->whereIn('api_client_id', $clients->pluck('id'))->orderBy('id')->get()->groupBy('api_client_id');
        $deliveries = WebhookDelivery::query()->whereIn('webhook_endpoint_id', $endpoints->flatten()->pluck('id'))->orderByDesc('id')->limit(200)->get()->groupBy('webhook_endpoint_id');
        $logs = DB::table('api_request_logs')->whereIn('api_client_id', $clients->pluck('id'))->orderByDesc('id')->limit(100)->get()->groupBy('api_client_id');

        return Inertia::render('areas/agency/api-partners', [
            'clients' => $clients->map(fn (ApiClient $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'client_id' => $c->client_id,
                'scopes' => $c->scopes,
                'active' => $c->isActive(),
                'last_used_at' => $c->last_used_at?->toIso8601String(),
                'calls_this_month' => (int) ($month[$c->id] ?? 0),
                'api_version' => $c->api_version,
                'events_available' => Webhooks::eventsFor($c),
                // Apps from the developer portal (Sprint 13.1): who made it and where they are.
                'app' => ($app = $c->developerApp) !== null ? [
                    'developer' => $app->developer->business_name ?? '', 'country' => $app->developer->country ?? '', 'overseas' => $app->developer?->isOverseas() ?? false,
                    'website' => $app->website, 'granted_at' => $c->granted_at?->toDateString(), 'scopes' => ApiScopes::describe($c->scopes),
                ] : null,
                'webhooks' => collect($endpoints->get($c->id, []))->map(fn (WebhookEndpoint $e) => [
                    'id' => $e->id,
                    'url' => $e->url,
                    'events' => $e->events,
                    'status' => $e->status,
                    'failing_since' => $e->failing_since?->toIso8601String(),
                    'last_success_at' => $e->last_success_at?->toIso8601String(),
                    'deliveries' => collect($deliveries->get($e->id, []))->take(15)->map(fn (WebhookDelivery $d) => [
                        'id' => $d->id, 'type' => $d->event_type, 'status' => $d->status, 'attempts' => $d->attempts,
                        'response_status' => $d->response_status, 'error' => $d->last_error, 'at' => $d->created_at->toIso8601String(),
                    ])->values(),
                ])->values(),
                'calls' => collect($logs->get($c->id, []))->take(20)->map(fn ($l) => [
                    'method' => $l->method, 'path' => $l->path, 'status' => (int) $l->status, 'duration_ms' => (int) $l->duration_ms, 'at' => now()->parse((string) $l->created_at)->toIso8601String(),
                ])->values(),
            ])->values(),
            'scopes' => ApiScopes::LABELS,
            'events' => array_keys(V2Events::TYPES),
            'newWebhookSecret' => $request->session()->get('webhook_secret'),
            'tokenUrl' => url('/api/v1/oauth/token'),
            'docsUrl' => url('/developers'),
            'newSecret' => $request->session()->get('api_secret'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(array_keys(ApiScopes::LABELS))],
        ]);
        ['client' => $client, 'secret' => $secret] = $this->clients->create($agency, $data['name'], array_values($data['scopes']), $this->authUser($request));

        return back()->with('api_secret', ['client_id' => $client->client_id, 'secret' => $secret, 'name' => $client->name]);
    }

    public function rotate(Request $request, int $client): RedirectResponse
    {
        $model = $this->find($client);
        abort_if($model->developer_app_id !== null, 422, 'Apps you connected manage their own keys. Switch the app off to stop its access.');
        $secret = $this->clients->rotate($model, $this->authUser($request));

        return back()->with('api_secret', ['client_id' => $model->client_id, 'secret' => $secret, 'name' => $model->name]);
    }

    public function toggle(Request $request, int $client): RedirectResponse
    {
        $model = $this->find($client);
        $this->clients->setStatus($model, ! $model->isActive(), $this->authUser($request));

        return back()->with('status', $model->name.($model->isActive() ? ' switched on.' : ' switched off. Its tokens stopped working.'));
    }

    public function destroy(Request $request, int $client): RedirectResponse
    {
        $model = $this->find($client);
        $this->clients->setStatus($model, false, $this->authUser($request));
        $model->delete();

        return back()->with('status', $model->name.' removed.');
    }

    public function storeWebhook(Request $request, int $client): RedirectResponse
    {
        $model = $this->find($client);
        $data = $request->validate([
            'url' => ['required', 'string', 'max:300'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(V2Events::TYPES))],
        ]);
        ['endpoint' => $endpoint, 'secret' => $secret] = $this->webhooks->create($model, $data['url'], array_values($data['events']), $this->authUser($request));

        return back()->with('webhook_secret', ['url' => $endpoint->url, 'secret' => $secret]);
    }

    public function toggleWebhook(Request $request, int $endpoint): RedirectResponse
    {
        $model = $this->endpoint($endpoint);
        $on = $model->status !== 'active';
        $this->webhooks->setActive($model, $on, $this->authUser($request));

        return back()->with('status', $on ? 'Webhook switched on. Anything it missed is on its way.' : 'Webhook switched off.');
    }

    public function pingWebhook(int $endpoint): RedirectResponse
    {
        $delivery = $this->webhooks->ping($this->endpoint($endpoint));

        return back()->with('status', $delivery->status === 'delivered' ? 'Test sent. The partner accepted it.' : 'Test failed: '.$delivery->last_error);
    }

    public function destroyWebhook(Request $request, int $endpoint): RedirectResponse
    {
        $model = $this->endpoint($endpoint);
        $this->webhooks->setActive($model, false, $this->authUser($request));
        $model->delete();

        return back()->with('status', 'Webhook removed.');
    }

    public function replay(int $delivery): RedirectResponse
    {
        $model = WebhookDelivery::query()->findOrFail($delivery);
        $this->endpoint($model->webhook_endpoint_id);
        $this->webhooks->replay($model);

        return back()->with('status', 'Sent again.');
    }

    private function endpoint(int $id): WebhookEndpoint
    {
        $model = WebhookEndpoint::query()->findOrFail($id);
        $this->find($model->api_client_id);

        return $model;
    }

    private function find(int $id): ApiClient
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return ApiClient::query()->where('agency_id', $agency->id)->findOrFail($id);
    }
}
