<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Ideas\Release;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Marketing\Showcase\HouseOffer;
use App\Domain\Sre\SreDiscounts;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The main site's home page: what SoldSolo is, why to use it, everything it offers in one place,
 * and the packages and plans (Sprint 36.1 back on "/", 36.2 the full showcase). The features come
 * from FeatureCatalogue and "Recently added" from published releases, so the page keeps up with
 * what is built.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, Seo $seo, Funnel $funnel): Response
    {
        $plans = AgencyPlan::query()->active()->ordered()->get();
        $buyable = $plans->reject(fn (AgencyPlan $p) => $p->price_on_application);
        $from = $buyable->where('monthly_price_cents', '>', 0)->min('monthly_price_cents');
        $house = app(HouseOffer::class);
        /** @var list<array{question: string, answer: string}> $faqs */
        $faqs = (array) config('content.faqs.agency');

        $seo->set([
            'title' => 'Private-sale software for Australian agencies',
            'description' => 'Private-sale and agency software for Australia: your branded site, packages paid to you, socialrealestate.ai, realestate.com.au and Domain, CRM, agent websites and AI, in one place. Free trial, free move in.',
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

        return Inertia::render('platform/home', [
            'plans' => $plans->map->toPublicArray()->values(),
            'faqs' => $faqs,
            'srePercent' => app(SreDiscounts::class)->agencyPercent(),
            // Sprint 36.2: everything in one place, kept up to date from the catalogue and releases.
            'areas' => FeatureCatalogue::areas(),
            'featureCount' => FeatureCatalogue::count(),
            'recent' => Release::query()->whereNotNull('published_at')->where('show_on_site', true)->latest('published_at')->limit(4)
                ->get(['id', 'title', 'body', 'published_at'])->map(fn (Release $r) => ['id' => $r->id, 'title' => $r->title,
                    'body' => Str::limit(trim((string) strtok($r->body, "\n")), 200), 'date' => $r->published_at?->toDateString()])->values(),
            'packages' => config('soldly.hq_private_sales') ? $house->packages() : [], // Sprint 52.1: agencies only
            'houseUrl' => $house->url(),
            'trialDays' => (int) ($buyable->min('trial_days') ?? 14),
            'fromCents' => is_numeric($from) ? (int) $from : null,
        ]);
    }
}
