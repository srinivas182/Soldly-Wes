<?php

namespace Tests\Feature\Security;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Sprint 22.1: every route in the admin, agency, agent and designer areas refuses a signed-in
 * person who does not have that role, and refuses visitors who are not signed in. A route added
 * later without its middleware fails here.
 */
class RouteAccessSweepTest extends TestCase
{
    use RefreshDatabase;

    private const AREAS = ['admin', 'agency', 'agent', 'designer'];

    /** Routes in these areas that are public by design (sign-up, invitations, public directory). */
    private const PUBLIC = [
        'agency/join', 'agency/invitations/{token}', 'agencies/join',
        // Any signed-in person may apply to sell templates as a designer.
        'designer/apply',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        // Hundreds of requests in a row would hit the rate limits and hide the real answer.
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
    }

    /** @return list<array{0: string, 1: string}> */
    private function routes(): array
    {
        $out = [];
        /** @var Route $route */
        foreach (Router::getRoutes() as $route) {
            $uri = $route->uri();
            $first = explode('/', $uri)[0];
            if (! in_array($first, self::AREAS, true) || in_array($uri, self::PUBLIC, true)) {
                continue;
            }
            $method = collect($route->methods())->first(fn (string $m) => $m !== 'HEAD') ?? 'GET';
            $out[] = [$method, '/'.preg_replace('/\{[^}]+\}/', '1', $uri)];
        }

        return $out;
    }

    public function test_area_routes_refuse_people_without_the_role(): void
    {
        $buyer = User::factory()->create();
        $routes = $this->routes();
        $this->assertGreaterThan(150, count($routes), 'The sweep should cover the back-office routes.');

        $leaks = [];
        foreach ($routes as [$method, $path]) {
            $status = $this->actingAs($buyer)->call($method, $path)->getStatusCode();
            // 403 refused, 404 not found, 302 sent elsewhere (for example to set up two-step login),
            // 405 or 422 refused before any data is read.
            if (! in_array($status, [302, 403, 404, 405, 409, 422], true)) {
                $leaks[] = "{$method} {$path} gave {$status}";
            }
        }

        $this->assertSame([], $leaks);
    }

    public function test_area_routes_refuse_visitors_who_are_not_signed_in(): void
    {
        $leaks = [];
        foreach ($this->routes() as [$method, $path]) {
            $response = $this->call($method, $path);
            $status = $response->getStatusCode();
            if (! in_array($status, [302, 401, 403, 404, 405, 419], true)) {
                $leaks[] = "{$method} {$path} gave {$status}";
            }
        }

        $this->assertSame([], $leaks);
    }

    public function test_agency_principals_cannot_reach_any_admin_route(): void
    {
        $principal = User::factory()->withTwoFactor()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();

        $leaks = [];
        foreach ($this->routes() as [$method, $path]) {
            if (! str_starts_with($path, '/admin')) {
                continue;
            }
            $status = $this->actingAs($principal)->call($method, $path)->getStatusCode();
            if (! in_array($status, [302, 403, 404, 405], true)) {
                $leaks[] = "{$method} {$path} gave {$status}";
            }
        }

        $this->assertSame([], $leaks);
    }
}
