<?php

namespace App\Http\Controllers\Developer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiScopes;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\Developer;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\OAuthServer;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * "Connect to SoldSolo" (Sprint 13.1): a principal sees who the partner is, where it is based and
 * what it wants, in plain words, and approves for their agency. The partner is then sent back
 * with a one-time code. In the sandbox, the developer approves for their own sandbox agency.
 */
class AuthorizeController extends Controller
{
    public function __construct(private readonly OAuthServer $oauth) {}

    public function show(Request $request): Response
    {
        $check = $this->oauth->check($request->query());
        if (is_string($check)) {
            return Inertia::render('developer/authorize', ['problem' => $check]);
        }
        $user = $this->user($request);
        $app = $check['app'];
        $developer = $app->developer;
        $sandbox = $check['client']->isSandbox();
        if ($sandbox && $developer?->user_id !== $user->id) {
            return Inertia::render('developer/authorize', ['problem' => 'This is a sandbox app. Only its developer can approve it, for their sandbox agency.']);
        }
        // Sprint 63.1: socialrealestate.ai can ask an agent to connect just the listings they lead.
        $forAgent = ! $sandbox && self::wantsAgent($request->query(), $app);
        $agencies = $sandbox ? collect() : ($forAgent ? $this->memberships($user) : $this->agencies($user));
        if (! $sandbox && $agencies->isEmpty()) {
            return Inertia::render('developer/authorize', ['problem' => $forAgent
                ? 'You need to be an agent at an agency on '.Brand::name().' to connect your listings.'
                : 'Only an agency’s principal or admin can connect apps. Ask your principal to open this link.']);
        }

        return Inertia::render('developer/authorize', [
            'problem' => null,
            'sandbox' => $sandbox,
            'app' => ['name' => $app->name, 'description' => $app->description, 'website' => $app->website],
            'developer' => $developer !== null ? ['name' => $developer->business_name, 'country' => $developer->country, 'overseas' => $developer->isOverseas(), 'abn' => $developer->abn, 'privacy_email' => $developer->privacy_email] : null,
            'scopes' => ApiScopes::describe($check['scopes']),
            'agencies' => $agencies->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name])->values(),
            'forAgent' => $forAgent,
            'query' => $request->query(),
            'termsUrl' => url('/partner-terms'),
        ]);
    }

    public function decide(Request $request): SymfonyResponse
    {
        $check = $this->oauth->check((array) $request->input('query', []));
        abort_if(is_string($check), 400, is_string($check) ? $check : '');
        $user = $this->user($request);
        $redirect = $check['redirect_uri'];
        $state = $check['state'] !== null ? ['state' => $check['state']] : [];
        if (! $request->boolean('approve')) {
            return Inertia::location($redirect.(str_contains($redirect, '?') ? '&' : '?').http_build_query(['error' => 'access_denied', ...$state]));
        }
        $data = $request->validate(['scopes' => ['required', 'array', 'min:1'], 'scopes.*' => ['string'], 'agency_id' => ['nullable', 'integer']]);
        $agency = null;
        if ($check['client']->isSandbox()) {
            abort_unless($check['app']->developer?->user_id === $user->id, 403);
        } else {
            $forAgent = self::wantsAgent((array) $request->input('query', []), $check['app']);
            $agency = ($forAgent ? $this->memberships($user) : $this->agencies($user))->firstWhere('id', (int) ($data['agency_id'] ?? 0));
            abort_if($agency === null, 403);
        }
        $code = $this->oauth->approve($check, $agency, array_values($data['scopes']), $user, isset($forAgent) && $forAgent ? $user : null);

        return Inertia::location($redirect.(str_contains($redirect, '?') ? '&' : '?').http_build_query(['code' => $code, ...$state]));
    }

    /**
     * Whether the partner asked for an agent's own connection (who=agent). Only apps that allow it.
     *
     * @param  array<array-key, mixed>  $query
     */
    private static function wantsAgent(array $query, DeveloperApp $app): bool
    {
        return ($query['who'] ?? null) === 'agent' && DeveloperApps::isSre($app);
    }

    /**
     * Agencies this person is an active member of, any role (for an agent's own connection).
     *
     * @return Collection<int, Agency>
     */
    private function memberships(User $user): Collection
    {
        return $user->agencies()->where('is_sandbox', false)->get()->values();
    }

    /**
     * Agencies this person can connect apps for.
     *
     * @return Collection<int, Agency>
     */
    private function agencies(User $user): Collection
    {
        return $user->agencies()->where('is_sandbox', false)->get()->filter(fn (Agency $a) => in_array($user->roleIn($a), [AgencyRole::Principal, AgencyRole::Admin], true))->values();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
