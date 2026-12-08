<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodeAdmin;
use App\Domain\Marketing\Models\SellerPackage;
use App\Http\Controllers\Agency\Concerns\AgencyStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Promo codes for the agency's own packages. */
class PromoCodeController extends Controller
{
    use AgencyStorefront;

    public function __construct(private readonly PromoCodeAdmin $admin) {}

    public function index(): Response
    {
        $storefront = $this->storefront();

        return Inertia::render('areas/agency/promo-codes', [
            'codes' => PromoCode::query()->where('storefront_id', $storefront->id)->latest()->get()->map->toAdminArray()->values(),
            'packages' => $storefront->ownPackages()->ordered()->get()->map(fn (SellerPackage $p) => ['slug' => $p->slug, 'name' => $p->name])->values(),
            'area' => 'agency',
            'base' => '/agency/promo-codes',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->admin->create($request, $this->storefront(), $this->actor($request));

        return back()->with('status', 'promo-created');
    }

    public function update(Request $request, int $code): RedirectResponse
    {
        $promo = PromoCode::query()->where('storefront_id', $this->storefront()->id)->findOrFail($code);
        $this->admin->setActive($promo, $request->boolean('active'), $this->actor($request));

        return back();
    }
}
