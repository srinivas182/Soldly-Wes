<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Ideas\Release;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Showcase\AgencyFaqs;
use App\Domain\Marketing\Showcase\FoundingOffer;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Sre\SreDiscounts;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The main site's home page (Sprint 36.1, rebuilt in 52.2): Soldly sold to agencies, with the six-slide hero, the
 * platform, agencies' problems, the income calculator, integrations, designs, Australian rules, switching, the plans
 * from Admin → Pricing and the founding-agency offer when HQ has it on.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, Seo $seo, Funnel $funnel): Response
    {
        $plans = AgencyPlan::query()->forAgencies()->active()->ordered()->get();
        $buyable = $plans->reject(fn (AgencyPlan $p) => $p->price_on_application);
        $from = $buyable->where('monthly_price_cents', '>', 0)->min('monthly_price_cents');
        /** @var list<array{question: string, answer: string}> $faqs */
        $faqs = app(AgencyFaqs::class)->all();

        $seo->set([
            'title' => 'Build your own agency. Say yes to every seller.',
            'description' => 'Offer sellers the option that suits them, from a private sale to full service, and earn at every level. List on realestate.com.au, Domain and socialrealestate.ai in one click, and run your whole agency from one login. Free trial, free move in.',
            'indexable' => true,
            'canonical' => '/',
        ])->addSchema([
            '@type' => 'SoftwareApplication',
            'name' => Brand::name(),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'description' => 'Private-sale portal software for Australian real estate agencies.',
            'offers' => $plans->reject(fn (AgencyPlan $p) => $p->price_on_application)->map(fn (AgencyPlan $p) => [
                '@type' => 'Offer',
                'name' => $p->name,
                'price' => number_format($p->monthly_price_cents / 100, 2, '.', ''),
                'priceCurrency' => 'AUD',
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => number_format($p->monthly_price_cents / 100, 2, '.', ''), 'priceCurrency' => 'AUD', 'unitCode' => 'MON', 'valueAddedTaxIncluded' => true],
            ])->values()->all(),
        ])->addFaqs($faqs);

        $funnel->record($request, 'platform_view');

        // Sprint 52.2: the agencies-only home page. Features live on Why Soldly (/features), so the catalogue is no
        // longer repeated here; "Recently added" stays, from the releases HQ leaves on the site.
        return Inertia::render('platform/home', [
            'plans' => $plans->map->toPublicArray()->values(),
            'faqs' => $faqs,
            'srePercent' => app(SreDiscounts::class)->agencyPercent(),
            'trialDays' => (int) ($buyable->min('trial_days') ?? 14),
            'fromCents' => is_numeric($from) ? (int) $from : null,
            'founding' => app(FoundingOffer::class)->forHomePage(),
            // Sprint 69.3: the visitor journey for agencies, solo agents and private sellers.
            'soloFromCents' => SoloPlans::fromCents(),
            'sellerFromCents' => ($sellers = app(PrivateSelling::class)->open()) ? SoloPlans::sellerFromCents() : null,
            'sellersOpen' => $sellers,
            'siteBase' => (string) config('soldly.domains.storefront_base'),
            'recent' => Release::query()->whereNotNull('published_at')->where('show_on_site', true)->latest('published_at')->limit(4)
                ->get(['id', 'title', 'body', 'published_at'])->map(fn (Release $r) => ['id' => $r->id, 'title' => $r->title,
                    'body' => Str::limit(trim((string) strtok($r->body, "\n")), 200), 'date' => $r->published_at?->toDateString()])->values(),
        ]);
    }
}
