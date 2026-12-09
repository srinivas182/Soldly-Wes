<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Api\ApiClients;
use App\Domain\Api\Models\ApiClient;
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
    public function __construct(private readonly ApiClients $clients, private readonly CurrentAgency $current) {}

    public function index(Request $request): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $clients = ApiClient::query()->where('agency_id', $agency->id)->orderBy('name')->get();
        $logs = DB::table('api_request_logs')->whereIn('api_client_id', $clients->pluck('id'))->orderByDesc('id')->limit(100)->get()->groupBy('api_client_id');

        return Inertia::render('areas/agency/api-partners', [
            'clients' => $clients->map(fn (ApiClient $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'client_id' => $c->client_id,
                'scopes' => $c->scopes,
                'active' => $c->isActive(),
                'last_used_at' => $c->last_used_at?->toIso8601String(),
                'calls' => collect($logs->get($c->id, []))->take(20)->map(fn ($l) => [
                    'method' => $l->method, 'path' => $l->path, 'status' => (int) $l->status, 'duration_ms' => (int) $l->duration_ms, 'at' => now()->parse((string) $l->created_at)->toIso8601String(),
                ])->values(),
            ])->values(),
            'scopes' => ApiClients::SCOPES,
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
            'scopes.*' => [Rule::in(array_keys(ApiClients::SCOPES))],
        ]);
        ['client' => $client, 'secret' => $secret] = $this->clients->create($agency, $data['name'], array_values($data['scopes']), $this->authUser($request));

        return back()->with('api_secret', ['client_id' => $client->client_id, 'secret' => $secret, 'name' => $client->name]);
    }

    public function rotate(Request $request, int $client): RedirectResponse
    {
        $model = $this->find($client);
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

    private function find(int $id): ApiClient
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return ApiClient::query()->where('agency_id', $agency->id)->findOrFail($id);
    }
}
