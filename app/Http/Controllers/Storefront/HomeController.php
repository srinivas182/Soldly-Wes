<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Storefront home page (mockup 01): Soldly's own storefront or an agency's, in its branding.
 */
class HomeController extends Controller
{
    public function __invoke(CurrentStorefront $current, Settings $settings): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);

        $packages = $storefront->sellerPackages()->active()->ordered()->get();
        $compareSlug = $settings->string('savings.compare_package');
        $compare = $packages->firstWhere('slug', $compareSlug)
            ?? $packages->first(fn (SellerPackage $p): bool => $p->price_cents > 0);

        return Inertia::render('storefront/home', [
            'packages' => $packages->map->toPublicArray()->values(),
            'savings' => [
                'commission_rate' => $settings->float('savings.commission_rate'),
                'default_price' => (int) $settings->float('savings.default_price'),
                'package_name' => $compare?->name,
                'package_price_cents' => $compare?->price_cents,
            ],
            'partners' => $this->partners($storefront, $settings),
            'startUrl' => '/register',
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
