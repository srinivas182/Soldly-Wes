<?php

use App\Domain\Api\V2\Problem;
use App\Http\Middleware\ApiEtag;
use App\Http\Middleware\ApiIdempotency;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\DemoHeaders;
use App\Http\Middleware\EndSignedOutSessions;
use App\Http\Middleware\EnsureAgencyRole;
use App\Http\Middleware\EnsureArea;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\EnsureToolEnabled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyStorefront;
use App\Http\Middleware\LimitSupportSession;
use App\Http\Middleware\PauseMovingAgency;
use App\Http\Middleware\PurchasesOnTheWebsite;
use App\Http\Middleware\RecordRequestHealth;
use App\Http\Middleware\RedirectLegacyHosts;
use App\Http\Middleware\RequireSite;
use App\Http\Middleware\RouteToCell;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ServerTiming;
use App\Http\Middleware\SetCurrentAgency;
use App\Http\Middleware\ShareSignInAcrossSubdomains;
use App\Http\Middleware\ThrottlePerRoute;
use App\Http\Middleware\VoiceDialect;
use App\Http\Middleware\WidgetAccess;
use App\Support\ErrorAlerts;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The move to soldly.com.au (Sprint 32.3): old addresses redirect before anything else runs.
        // Sprint 49.3: requests that belong to another cell go there first (off until CELL_ROUTER=true).
        $middleware->prepend(RouteToCell::class);
        $middleware->append(RecordRequestHealth::class); // Sprint 49.6: the release health gate
        $middleware->encryptCookies(except: ['soldly_cell', ShareSignInAcrossSubdomains::CLEANED]); // read by the edge, and before decryption (Sprint 71.8), as plain text
        $middleware->prepend(RedirectLegacyHosts::class);
        $middleware->prepend(ShareSignInAcrossSubdomains::class); // Sprint 70.13: one sign-in across the platform's subdomains
        $middleware->web(append: [
            ScanUploads::class, // Sprint 62.1: every uploaded file is checked before a controller sees it
            EndSignedOutSessions::class, // Sprint 62.2: devices signed out from elsewhere
            IdentifyStorefront::class,
            SetCurrentAgency::class,
            PauseMovingAgency::class, // Sprint 49.4
            LimitSupportSession::class, // Sprint 34.5
            PurchasesOnTheWebsite::class, // Sprint 15B.3: nothing is bought inside the phone app
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            DemoHeaders::class,
            SecurityHeaders::class, // Sprint 22.1
            ServerTiming::class, // Sprint 22.5
        ]);
        $middleware->api(append: [ScanUploads::class]); // Sprint 62.1: API uploads too

        // Stripe signs its webhooks; they carry no CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/stripe', 'webhooks/portals/*', 'webhooks/inbound/*', 'webhooks/twilio/*', 'webhooks/twilio/voice/*', 'webhooks/plivo/*', 'webhooks/plivo/voice/*', 'webhooks/verification/*', 'webhooks/mcs/*', 'crm/webhooks/*', 'internal/cells/*', 'buyer-alerts/*/unsubscribe', 'proposals/*/views', 'mcp']);

        $middleware->alias([
            'throttle' => ThrottlePerRoute::class, // each action has its own limit (Wes demo guide, 20 Dec 2026)
            'agency.role' => EnsureAgencyRole::class,
            'api.client' => AuthenticateApiClient::class,
            'area' => EnsureArea::class,
            'platform' => EnsurePlatformStaff::class,
            'site' => RequireSite::class,
            'tool' => EnsureToolEnabled::class, // Sprint 33.9
            'plan.feature' => EnsurePlanFeature::class, // Sprint 38.2
            'developer' => EnsureDeveloper::class,
            'widget' => WidgetAccess::class,
            'api.etag' => ApiEtag::class,
            'api.idempotent' => ApiIdempotency::class,
            'voice.dialect' => VoiceDialect::class, // Sprint 73.1: Twilio or Plivo call instructions
        ]);

        // Pages of the other site answer 404 before any sign-in redirect.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: IdentifyStorefront::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RequireSite::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Email the team about errors on the live site, at most once an hour each (Sprint 22.3).
        $exceptions->report(fn (Throwable $e) => ErrorAlerts::report($e));
        // An old or already-used confirm-email link: say so and offer a new one, not a bare 403 (Sprint 48.28).
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if (! $request->routeIs('verification.verify')) {
                return null;
            }
            $user = $request->user();
            if ($user === null) {
                return redirect()->guest(route('login'))->with('status', 'Please sign in to confirm your email. If the link has expired, we can send a new one.');
            }

            return $user->hasVerifiedEmail()
                ? redirect(route('dashboard', absolute: false).'?verified=1')->with('status', 'Your email was already confirmed.')
                : redirect()->route('verification.notice')->with('status', 'verification-link-expired');
        });
        // A confirmation link opened while signed in as someone else (QA round 4): say so instead of a bare 403.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 403 || ! $request->routeIs('verification.verify') || $request->user() === null) {
                return null;
            }

            return redirect(route('dashboard', absolute: false))
                ->with('error', 'That confirmation link is for a different account. Sign out, then open the link again.');
        });
        // API v2 answers every error as problem details (Sprint 13.2).
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/v2/*')) {
                return Problem::response(422, 'invalid', collect($e->errors())->flatten()->first() ?? 'Check the details.', ['errors' => $e->errors()]);
            }

            return null;
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            return $request->is('api/v2/*') ? Problem::response(404, 'not_found', 'Nothing with that id for this partner.') : null;
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/v2/*')) {
                $status = $e->getStatusCode();

                return Problem::response($status, $status === 404 ? 'not_found' : 'error', $status === 404 ? 'Nothing with that id for this partner.' : ($e->getMessage() !== '' ? $e->getMessage() : 'That didn’t work.'));
            }

            return null;
        });
    })->create();
