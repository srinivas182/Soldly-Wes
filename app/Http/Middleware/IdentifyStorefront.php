<?php

namespace App\Http\Middleware;

use App\Domain\Campaigns\Campaigns;
use App\Domain\Network\AgentSites;
use App\Domain\Newsletter\Engagement;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes each request to the platform site or a storefront by host name. Unknown hosts and
 * paused storefronts get a 404. Health checks answer on every host.
 */
class IdentifyStorefront
{
    /** The house storefront's pages that sell to owners (Sprint 52.1). */
    public const HOUSE_SELLING_PAGES = ['/', 'estimate', 'estimate/*', 'guides', 'guides/*', 'sell-privately/*'];

    public function __construct(
        private readonly StorefrontResolver $resolver,
        private readonly CurrentStorefront $current,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->set(null);

        if ($request->is('health', 'up', 'internal/*')) {
            return $next($request);
        }

        // A network agent's own domain (Sprint 18.2): the network's storefront, with the agent's page at "/".
        $agentSite = app(AgentSites::class)->forHost($request->getHost());
        $request->attributes->set('agent_site', $agentSite);
        $site = $agentSite !== null ? Storefront::query()->where('agency_id', $agentSite->agency_id)->first() : $this->resolver->resolve($request->getHost());

        if ($site === null) {
            abort(404);
        }
        $request->attributes->set('site', $site instanceof Storefront ? 'storefront' : $site);

        if ($site instanceof Storefront) {
            abort_unless($site->isActive(), 404);
            // A storefront on its own domain (Sprint 12.4): every other address redirects to it,
            // so search ranking and links move with it.
            $canonical = $site->domain;
            if ($agentSite === null && $canonical !== null && $canonical !== '' && strtolower($request->getHost()) !== strtolower($canonical) && $request->isMethodSafe()) {
                return redirect()->away($request->getScheme().'://'.$canonical.$request->getRequestUri(), 301);
            }
            $this->current->set($site);
            // Sprint 52.1: Soldly sells to agencies only. The house storefront's selling pages send owners to
            // the main site's "sell with a local agency" page; its listings and sellers' accounts keep working.
            if ($site->is_house && ! app(PrivateSelling::class)->open() && $request->isMethodSafe() && $request->is(...self::HOUSE_SELLING_PAGES)) {
                return redirect()->away((parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.config('soldly.domains.platform').'/sell', 302);
            }
            // Campaign links and just-sold cards (Sprint 12.5): count the visit once per
            // session and remember the campaign, so a lead from this visit is traced to it.
            if ($request->isMethodSafe() && ($request->query->has('c') || $request->query('from') === 'just-sold') && $request->hasSession()) {
                $campaign = Campaigns::fromReference(is_string($request->query('c')) ? $request->query('c') : null, is_string($request->query('listing')) ? $request->query('listing') : null);
                if ($campaign !== null && $campaign->agency_id === $site->agency_id && $request->session()->get('campaign_ref') !== $campaign->id) {
                    $request->session()->put('campaign_ref', $campaign->id);
                    $campaign->increment('visits');
                }
            }
            // A known contact from one of the agency's newsletters visited (Sprint 33.5).
            if ($site->agency_id !== null) {
                try {
                    app(Engagement::class)->visited($request, $site->agency_id);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $next($request);
    }
}
