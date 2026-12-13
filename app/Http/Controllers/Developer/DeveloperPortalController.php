<?php

namespace App\Http\Controllers\Developer;

use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Developer\ApiReference;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\AppClient;
use App\Domain\Developer\Models\Developer;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Sandbox;
use App\Domain\Developer\WebhookTester;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The developer portal (Sprint 13.1), on its own host: sign-up, apps and credentials, the
 * sandbox and its event simulator, the webhook tester and inbox, usage, and the docs.
 */
class DeveloperPortalController extends Controller
{
    public function __construct(private readonly DeveloperApps $apps, private readonly Sandbox $sandbox, private readonly WebhookTester $tester) {}

    public function home(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('developer/home', [
            'signedIn' => $user !== null,
            'isDeveloper' => $user !== null && Developer::query()->where('user_id', $user->id)->exists(),
            'scopes' => ApiScopes::describe(array_keys(ApiScopes::LABELS)),
        ]);
    }

    public function signup(Request $request): Response
    {
        return Inertia::render('developer/signup', ['signedIn' => $request->user() !== null, 'termsUrl' => url('/partner-terms'), 'countries' => self::countries()]);
    }

    public function register(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            ...($user === null ? [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
                'password' => ['required', 'confirmed', Password::defaults()],
            ] : []),
            'business_name' => ['required', 'string', 'max:120'],
            'abn' => ['nullable', 'string', 'regex:/^[\d ]{11,14}$/'],
            'country' => ['required', Rule::in(array_keys(self::countries()))],
            'website' => ['nullable', 'url:https', 'max:190'],
            'privacy_email' => ['nullable', 'email', 'max:190'],
            'terms' => ['accepted'],
        ], ['terms.accepted' => 'Please accept the partner terms.', 'abn.regex' => 'An ABN has 11 digits.']);
        if ($user === null) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
            event(new Registered($user));
            Auth::login($user);
        }
        $this->apps->register($user, [
            'business_name' => (string) $data['business_name'], 'abn' => $data['abn'] ?? null, 'country' => (string) $data['country'],
            'website' => $data['website'] ?? null, 'privacy_email' => $data['privacy_email'] ?? null,
        ]);

        return redirect('/apps')->with('status', 'Welcome. Turn on two-factor authentication, then make your first app.');
    }

    public function apps(Request $request): Response
    {
        $developer = $this->developer($request);

        return Inertia::render('developer/apps', [
            'developer' => ['name' => $developer->business_name, 'country' => $developer->country],
            'apps' => $developer->apps()->latest('id')->get()->map(fn (DeveloperApp $a) => [
                'id' => $a->id, 'name' => $a->name, 'review_status' => $a->review_status, 'suspended' => $a->suspended_at !== null,
                'agencies' => $this->apps->grants($a)->where('status', 'active')->count(),
            ])->values(),
            'scopes' => ApiScopes::describe(array_keys(ApiScopes::LABELS)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $result = $this->apps->create($this->developer($request), $this->appData($request), $this->user($request));

        return redirect('/apps/'.$result['app']->id)->with('secrets', $result['secrets']);
    }

    public function show(Request $request, string $app): Response
    {
        $a = $this->app($request, $app);
        $clients = $a->clients()->get()->keyBy('environment');

        return Inertia::render('developer/app', [
            'app' => [
                'id' => $a->id, 'name' => $a->name, 'description' => $a->description, 'website' => $a->website, 'scopes' => $a->scopes, 'redirect_uris' => $a->redirect_uris,
                'review_status' => $a->review_status, 'review_note' => $a->review_note, 'needs_review' => $a->needsReview(),
                'suspended_reason' => $a->suspended_at !== null ? ($a->suspended_reason ?? 'Contact '.Brand::name().'.') : null,
                'webhook_url' => $a->webhook_url, 'webhook_events' => $a->webhook_events ?? [],
            ],
            'clients' => collect(['sandbox', 'live'])->map(fn (string $env) => ($c = $clients->get($env)) instanceof AppClient
                ? ['environment' => $env, 'client_id' => $c->client_id, 'last_used_at' => $c->last_used_at?->toIso8601String(), 'previous_until' => $c->previous_expires_at?->isFuture() ? $c->previous_expires_at->toIso8601String() : null]
                : null)->filter()->values(),
            'secrets' => $request->session()->get('secrets'),
            'webhookSecret' => $request->session()->get('webhook_secret'),
            'testResult' => $request->session()->get('test_result'),
            'urls' => [
                'token' => url('/api/v2/oauth/token'),
                'authorize' => url('/oauth/authorize'),
                'api' => url('/api/v2'),
                'inbox' => WebhookTester::inboxUrl($a),
            ],
            'connectLink' => ($live = $clients->get('live')) instanceof AppClient && $a->redirect_uris !== []
                ? url('/oauth/authorize').'?'.http_build_query(['response_type' => 'code', 'client_id' => $live->client_id, 'redirect_uri' => $a->redirect_uris[0], 'scope' => implode(' ', $a->scopes), 'state' => 'STATE', 'code_challenge' => 'CODE_CHALLENGE', 'code_challenge_method' => 'S256'])
                : null,
            'scopes' => ApiScopes::describe(array_keys(ApiScopes::LABELS)),
            'events' => DeveloperApps::webhookEvents(),
            'simulate' => Sandbox::events(),
            'usage' => $this->apps->usage($a),
            'agencies' => $this->apps->grants($a)->map(fn (ApiClient $c) => ['name' => $c->agency->name ?? '', 'scopes' => $c->scopes, 'active' => $c->isActive(), 'granted_at' => $c->granted_at?->toDateString(), 'last_used_at' => $c->last_used_at?->toIso8601String()])->values(),
            'sandbox' => ($agency = $this->sandbox->agency($a)) !== null ? ['agency' => $agency->name, 'reset_at' => (string) DB::table('sandbox_agencies')->where('developer_app_id', $a->id)->value('reset_at')] : null,
            'inbox' => $this->tester->inbox($a),
        ]);
    }

    public function update(Request $request, string $app): RedirectResponse
    {
        $this->apps->update($this->app($request, $app), $this->appData($request), $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function roll(Request $request, string $app, string $environment): RedirectResponse
    {
        $client = $this->app($request, $app)->clients()->where('environment', $environment)->firstOrFail();
        $secret = $this->apps->rollSecret($client, $this->user($request));

        return back()->with('secrets', [$environment => $secret])->with('status', 'New secret made. The old one keeps working for 24 hours.');
    }

    public function webhook(Request $request, string $app): RedirectResponse
    {
        $data = $request->validate(['webhook_url' => ['nullable', 'string', 'max:300'], 'webhook_events' => ['array'], 'webhook_events.*' => ['string']]);
        $this->apps->setWebhook($this->app($request, $app), $data['webhook_url'] ?? null, array_values($data['webhook_events'] ?? []), $this->user($request));

        return back()->with('status', 'Webhook settings saved for every agency that connected your app.');
    }

    public function rollWebhookSecret(Request $request, string $app): RedirectResponse
    {
        $secret = $this->apps->rollWebhookSecret($this->app($request, $app), $this->user($request));

        return back()->with('webhook_secret', $secret)->with('status', 'New signing secret. Webhooks are signed with it from now on.');
    }

    public function revealWebhookSecret(Request $request, string $app): RedirectResponse
    {
        return back()->with('webhook_secret', $this->app($request, $app)->webhook_secret);
    }

    public function resetSandbox(Request $request, string $app): RedirectResponse
    {
        $this->sandbox->reset($this->app($request, $app));

        return back()->with('status', 'Sandbox reset to the sample data.');
    }

    public function simulate(Request $request, string $app): RedirectResponse
    {
        $data = $request->validate(['event' => ['required', 'string']]);
        $what = $this->sandbox->simulate($this->app($request, $app), $data['event']);

        return back()->with('status', $what.' Your webhooks get the event within seconds.');
    }

    public function test(Request $request, string $app): RedirectResponse
    {
        $a = $this->app($request, $app);
        $data = $request->validate(['url' => ['required', 'string', 'max:300'], 'event' => ['required', Rule::in([...DeveloperApps::webhookEvents(), 'ping'])]]);

        return back()->with('test_result', $this->tester->send($a, $data['url'], $data['event']));
    }

    public function inbox(Request $request, string $app): JsonResponse
    {
        return response()->json(['requests' => $this->tester->inbox($this->app($request, $app))]);
    }

    /** The temporary inbox: anything posted here is shown on the app's tester tab for a day. */
    public function receive(Request $request, string $token): HttpResponse
    {
        $app = DeveloperApp::query()->where('inbox_token', $token)->firstOrFail();
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }
        $this->tester->receive($app, $request->method(), $headers, $request->getContent());

        return response('ok', 200, ['Content-Type' => 'text/plain']);
    }

    /** "Try it" in the reference: calls the API as the app's sandbox, from the server. */
    public function tryIt(Request $request, string $app): JsonResponse
    {
        $a = $this->app($request, $app);
        $data = $request->validate(['path' => ['required', 'string', 'max:300', 'regex:#^/api/v[12]/#']]);
        $grant = $this->sandbox->ensure($a);
        $token = Str::random(64);
        DB::table('api_tokens')->insert(['api_client_id' => $grant->id, 'token_hash' => hash('sha256', $token), 'scopes' => json_encode($grant->scopes), 'expires_at' => now()->addMinute(), 'created_at' => now()]);
        $inner = Request::create($data['path'], 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json', 'HTTP_HOST' => (string) config('soldly.domains.platform')]);
        $response = app()->handle($inner);
        app()->instance('request', $request);
        DB::table('api_tokens')->where('token_hash', hash('sha256', $token))->delete();

        return response()->json(['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)]);
    }

    public function docs(Request $request, ApiReference $reference, ?string $page = null): Response
    {
        $guides = ['start' => 'Getting started', 'authorisation' => 'Connect to '.Brand::name().' (OAuth)', 'sandbox' => 'The sandbox', 'webhooks' => 'Webhooks', 'errors' => 'Errors and limits', 'changelog' => 'Changelog'];
        $page ??= 'start';
        abort_unless(isset($guides[$page]) || str_starts_with($page, 'reference-'), 404);
        $version = str_starts_with($page, 'reference-') ? substr($page, 10) : null;
        $ref = $version !== null ? $reference->load($version) : null;
        abort_if($version !== null && $ref === null, 404);
        $user = $request->user();
        $developer = $user !== null ? Developer::query()->where('user_id', $user->id)->first() : null;

        return Inertia::render('developer/docs', [
            'page' => $page,
            'guides' => $guides,
            'versions' => $reference->versions(),
            'reference' => $ref,
            'apps' => $developer?->apps()->get(['id', 'name'])->map(fn (DeveloperApp $a) => ['id' => $a->id, 'name' => $a->name])->values() ?? [],
            'urls' => ['token' => url('/api/v2/oauth/token'), 'authorize' => url('/oauth/authorize'), 'api' => url('/api')],
            'scopes' => ApiScopes::describe(array_keys(ApiScopes::LABELS)),
            'events' => DeveloperApps::webhookEvents(),
        ]);
    }

    public static function routes(): void
    {
        Route::get('signup', [self::class, 'signup'])->name('developer.signup');
        Route::post('signup', [self::class, 'register'])->middleware('throttle:public-forms')->name('developer.register');
        Route::get('docs/{page?}', [self::class, 'docs'])->where('page', '[a-z0-9-]+')->name('developer.docs');
        Route::post('inbox/{token}', [self::class, 'receive'])->where('token', '[a-z0-9]{32}')->middleware('throttle:120,1')
            ->withoutMiddleware([ValidateCsrfToken::class])->name('developer.inbox.receive');
        Route::middleware(['auth', 'developer'])->group(function (): void {
            Route::get('apps', [self::class, 'apps'])->name('developer.apps');
            Route::post('apps', [self::class, 'store'])->middleware('throttle:20,1')->name('developer.apps.store');
            Route::get('apps/{app}', [self::class, 'show'])->whereNumber('app')->name('developer.apps.show');
            Route::put('apps/{app}', [self::class, 'update'])->whereNumber('app')->name('developer.apps.update');
            Route::post('apps/{app}/clients/{environment}/roll', [self::class, 'roll'])->whereNumber('app')->whereIn('environment', ['sandbox', 'live'])->middleware('throttle:10,1')->name('developer.apps.roll');
            Route::put('apps/{app}/webhook', [self::class, 'webhook'])->whereNumber('app')->name('developer.apps.webhook');
            Route::post('apps/{app}/webhook/roll', [self::class, 'rollWebhookSecret'])->whereNumber('app')->middleware('throttle:10,1')->name('developer.apps.webhook.roll');
            Route::post('apps/{app}/webhook/reveal', [self::class, 'revealWebhookSecret'])->whereNumber('app')->middleware('throttle:10,1')->name('developer.apps.webhook.reveal');
            Route::post('apps/{app}/sandbox/reset', [self::class, 'resetSandbox'])->whereNumber('app')->middleware('throttle:6,1')->name('developer.apps.sandbox.reset');
            Route::post('apps/{app}/sandbox/simulate', [self::class, 'simulate'])->whereNumber('app')->middleware('throttle:30,1')->name('developer.apps.sandbox.simulate');
            Route::post('apps/{app}/tester', [self::class, 'test'])->whereNumber('app')->middleware('throttle:30,1')->name('developer.apps.tester');
            Route::get('apps/{app}/inbox', [self::class, 'inbox'])->whereNumber('app')->name('developer.apps.inbox');
            Route::post('apps/{app}/try', [self::class, 'tryIt'])->whereNumber('app')->middleware('throttle:60,1')->name('developer.apps.try');
        });
    }

    /**
     * @return array<string, string>
     */
    public static function countries(): array
    {
        return ['AU' => 'Australia', 'NZ' => 'New Zealand', 'IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'SG' => 'Singapore', 'PH' => 'Philippines',
            'CN' => 'China', 'HK' => 'Hong Kong', 'CA' => 'Canada', 'ZA' => 'South Africa', 'IE' => 'Ireland', 'MY' => 'Malaysia', 'VN' => 'Vietnam', 'OTHER' => 'Somewhere else'];
    }

    /**
     * @return array{name: string, description: string, website?: string|null, scopes: list<string>, redirect_uris: list<string>}
     */
    private function appData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'description' => ['required', 'string', 'max:500'], 'website' => ['nullable', 'url:https', 'max:190'],
            'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in(array_keys(ApiScopes::LABELS))],
            'redirect_uris' => ['array', 'max:5'], 'redirect_uris.*' => ['nullable', 'string', 'max:300'],
        ]);

        return ['name' => $data['name'], 'description' => $data['description'], 'website' => $data['website'] ?? null, 'scopes' => array_values($data['scopes']), 'redirect_uris' => array_values(array_map('strval', array_filter($data['redirect_uris'] ?? [])))];
    }

    private function developer(Request $request): Developer
    {
        /** @var Developer $developer */
        $developer = $request->attributes->get('developer');

        return $developer;
    }

    private function app(Request $request, string $id): DeveloperApp
    {
        return DeveloperApp::query()->where('developer_id', $this->developer($request)->id)->whereKey((int) $id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
