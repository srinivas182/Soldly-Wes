<?php

namespace App\Http\Middleware;

use App\Domain\Cells\Cell;
use App\Domain\Cells\Directory;
use App\Domain\Cells\Router;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends requests that belong to another cell to that cell (Sprint 49.3). Off until CELL_ROUTER=true.
 *
 * - Browsers get the cell cookie and are sent back to the same address; the edge then routes them by
 *   cookie. A sign-in is sent back to the sign-in page of their cell with the email filled in.
 * - Calls from other systems (webhooks, API) are passed on as they are, signatures intact, and the
 *   cell's answer is returned.
 */
class RouteToCell
{
    public const ROUTED_HEADER = 'X-Soldly-Routed-From';

    public function __construct(private readonly Router $router, private readonly Directory $directory) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('cell.router') || $request->headers->has(self::ROUTED_HEADER)) {
            return $next($request);
        }
        $target = $this->router->cellFor($request);
        if ($target === Cell::id() || ($url = $this->directory->internalUrl($target)) === null) {
            return $next($request);
        }

        if (! $this->router->isMachine($request) && $this->router->cookieCell($request) !== $target) {
            $cookie = Cookie::create((string) config('cell.cookie'), $target, now()->addYear(), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
            if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
                return redirect()->to($request->fullUrl())->withCookie($cookie);
            }
            if ($request->is('login', 'login/link', 'login/code', 'forgot-password')) {
                return redirect()->to(url('/login').'?'.http_build_query(['email' => (string) $request->input('email')]), 303)->withCookie($cookie);
            }
        }

        return $this->forward($request, $url, $target);
    }

    private function forward(Request $request, string $base, string $target): Response
    {
        $headers = collect($request->headers->all())
            ->except(['host', 'content-length', 'connection', 'transfer-encoding'])
            ->map(fn ($values) => is_array($values) ? implode(', ', $values) : (string) $values)
            ->all();
        $headers['Host'] = $request->getHttpHost();
        $headers['X-Forwarded-Host'] = $request->getHttpHost();
        $headers['X-Forwarded-Proto'] = $request->getScheme();
        $headers['X-Forwarded-For'] = (string) $request->ip();
        $headers[self::ROUTED_HEADER] = Cell::id();

        try {
            $response = Http::withHeaders($headers)->withoutRedirecting()->timeout(30)
                ->withBody((string) $request->getContent(), (string) $request->header('Content-Type', 'application/octet-stream'))
                ->send($request->getMethod(), $base.$request->getRequestUri());
        } catch (Throwable $e) {
            report($e);

            // Senders of webhooks retry on a 503.
            return response('Cell '.$target.' could not be reached.', 503, ['Retry-After' => '30']);
        }

        $passOn = collect($response->headers())
            ->except(['Transfer-Encoding', 'transfer-encoding', 'Connection', 'connection', 'Content-Encoding', 'content-encoding', 'Content-Length', 'content-length'])
            ->all();

        return response($response->body(), $response->status(), $passOn);
    }
}
