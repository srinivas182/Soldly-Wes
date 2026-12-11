<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;
use Throwable;

/**
 * Server-side rendering that can never break a page (Sprint 18.12). If the SSR server is down,
 * restarting or answers with something other than {head, body}, the page is rendered in the
 * browser instead of returning a 500.
 */
class SafeSsrGateway extends HttpGateway
{
    /**
     * @param  array<string, mixed>  $page
     */
    public function dispatch(array $page): ?Response
    {
        try {
            $response = parent::dispatch($page);
        } catch (Throwable $e) {
            Log::warning('SSR failed; rendering in the browser instead.', ['error' => $e->getMessage()]);

            return null;
        }

        return $response;
    }
}
