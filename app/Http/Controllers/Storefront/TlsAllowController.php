<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Cells\Directory;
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
    public function __invoke(Request $request, OwnDomains $domains, Directory $directory): Response
    {
        $key = (string) config('soldly.domains.tls_ask_key');
        abort_if($key === '' || ! hash_equals($key, (string) $request->query('key', '')), 403);
        $domain = (string) $request->query('domain', '');

        // Sprint 49.3: with several cells, an agency domain served by another cell is also allowed, so the
        // shared edge can answer it before handing the visit over.
        $allowed = $domain !== '' && ($domains->tlsAllowed($domain) || (config('cell.router') && $directory->cellForHost($domain) !== null));

        return response('', $allowed ? 200 : 404);
    }
}
