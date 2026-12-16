<?php

namespace App\Domain\Cells;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Works out which cell a request belongs to (Sprint 49.3). Used by the RouteToCell middleware.
 *
 * In order: an agency's own site address (directory); then, for calls from other systems, the cell carried
 * by the ids in them (Stripe metadata, Twilio's ?cell=, reply email addresses, API credentials); then, for
 * a sign-in, the cell of the person's email; then the visitor's cell cookie; otherwise the home cell.
 */
class Router
{
    /** Paths called by other systems: forwarded as they are rather than redirected. */
    public const MACHINE_PATHS = ['webhooks/*', 'crm/webhooks/*', 'api/*', 'internal/*'];

    /** Sign-in requests that carry the person's email address. */
    private const SIGN_IN_PATHS = ['login', 'login/link', 'login/code', 'forgot-password'];

    public function __construct(private readonly Directory $directory, private readonly ListingIndex $index) {}

    public function cellFor(Request $request): string
    {
        $host = $request->getHost();
        if (! $this->isPlatformHost($host) && ($cell = $this->directory->cellForHost($host)) !== null) {
            return $cell;
        }
        if ($this->isMachine($request)) {
            return $this->fromMachineRequest($request);
        }
        if ($request->isMethod('POST') && $request->is(...self::SIGN_IN_PATHS) && is_string($email = $request->input('email')) && $email !== '') {
            $cells = $this->directory->cellsForEmail($email);
            if ($cells !== []) {
                // Someone in two cells (rare): their own choice (cookie) if it is one of them, else the latest.
                $chosen = $this->cookieCell($request);

                return $chosen !== null && in_array($chosen, $cells, true) ? $chosen : $cells[0];
            }
        }

        return $this->cookieCell($request) ?? Cell::home();
    }

    public function isMachine(Request $request): bool
    {
        return $request->is(...self::MACHINE_PATHS) || $request->bearerToken() !== null;
    }

    public function cookieCell(Request $request): ?string
    {
        $value = $request->cookies->get((string) config('cell.cookie'));

        return is_string($value) && preg_match('/^[1-9][0-9]{0,3}$/', $value) === 1 ? $value : null;
    }

    private function fromMachineRequest(Request $request): string
    {
        if (($token = $request->bearerToken()) !== null) {
            return Cell::of($token);
        }
        if ($request->is('api/*/oauth/token')) {
            $client = $request->input('client_id') ?? $request->getUser();
            if (is_string($client)) {
                return Cell::of($client);
            }
        }
        if ($request->is('internal/*')) {
            return Cell::id(); // the edge asking this cell
        }
        if ($request->is('webhooks/twilio/*') && is_string($cell = $request->query('cell'))) {
            return Cell::of(['cell' => $cell]);
        }
        if ($request->is('webhooks/stripe')) {
            $object = (array) $request->json('data.object', []);
            foreach ([$object['metadata'] ?? null, $object['subscription_details']['metadata'] ?? null, $object['parent']['subscription_details']['metadata'] ?? null] as $metadata) {
                if (is_array($metadata) && isset($metadata['cell'])) {
                    return Cell::of($metadata);
                }
            }
        }
        // Sprint 49.5: portal enquiries carry the listing's id; the listing index knows its cell.
        if ($request->is('webhooks/portals/domain/*') && is_string($ad = $request->input('providerAdId')) && $ad !== '') {
            return $this->index->cellForPublicId($ad) ?? Cell::home();
        }
        if ($request->is('webhooks/inbound/email')) {
            $notice = (array) json_decode((string) $request->json('Message', ''), true);
            foreach ((array) ($notice['receipt']['recipients'] ?? $notice['mail']['destination'] ?? []) as $to) {
                if (is_string($to) && ($cell = Cell::of(Str::lower($to))) !== Cell::home()) {
                    return $cell;
                }
                if (is_string($to) && preg_match('/^listing-([0-9a-z]{26})@/i', $to, $m) === 1 && ($cell = $this->index->cellForPublicId($m[1])) !== null) {
                    return $cell;
                }
            }
        }

        return Cell::home();
    }

    private function isPlatformHost(string $host): bool
    {
        $host = Str::lower($host);
        $bare = Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;
        $platform = array_filter([config('soldly.domains.platform'), config('soldly.domains.developers'), ...(array) config('soldly.domains.platform_aliases', [])]);

        return in_array($bare, array_map(fn ($h) => Str::lower((string) $h), $platform), true);
    }
}
