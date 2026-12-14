<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Sre\SreDiscounts;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SoldSolo for agencies (mockup 08), at /for-agents since the main site got its own home page
 * (Sprint 29.2).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, Seo $seo, Funnel $funnel): Response
    {
        $plans = AgencyPlan::query()->active()->ordered()->get();
        /** @var list<array{question: string, answer: string}> $faqs */
        $faqs = (array) config('content.faqs.agency');

        $seo->set([
            'title' => 'Private-sale software for Australian agencies',
            'description' => 'Run your own branded private-sale service. Free price estimates, buyer matching and one-click publishing to realestate.com.au and Domain. Unlimited sellers, no lock-in.',
            'indexable' => true,
            'canonical' => '/for-agents',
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
        ]);
    }
}
