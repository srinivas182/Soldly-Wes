<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Marketing\Showcase\HouseOffer;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Seller\HomesForSale;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Site\Templates\SiteTemplate;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The main site's ways to sell, websites for agents, pricing and joining (Sprint 29.7). Prices come
 * from the admin area, never from code: Soldly's own packages on SoldSolo Homes, agency plans, and
 * the Get Help tasks agents do for private sellers.
 */
class SellPagesController extends Controller
{
    public function __construct(private readonly Seo $seo) {}

    /**
     * "Selling your home?" (Sprint 52.1): Soldly sells to agencies only, so owners are sent to agencies on Soldly:
     * a free appraisal from up to three local agencies, and the directory once enough agencies are listed.
     */
    public function sell(AgentDirectory $directory): Response
    {
        $this->seo->set([
            'title' => 'Selling your home? Sell with a local agency',
            'description' => 'Agencies on '.Brand::name().' can sell your home privately for a fixed fee, or with their full service. Ask up to three local agencies for a free appraisal.',
            'indexable' => true, 'canonical' => '/sell',
        ]);

        return Inertia::render('platform/sell', ['directoryOpen' => $directory->isOpen()]);
    }

    /** Sprint 52.1: the old private-seller pages go to "Selling your home?" while HQ doesn't sell to owners. */
    private function closed(): ?RedirectResponse
    {
        return app(PrivateSelling::class)->open() ? null : redirect('/sell', 302); // HQ can open it at any time, so not permanent
    }

    public function privately(): Response|RedirectResponse
    {
        if (($closed = $this->closed()) !== null) {
            return $closed;
        }
        $this->seo->set([
            'title' => 'Sell your home yourself',
            'description' => 'Fixed-price packages to sell privately: listing on realestate.com.au and Domain, open homes, offers and paperwork, step by step.',
            'indexable' => true, 'canonical' => '/sell/privately',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'privately', 'packages' => $this->packages(), 'tasks' => [], 'houseUrl' => $this->houseUrl()]);
    }

    /** Rent out privately (Sprint 30.8): packages for private landlords, listed until leased. */
    public function rentPrivately(): Response|RedirectResponse
    {
        if (($closed = $this->closed()) !== null) {
            return $closed;
        }
        $this->seo->set([
            'title' => 'Rent out your property privately',
            'description' => 'List your rental on realestate.com.au, Domain and '.Brand::name().' until it is leased, with online applications and tenant selection in one place.',
            'indexable' => true, 'canonical' => '/rent-out-privately',
        ]);
        $packages = SellerPackage::query()->active()->forLandlords()->whereNull('storefront_id')->ordered()->get();

        return Inertia::render('platform/rent-privately', [
            'packages' => array_values($packages->map->toPublicArray()->all()),
        ]);
    }

    public function assisted(): Response|RedirectResponse
    {
        if (($closed = $this->closed()) !== null) {
            return $closed;
        }
        $this->seo->set([
            'title' => 'Sell with an agent\'s help',
            'description' => 'Sell privately and book a local agent only for the parts you want: a price review, open homes, negotiating or paperwork.',
            'indexable' => true, 'canonical' => '/sell/agent-assisted',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'assisted', 'packages' => $this->packages(), 'tasks' => $this->tasks(), 'houseUrl' => $this->houseUrl()]);
    }

    public function withAgent(): Response|RedirectResponse
    {
        if (($closed = $this->closed()) !== null) {
            return $closed;
        }
        $this->seo->set([
            'title' => 'Sell with a local agent',
            'description' => 'Compare local agents and ask up to three for a free appraisal, or let us match you with agents who cover your suburb.',
            'indexable' => true, 'canonical' => '/sell/with-an-agent',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'agent', 'packages' => [], 'tasks' => [], 'houseUrl' => $this->houseUrl()]);
    }

    /** Websites for agents and agencies: the tiers arrive in Sprint 30; until then, register interest. */
    public function websites(): Response
    {
        $this->seo->set([
            'title' => 'Websites for agents and agencies',
            'description' => ('Your own real estate website, CRM and listing distribution on '.Brand::name().', without building or maintaining your own system.'),
            'indexable' => true, 'canonical' => '/websites',
        ]);

        return Inertia::render('platform/websites', ['plans' => $this->plans()]);
    }

    /** Pricing for agencies and agents (Sprint 37.2): plans first, with what each one includes. */
    public function pricing(Request $request): Response
    {
        // Sprint 69.3: one pricing page with a tab for each audience. Private sellers only while Soldly sells to them.
        $sellers = app(PrivateSelling::class)->open();
        $for = in_array($request->query('for'), ['agents', 'sellers'], true) ? (string) $request->query('for') : 'agencies';
        if ($for === 'sellers' && ! $sellers) {
            $for = 'agencies';
        }
        $this->seo->set([
            'title' => 'Simple pricing that grows with your agency',
            'description' => 'Every plan includes your first agent, with what each plan includes. Publish to realestate.com.au, Domain and socialrealestate.ai. Free trial, no card needed, no lock-in. Prices exclude GST.',
            'indexable' => true, 'canonical' => '/pricing',
        ]);
        $plans = $this->plans();
        $slugs = array_values(array_map(fn (array $p) => (string) $p['slug'], array_filter($plans, fn (array $p) => ! ($p['price_on_application'] ?? false))));

        return Inertia::render('platform/pricing', [
            'plans' => $plans,
            'trialDays' => (int) (AgencyPlan::query()->forAgencies()->active()->min('trial_days') ?? 14),
            'comparison' => FeatureCatalogue::comparison($slugs, (array) app(Settings::class)->get('agent_tools.off_by_plan', [])),
            'audience' => $for,
            'soloPlans' => array_values(AgencyPlan::query()->forSolo()->purchasable()->ordered()->get()->map->toPublicArray()->all()),
            'sellersOpen' => $sellers,
            'sellerPackages' => $sellers ? $this->packages() : [],
            'houseUrl' => $sellers ? $this->houseUrl() : null,
        ]);
    }

    /** Pricing for private sellers (Sprint 37.2): "Sell it yourself". */
    public function sellItYourself(): Response|RedirectResponse
    {
        if (($closed = $this->closed()) !== null) {
            return $closed;
        }
        $this->seo->set([
            'title' => 'Sell it yourself: packages and prices',
            'description' => 'One fixed price for your property instead of commission. Listed on socialrealestate.ai, realestate.com.au and Domain. Prices are before GST.',
            'indexable' => true, 'canonical' => '/pricing/sell-it-yourself',
        ]);

        return Inertia::render('platform/sell-it-yourself', ['packages' => $this->packages(), 'houseUrl' => $this->houseUrl(), 'everyPackage' => FeatureCatalogue::everyPackage()]);
    }

    /**
     * For agents thinking of going independent (Sprint 35.7): what they keep today against what
     * they would keep on a SoldSolo plan. Indicative, worked out from their own figures and our
     * plan prices; the figures are in the address so the result can be shared.
     */
    public function independent(): Response
    {
        $this->seo->set([
            'title' => 'Going independent? See what you would keep',
            'description' => 'Compare what you keep today with what you would keep running your own business on '.Brand::name().'. Your figures, our prices, no sign-up.',
            'indexable' => true, 'canonical' => '/go-independent',
        ]);
        $plans = AgencyPlan::query()->forSolo()->active()->ordered()->get(); // Sprint 69.1: going independent means a solo plan

        return Inertia::render('platform/independent', [
            'plans' => $plans->where('price_on_application', false)->map(fn (AgencyPlan $p) => ['slug' => $p->slug, 'name' => $p->name, 'monthly_price_cents' => $p->monthly_price_cents])->values(),
            'bespoke' => $plans->firstWhere('price_on_application', true)?->toPublicArray(),
        ]);
    }

    /** Every feature, for agencies, agents and private sellers, from FeatureCatalogue (Sprint 36.2). */
    public function features(): Response
    {
        $this->seo->set([
            'title' => 'Why '.Brand::name(), // Sprint 52.3: the agency's journey, then every module and feature
            'description' => 'Why agencies choose '.Brand::name().': seller leads near you, listings on every portal, buyers and offers, CRM, websites, marketing and AI on one platform, with the challenge each one solves.',
            'indexable' => true, 'canonical' => '/features',
        ]);

        return Inertia::render('platform/features', ['areas' => FeatureCatalogue::areas(), 'count' => FeatureCatalogue::count(), 'sellersOpen' => app(PrivateSelling::class)->open()]);
    }

    /** Why us for licensed agents who trade in their own name (Sprint 69.3). */
    public function whySoloAgents(): Response
    {
        $this->seo->set([
            'title' => Brand::name().' for solo agents',
            'description' => 'For licensed agents who trade in their own name: your own website, contacts, listings and marketing in one place, with no office or team costs.',
            'indexable' => true, 'canonical' => '/features/solo-agents',
        ]);

        return Inertia::render('platform/why-audience', ['audience' => 'agents', 'soloFromCents' => SoloPlans::fromCents(), 'sellerFromCents' => null, 'sellersOpen' => app(PrivateSelling::class)->open()]);
    }

    /** Why us for home owners selling privately (Sprint 69.3); only while Soldly sells to them. */
    public function whyPrivateSellers(): Response|RedirectResponse
    {
        if (! app(PrivateSelling::class)->open()) {
            return redirect('/sell', 302);
        }
        $this->seo->set([
            'title' => 'Sell your home yourself with '.Brand::name(),
            'description' => 'One fixed price instead of commission. Your listing on the major portals, with help from a verified local agent when you want it.',
            'indexable' => true, 'canonical' => '/features/private-sellers',
        ]);

        return Inertia::render('platform/why-audience', ['audience' => 'sellers', 'soloFromCents' => SoloPlans::fromCents(), 'sellerFromCents' => SoloPlans::sellerFromCents(), 'sellersOpen' => true]);
    }

    /** One page for agencies (Sprint 36.3): their features, plans and moving in. */
    public function forAgencies(): Response
    {
        return $this->audience('agencies', Brand::name().' for agencies', 'Your team, pipeline, portals and website on one system, with seller leads from home owners near you. Free trial, free move in.');
    }

    /** One page for agents, including those going independent (Sprint 36.3). */
    public function forAgents(): Response
    {
        return $this->audience('agents', Brand::name().' for agents', 'Your own website, contacts, calls, newsletters, ads and AI in one back office, in an agency or on your own.');
    }

    private function audience(string $area, string $title, string $description): Response
    {
        $canonical = $area === 'agencies' ? '/for-agencies' : '/for-agents';
        $this->seo->set(['title' => $title, 'description' => $description, 'indexable' => true, 'canonical' => $canonical]);

        return Inertia::render('platform/audience', [
            'audience' => $area,
            'area' => FeatureCatalogue::areas($area)[$area],
            'connect' => FeatureCatalogue::areas('connect')['connect'],
            'plans' => $this->plans(),
        ]);
    }

    /** Moving to SoldSolo from any system, free (Sprint 36.3, describing Sprint 34). */
    public function move(): Response
    {
        $this->seo->set([
            'title' => 'Move to '.Brand::name().' free',
            'description' => 'Bring your contacts, listings and history from MRI Eagle, MRI Vault, Rex, Agentbox, Mantis or any export. Free, checked before anything goes live, or done for you.',
            'indexable' => true, 'canonical' => '/move',
        ]);

        return Inertia::render('platform/move', [
            'systems' => array_values(array_map(fn (array $s) => $s['label'], array_filter(AgencyMoves::SOURCES, fn (string $k) => $k !== 'other', ARRAY_FILTER_USE_KEY))),
            'crms' => array_values(array_map(fn (array $s) => $s['label'], array_filter(AgencyMoves::SOURCES, fn (array $s) => $s['crm'] !== null))),
        ]);
    }

    /** How it works (Sprint 52.2): sign up in four steps, move in free, go live. */
    public function howItWorks(Request $request): Response
    {
        $this->seo->set([
            'title' => 'How it works',
            'description' => 'How agencies, solo agents and private sellers get started: sign up, move your data in free, and go live on your website and the portals.',
            'indexable' => true, 'canonical' => '/how-it-works',
        ]);

        $open = app(PrivateSelling::class)->open();
        $for = in_array($request->query('for'), ['agents', 'sellers'], true) ? $request->query('for') : 'agencies';

        // Sprint 70.6: one tab per kind of customer; private sellers only while Soldly sells to them.
        return Inertia::render('platform/how-it-works', [
            'sellersOpen' => $open,
            'houseUrl' => $this->houseUrl(),
            'audience' => $for === 'sellers' && ! $open ? 'agencies' : $for,
        ]);
    }

    /** Every built-in website design, with its full-page preview (Sprint 52.2). */
    public function designs(): Response
    {
        $this->seo->set([
            'title' => 'Website designs for agencies',
            'description' => 'Ten professional website designs for real estate agencies, with a site for every agent and listing pages in your brand. Preview any design full page.',
            'indexable' => true, 'canonical' => '/designs',
        ]);

        return Inertia::render('platform/designs', [
            'designs' => SiteTemplate::query()->where('active', true)->where('builtin', true)->ordered()->get()->map(fn (SiteTemplate $t) => [
                'key' => $t->key,
                'name' => $t->name,
                'description' => $t->description,
                'image' => '/images/site-templates/previews/'.$t->key.'.jpg',
            ])->values(),
        ]);
    }

    /** "I want to…": sends each person to the right sign-up. */
    public function join(): Response
    {
        $this->seo->set(['title' => 'Start free', 'description' => 'Start a free trial as an agency or a solo agent, sell your own home, or find a home to buy.', 'indexable' => true, 'canonical' => '/join']);

        // Sprint 70.6: every "Start free trial" button lands here, so each person picks the right sign-up.
        return Inertia::render('platform/start', ['houseUrl' => $this->houseUrl(), 'sellersOpen' => app(PrivateSelling::class)->open()]);
    }

    /** Homes private sellers are selling with Soldly, with search (Sprint 70.8). Only while private selling is open. */
    public function homesForSale(Request $request, HomesForSale $homes): Response|RedirectResponse
    {
        if (! app(PrivateSelling::class)->open()) {
            return redirect('/sell');
        }
        $filters = [
            'suburb' => is_string($v = $request->query('suburb')) ? mb_substr(trim($v), 0, 80) : '',
            'property_type' => in_array($t = $request->query('property_type'), ['house', 'townhouse', 'unit', 'apartment', 'land', 'acreage', 'villa'], true) ? $t : '',
            'min' => ($n = (int) $request->query('min')) > 0 ? $n : null,
            'max' => ($n = (int) $request->query('max')) > 0 ? $n : null,
            'beds' => ($n = (int) $request->query('beds')) > 0 ? min($n, 6) : null,
            'baths' => ($n = (int) $request->query('baths')) > 0 ? min($n, 4) : null,
            'show' => array_key_exists($s = (string) $request->query('show'), HomesForSale::SHOW) ? $s : '',
            'sort' => array_key_exists($s = (string) $request->query('sort'), HomesForSale::SORTS) ? $s : 'newest',
        ];
        $this->seo->set(['title' => 'Homes for sale by their owners', 'description' => 'Homes for sale privately by their owners on '.Brand::name().'. Search by suburb, price and bedrooms, book an inspection and make an offer.', 'indexable' => true, 'canonical' => '/homes-for-sale']);

        return Inertia::render('platform/homes-for-sale', [
            ...$homes->search($filters, max(1, (int) $request->query('page', 1))),
            'filters' => $filters,
            'show' => collect(HomesForSale::SHOW)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'sorts' => collect(HomesForSale::SORTS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'houseUrl' => $this->houseUrl(),
        ]);
    }

    private function houseUrl(): string
    {
        return app(HouseOffer::class)->url();
    }

    /** @return list<array<string, mixed>> */
    private function packages(): array
    {
        return app(HouseOffer::class)->packages();
    }

    /** @return list<array<string, mixed>> */
    private function plans(): array
    {
        return array_values(AgencyPlan::query()->forAgencies()->active()->ordered()->get()->map->toPublicArray()->all());
    }

    /**
     * What agents do for private sellers through Get Help (config/marketplace.php).
     *
     * @return list<array{key: string, label: string, help: string}>
     */
    private function tasks(): array
    {
        $tasks = [];
        foreach ((array) config('marketplace.tasks', []) as $key => $task) {
            if (is_array($task) && isset($task['label'], $task['help'])) {
                $tasks[] = ['key' => (string) $key, 'label' => (string) $task['label'], 'help' => (string) $task['help']];
            }
        }

        return $tasks;
    }
}
