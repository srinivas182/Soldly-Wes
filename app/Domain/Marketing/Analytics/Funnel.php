<?php

namespace App\Domain\Marketing\Analytics;

use App\Domain\Storefront\CurrentStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records funnel steps from the server: no cookies beyond the session, no third parties, no IP
 * addresses. The channel is worked out on the first step of a visit and kept for the rest.
 */
class Funnel
{
    /** Steps in order, with the label shown to the super admin. */
    public const STEPS = [
        'platform_view' => 'Agency site visit',
        'demo_requested' => 'Demo or trial requested',
        'agency_trial_started' => 'Agency trial started',
        'solo_trial_started' => 'Solo agent trial started', // Sprint 69.2
        'storefront_view' => 'Storefront visit',
        'estimate_started' => 'Estimate started',
        'estimate_shown' => 'Estimate shown',
        'signup_started' => 'Sign-up started',
        'signup_done' => 'Sign-up done',
        'alert_created' => 'Buyer alert created',
    ];

    private const SESSION_CHANNEL = 'funnel.channel';

    private const SESSION_VISITOR = 'funnel.visitor';

    public function __construct(private readonly CurrentStorefront $storefront) {}

    public function record(Request $request, string $event): void
    {
        if (! array_key_exists($event, self::STEPS) || ! $request->hasSession() || $this->isBot($request)) {
            return;
        }

        try {
            $session = $request->session();
            $referrer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
            $referrer = is_string($referrer) ? Str::lower($referrer) : null;

            $channel = $session->get(self::SESSION_CHANNEL);
            if (! is_string($channel)) {
                $channel = Channel::detect($referrer, $request->query(), $request->getHost())->value;
                $session->put(self::SESSION_CHANNEL, $channel);
            }

            // A random id kept in the session (it survives sign-in, unlike the session id).
            $visitor = $session->get(self::SESSION_VISITOR);
            if (! is_string($visitor)) {
                $visitor = Str::random(40);
                $session->put(self::SESSION_VISITOR, $visitor);
            }

            $utm = $request->query('utm_source');

            FunnelEvent::query()->create([
                'visitor' => hash('sha256', $visitor),
                'event' => $event,
                'channel' => $channel,
                'site' => $this->storefront->has() ? 'storefront' : 'platform',
                'storefront_id' => $this->storefront->id(),
                'referrer_host' => $referrer !== null && $referrer !== Str::lower($request->getHost()) ? Str::limit($referrer, 120, '') : null,
                'utm_source' => is_string($utm) ? Str::limit($utm, 60, '') : null,
            ]);
        } catch (Throwable $e) {
            // Analytics must never break a page.
            Log::warning('Funnel event not recorded', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }

    private function isBot(Request $request): bool
    {
        $agent = Str::lower((string) $request->userAgent());

        return $agent === '' || Str::contains($agent, ['bot', 'crawler', 'spider', 'slurp', 'headless', 'lighthouse', 'preview']);
    }
}
