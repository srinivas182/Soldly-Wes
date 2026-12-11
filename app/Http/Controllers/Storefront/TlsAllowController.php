<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Storefront\Domains\OwnDomains;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Asked by the edge server (Caddy on-demand TLS) before it gets a certificate for a host
 * (Sprint 12.4). 200 only for live own domains and SoldSolo's own addresses, and only with the
 * shared key, so nobody can make SoldSolo request certificates for other people's domains.
 */
class TlsAllowController extends Controller
{
    public function __invoke(Request $request, OwnDomains $domains): Response
    {
        $key = (string) config('soldly.domains.tls_ask_key');
        abort_if($key === '' || ! hash_equals($key, (string) $request->query('key', '')), 403);
        $domain = (string) $request->query('domain', '');

        return response('', $domain !== '' && $domains->tlsAllowed($domain) ? 200 : 404);
    }
}
