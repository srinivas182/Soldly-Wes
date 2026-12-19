<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Billing\Models\OrderItem;
use App\Domain\Billing\RefundPolicy;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\PackageRules;
use App\Domain\Marketing\PackageServices;
use App\Domain\Marketing\PackageStarters;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\PackageTemplates;
use App\Http\Controllers\Agency\Concerns\AgencyStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's own seller packages and add-ons, shown on its storefront instead of SoldSolo's,
 * plus the seller sign-up link and QR code.
 */
class PackageController extends Controller
{
    use AgencyStorefront;

    public function index(): Response
    {
        $storefront = $this->storefront();
        $packages = $storefront->ownPackages()->ordered()->get();
        $templates = SellerPackage::query()->whereNull('storefront_id')->active()->where('audience', 'sale')->where('slug', '!=', ContractBundles::SLUG)->pluck('slug'); // SoldSolo's own (Sprint 17.1)

        return Inertia::render('areas/agency/packages', [
            'packages' => $packages->map(fn (SellerPackage $p) => ['id' => $p->id, 'active' => $p->active, 'sort_order' => $p->sort_order, ...$p->toPublicArray()])->values(),
            // Sprint 30.2: the private-selling switch and where packages publish. Prices are the agency's own (15C.1).
            'privateSelling' => (bool) $storefront->agency?->private_selling_enabled,
            'channels' => PackageRules::CHANNELS,
            // Sprint 15C.2: service levels and the jobs an agent can do.
            'levels' => PackageServices::LEVELS,
            'jobs' => array_map(fn (array $j) => $j[0], PackageServices::JOBS),
            'missingTemplates' => $templates->diff($packages->pluck('slug'))->count(),
            'signupUrl' => $storefront->url('/register'),
            'refundPolicy' => $storefront->refund_policy,
            'refundPolicies' => RefundPolicy::POLICIES,
            'storefrontUrl' => $storefront->url(),
            // Sprint 15C.5: what sold this month, per package (paid orders to the agency).
            'sales' => $this->salesThisMonth(array_values(array_map('intval', $packages->pluck('id')->all()))),
            'starters' => collect(PackageStarters::all())->map(fn (array $p, string $level) => ['level' => $level, 'name' => $p['name'], 'level_label' => PackageServices::LEVELS[$level]])->values(),
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{count: int, cents: int}>
     */
    private function salesThisMonth(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $from = now('Australia/Sydney')->startOfMonth()->utc();
        $rows = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.seller_package_id', $ids)->where('orders.kind', 'seller_package')
            ->whereIn('orders.status', ['paid', 'partly_refunded'])->where('orders.paid_at', '>=', $from)
            ->groupBy('order_items.seller_package_id')
            ->selectRaw('order_items.seller_package_id as id, count(distinct orders.id) as n, sum(order_items.total_cents) as c')->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->getAttribute('id')] = ['count' => (int) $row->getAttribute('n'), 'cents' => (int) $row->getAttribute('c')];
        }

        return $out;
    }

    /**
     * Sprint 15C.5: the card exactly as sellers will see it, from the form as it is now (nothing saved).
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['website']);
        $package = new SellerPackage([...$data, 'storefront_id' => $this->storefront()->id, 'slug' => 'preview']);

        return response()->json(['package' => $package->toPublicArray()]);
    }

    /** Sprint 15C.5: add one of the three ready-made packages, hidden until the agency checks it. */
    public function starter(Request $request, AuditLogger $audit): RedirectResponse
    {
        $level = $request->validate(['level' => ['required', Rule::in(array_keys(PackageStarters::all()))]])['level'];
        $package = $this->createWithSlug([...PackageStarters::all()[$level], 'active' => false, 'sort_order' => 50]);
        $audit->log('package.created', $package, [], ['name' => $package->name, 'starter' => $level], $this->actor($request));

        return back()->with('status', 'starter-added')->with('flash_id', $package->id);
    }

    /** Sprint 15C.5: a hidden copy to change. */
    public function duplicate(Request $request, int $package, AuditLogger $audit): RedirectResponse
    {
        $model = $this->storefront()->ownPackages()->findOrFail($package);
        $copy = $this->createWithSlug([...$model->only($model->getFillable()), 'name' => Str::limit($model->name.' (copy)', 60, ''), 'active' => false, 'highlighted' => false]);
        $audit->log('package.created', $copy, [], ['name' => $copy->name, 'copied_from' => $model->id], $this->actor($request));

        return back()->with('status', 'package-duplicated')->with('flash_id', $copy->id);
    }

    /** Sprint 15C.5: the order packages show in, from the agency's list (Move up and Move down). */
    public function order(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']])['ids'];
        $own = $this->storefront()->ownPackages()->whereIn('id', $ids)->pluck('id')->all();
        foreach (array_values(array_filter($ids, fn ($id) => in_array((int) $id, $own, true))) as $i => $id) {
            SellerPackage::query()->whereKey((int) $id)->update(['sort_order' => ($i + 1) * 10]);
        }

        return back();
    }

    /** @param  array<string, mixed>  $attributes */
    private function createWithSlug(array $attributes): SellerPackage
    {
        $storefront = $this->storefront();
        $base = Str::limit(Str::slug((string) $attributes['name']), 36, '') ?: 'package';
        $slug = $base;
        for ($n = 2; $storefront->ownPackages()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $storefront->ownPackages()->create([...$attributes, 'slug' => $slug, 'storefront_id' => $storefront->id]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $package = $this->createWithSlug($this->validated($request, ['website']));
        $audit->log('package.created', $package, [], ['name' => $package->name, 'price_cents' => $package->price_cents], $this->actor($request));

        return back()->with('status', 'package-saved');
    }

    public function update(Request $request, int $package, AuditLogger $audit): RedirectResponse
    {
        $model = $this->storefront()->ownPackages()->findOrFail($package);
        $data = $this->validated($request, $model->channels ?? []);
        $old = $model->only(['name', 'price_cents', 'active']);
        $model->update($data);
        $audit->log('package.updated', $model, $old, $model->only(['name', 'price_cents', 'active']), $this->actor($request));

        return back()->with('status', 'package-saved');
    }

    public function destroy(Request $request, int $package, AuditLogger $audit): RedirectResponse
    {
        $model = $this->storefront()->ownPackages()->findOrFail($package);

        // Packages sellers have bought stay on record (invoices refer to them); they are hidden instead.
        if (OrderItem::query()->where('seller_package_id', $model->id)->exists()) {
            $model->update(['active' => false]);
        } else {
            $model->delete();
        }
        $audit->log('package.removed', $model, ['name' => $model->name], [], $this->actor($request));

        return back()->with('status', 'package-removed');
    }

    /** Offer private-selling packages on the agency's website, or stop (Sprint 30.2). */
    public function privateSelling(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['private_selling_enabled' => ['required', 'boolean']]);
        $agency = $this->storefront()->agency;
        abort_if($agency === null, 404);
        $on = (bool) $data['private_selling_enabled'];
        if ($agency->private_selling_enabled !== $on) {
            $agency->forceFill(['private_selling_enabled' => $on])->save();
            $audit->log($on ? 'agency.private_selling_on' : 'agency.private_selling_off', $agency, [], [], $this->actor($request));
        }

        return back()->with('status', $on ? 'private-selling-on' : 'private-selling-off');
    }

    public function refundPolicy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $storefront = $this->storefront();
        $data = $request->validate(['refund_policy' => ['required', Rule::in(array_keys(RefundPolicy::POLICIES))]]);
        $old = $storefront->refund_policy;
        $storefront->update($data);
        $audit->log('storefront.refund_policy_changed', $storefront, ['refund_policy' => $old], $data, $this->actor($request));

        return back()->with('status', 'refund-policy-saved');
    }

    public function copyTemplates(Request $request, PackageTemplates $templates, AuditLogger $audit): RedirectResponse
    {
        $storefront = $this->storefront();
        $added = $templates->copyTo($storefront);
        $audit->log('package.templates_copied', $storefront, [], ['added' => $added], $this->actor($request));

        return back()->with('status', 'templates-copied');
    }

    /**
     * Sprint 15C.4: the fee on sale, only when the form sends it. Add-ons never carry one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function successFee(array $data, bool $isAddon): array
    {
        if (! array_key_exists('success_fee_kind', $data)) {
            return [];
        }
        $kind = $isAddon ? null : ($data['success_fee_kind'] ?? null);
        $cents = fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) round((float) $v * 100);

        return [
            'success_fee_kind' => $kind,
            'success_fee_cents' => $kind === 'fixed' ? $cents($data['success_fee'] ?? null) : null,
            'success_fee_percent' => $kind === 'percent' ? round((float) $data['success_fee_percent'], 2) : null,
            'success_fee_cap_cents' => $kind === 'percent' ? $cents($data['success_fee_cap'] ?? null) : null,
        ];
    }

    /**
     * Sprint 15C.2: the service level and jobs, only when the form sends them (older forms and the
     * API keep what the package has). "You sell it" and add-ons have no jobs; "Agent sells it" has all.
     *
     * @param  array<string, mixed>  $data
     * @return array{service_level?: string, agent_jobs?: list<string>|null}
     */
    private function service(array $data, bool $isAddon): array
    {
        if (! array_key_exists('service_level', $data)) {
            return [];
        }
        $level = (string) $data['service_level'];

        return [
            'service_level' => $level,
            'agent_jobs' => $isAddon || $level !== 'assisted' ? null : PackageServices::clean((array) ($data['agent_jobs'] ?? [])),
        ];
    }

    /**
     * @param  list<string>  $channels  where the package publishes when the form doesn't say
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $channels): array
    {
        // Blank lines in "what's included" are ignored.
        $request->merge(['features' => array_values(array_filter((array) $request->input('features', []), fn ($f) => is_string($f) && trim($f) !== ''))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'max:200'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'is_addon' => ['boolean'],
            'billing_note' => ['required', 'string', 'max:60'],
            'features' => ['present', 'array', 'max:12'], // optional since 15C.5: the jobs and settings write lines too
            'features.*' => ['required', 'string', 'max:120'],
            'highlighted' => ['boolean'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'channels' => ['sometimes', 'array', 'max:4'],
            'channels.*' => ['string', Rule::in(array_keys(PackageRules::CHANNELS))],
            // Sprint 15C.2: who does the work, and which jobs an agent-assisted package includes.
            'service_level' => ['sometimes', Rule::in(array_keys(PackageServices::LEVELS))],
            'agent_jobs' => ['sometimes', 'array', 'max:'.count(PackageServices::JOBS)],
            'agent_jobs.*' => ['string', Rule::in(array_keys(PackageServices::JOBS))],
            // Sprint 15C.4: an optional fee when the home sells (GST included, like the price).
            'success_fee_kind' => ['sometimes', 'nullable', Rule::in(['fixed', 'percent'])],
            'success_fee' => ['nullable', 'required_if:success_fee_kind,fixed', 'numeric', 'min:0', 'max:1000000'],
            'success_fee_percent' => ['nullable', 'required_if:success_fee_kind,percent', 'numeric', 'min:0.01', 'max:10'],
            'success_fee_cap' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $rules = app(PackageRules::class);
        $isAddon = (bool) ($data['is_addon'] ?? false);
        $channels = $isAddon ? null : $rules->clean(array_key_exists('channels', $data) ? (array) $data['channels'] : $channels);

        return [
            'name' => $data['name'],
            'summary' => $data['summary'],
            'price_cents' => (int) round((float) $data['price'] * 100),
            'is_addon' => (bool) ($data['is_addon'] ?? false),
            'billing_note' => $data['billing_note'],
            'features' => array_values(array_filter(array_map('trim', $data['features']), fn (string $f) => $f !== '')),
            'highlighted' => (bool) ($data['highlighted'] ?? false) && ! ($data['is_addon'] ?? false),
            'active' => (bool) ($data['active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 50),
            'channels' => $channels,
            ...$this->service($data, $isAddon),
            ...$this->successFee($data, $isAddon),
        ];
    }
}
