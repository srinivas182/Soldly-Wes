<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Security\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness check for load balancers and uptime monitors.
 * Returns 200 when every dependency answers, 503 otherwise. No secrets or error details.
 * Launch warnings (bot protection, legal review) are listed but do not change the status.
 */
class HealthController extends Controller
{
    public function __invoke(Turnstile $turnstile): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function (): void {
                $key = 'health:'.Str::random(8);
                Cache::put($key, 'ok', 10);
                throw_unless(Cache::pull($key) === 'ok', \RuntimeException::class);
            }),
            'storage' => $this->check(function (): void {
                $path = 'health/'.Str::random(8).'.txt';
                Storage::disk('local')->put($path, 'ok');
                Storage::disk('local')->delete($path);
            }),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
            // Settings that must be in place before launch. They do not fail the health check.
            'warnings' => array_values(array_filter([
                $turnstile->enabled() ? null : 'bot_protection_not_configured',
                config('soldly.legal.reviewed') ? null : 'legal_pages_not_reviewed',
            ])),
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable) {
            return 'fail';
        }
    }
}
