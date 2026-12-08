<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin: agency plans, seller packages and the savings calculator settings.
 * Every change is written to the audit trail by the models and the settings service.
 */
class PricingController extends Controller
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('admin/pricing', [
            'plans' => AgencyPlan::query()->ordered()->get()->map(fn (AgencyPlan $plan): array => [
                'id' => $plan->id,
                'active' => $plan->active,
                ...$plan->toPublicArray(),
            ]),
            'packages' => SellerPackage::query()->whereNull('storefront_id')->ordered()->get()->map(fn (SellerPackage $package): array => [
                'id' => $package->id,
                'active' => $package->active,
                ...$package->toPublicArray(),
            ]),
            'savings' => [
                'commission_rate' => $settings->float('savings.commission_rate'),
                'compare_package' => $settings->string('savings.compare_package'),
            ],
        ]);
    }

    public function updatePlan(Request $request, AgencyPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'max:200'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'yearly_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_offices' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'max_members' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'features' => ['required', 'array', 'min:1', 'max:12'],
            'features.*' => ['required', 'string', 'max:120'],
            'highlighted' => ['boolean'],
            'active' => ['boolean'],
        ]);

        $plan->update([
            'name' => $data['name'],
            'summary' => $data['summary'],
            'monthly_price_cents' => $this->cents($data['monthly_price']),
            'yearly_price_cents' => $this->cents($data['yearly_price']),
            'trial_days' => $data['trial_days'],
            'max_offices' => $data['max_offices'] ?? null,
            'max_members' => $data['max_members'] ?? null,
            'features' => array_values($data['features']),
            'highlighted' => $request->boolean('highlighted'),
            'active' => $request->boolean('active'),
        ]);

        return back()->with('status', 'plan-saved');
    }

    public function updatePackage(Request $request, SellerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'max:200'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'billing_note' => ['required', 'string', 'max:60'],
            'features' => ['required', 'array', 'min:1', 'max:12'],
            'features.*' => ['required', 'string', 'max:120'],
            'highlighted' => ['boolean'],
            'active' => ['boolean'],
        ]);

        $package->update([
            'name' => $data['name'],
            'summary' => $data['summary'],
            'price_cents' => $this->cents($data['price']),
            'billing_note' => $data['billing_note'],
            'features' => array_values($data['features']),
            'highlighted' => $request->boolean('highlighted'),
            'active' => $request->boolean('active'),
        ]);

        return back()->with('status', 'package-saved');
    }

    public function updateSavings(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'commission_percent' => ['required', 'numeric', 'min:0.5', 'max:6'],
            'compare_package' => ['required', 'string', Rule::exists('seller_packages', 'slug')],
        ]);

        $settings->set('savings.commission_rate', round((float) $data['commission_percent'] / 100, 5));
        $settings->set('savings.compare_package', $data['compare_package']);

        return back()->with('status', 'savings-saved');
    }

    private function cents(mixed $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }
}
