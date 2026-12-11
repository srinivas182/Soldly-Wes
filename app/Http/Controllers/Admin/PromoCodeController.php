<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodeAdmin;
use App\Domain\Marketing\Models\SellerPackage;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Promo codes for SoldSolo's own storefront. */
class PromoCodeController extends Controller
{
    public function __construct(private readonly PromoCodeAdmin $admin) {}

    public function index(): Response
    {
        return Inertia::render('areas/agency/promo-codes', [
            'codes' => PromoCode::query()->whereNull('storefront_id')->latest()->get()->map->toAdminArray()->values(),
            'packages' => SellerPackage::query()->whereNull('storefront_id')->ordered()->get()->map(fn (SellerPackage $p) => ['slug' => $p->slug, 'name' => $p->name])->values(),
            'area' => 'admin',
            'base' => '/admin/promo-codes',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->admin->create($request, null, $this->actor($request));

        return back()->with('status', 'promo-created');
    }

    public function update(Request $request, int $code): RedirectResponse
    {
        $promo = PromoCode::query()->whereNull('storefront_id')->findOrFail($code);
        $this->admin->setActive($promo, $request->boolean('active'), $this->actor($request));

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
