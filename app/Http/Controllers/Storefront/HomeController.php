<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketplace\MarketplaceDirectory;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Storefront\Branding\StorefrontEditor;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Storefront home page (mockup 01): SoldSolo's own storefront or an agency's, in its branding.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, CurrentStorefront $current, Settings $settings, Seo $seo, Funnel $funnel, PublicListings $listings, StorefrontEditor $editor): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $agentSite = $request->attributes->get('agent_site');
        if ($agentSite instanceof AgentSite) {
            return app(AgentSiteController::class)->render($seo, $agentSite->load('user'), ownDomain: true); // an agent's own domain (Sprint 18.2)
        }

        // An agency that switched private selling off shows no packages (Sprint 30.2).
        $packages = $storefront->offersPrivateSelling() ? $storefront->sellerPackages()->packages()->active()->ordered()->get() : new Collection;
        $compareSlug = $settings->string('savings.compare_package');
        $compare = $packages->firstWhere('slug', $compareSlug)
            ?? $packages->first(fn (SellerPackage $p): bool => $p->price_cents > 0);

        /** @var list<array{question: string, answer: string}> $faqs */
        $faqs = (array) config('content.faqs.seller');
        $who = $storefront->is_house ? 'local agents' : ($storefront->agency->name ?? $storefront->name);

        $seo->set([
            'title' => 'Sell your home privately',
            'description' => "Sell your home yourself with {$storefront->name}. Free price estimate, buyers already looking, listing on realestate.com.au and Domain, and help from {$who} when you want it. No commission.",
            'indexable' => true,
            'canonical' => '/',
        ])->addFaqs($faqs);

        if ($packages->isNotEmpty()) {
            $seo->addSchema([
                '@type' => 'Service',
                'name' => 'Private sale packages',
                'serviceType' => 'Private property sale',
                'areaServed' => 'AU',
                'provider' => ['@id' => $seo->url('/').'#organization'],
                'offers' => $packages->map(fn (SellerPackage $p) => [
                    '@type' => 'Offer',
                    'name' => $p->name,
                    'description' => $p->summary,
                    'price' => number_format($p->price_cents / 100, 2, '.', ''),
                    'priceCurrency' => 'AUD',
                ])->values()->all(),
            ]);
        }

        $funnel->record($request, 'storefront_view');

        return Inertia::render('storefront/home', [
            'faqs' => $faqs,
            'packages' => $packages->map->toPublicArray()->values(),
            'srePercent' => $storefront->is_house ? app(SreDiscounts::class)->sellerPercent() : 0,
            'savings' => [
                'commission_rate' => $settings->float('savings.commission_rate'),
                'default_price' => (int) $settings->float('savings.default_price'),
                'package_name' => $compare?->name,
                'package_price_cents' => $compare?->price_cents,
            ],
            'partners' => $this->partners($storefront, $settings),
            // Real Get Help agencies and prices instead of the example card (Sprint 10.5).
            'helpers' => app(MarketplaceDirectory::class)->featured(3, $storefront->is_house ? null : $storefront->agency_id),
            'startUrl' => '/estimate',
            'hero_url' => $storefront->heroUrl(),
            'about' => $storefront->about !== null ? Str::limit(Str::squish($storefront->about), 320) : null,
            'listings' => array_map(fn (Listing $l) => $listings->card($l), array_values($listings->owned($storefront)->with('photos')->published()->latest('listed_at')->take(6)->get()->all())),
            'sold' => array_map(fn (Listing $l) => $listings->card($l), array_values($listings->owned($storefront)->with('photos')->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->latest('sold_at')->take(3)->get()->all())),
            'team' => array_slice($editor->team($storefront, true), 0, 4),
        ]);
    }

    /**
     * Real partner agencies, shown on the house storefront only once enough are active, so the
     * page never looks empty or relies on made-up agencies.
     *
     * @return array<int, array{name: string, url: string}>
     */
    private function partners(Storefront $storefront, Settings $settings): array
    {
        if (! $storefront->is_house) {
            return [];
        }

        $partners = Storefront::query()
            ->active()
            ->where('is_house', false)
            ->whereHas('agency', fn ($q) => $q->where('status', AgencyStatus::Active))
            ->with('agency')
            ->orderBy('name')
            ->limit(6)
            ->get();

        if ($partners->count() < (int) $settings->float('agencies.min_to_show')) {
            return [];
        }

        return $partners->map(fn (Storefront $s): array => [
            'name' => $s->agency->name ?? $s->name,
            'url' => $s->url(),
        ])->values()->all();
    }
}
