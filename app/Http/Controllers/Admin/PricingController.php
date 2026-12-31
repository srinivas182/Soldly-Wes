<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Models\Order;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Compliance\Contracts\ContractOrder;
use App\Domain\Leads\AppraisalMatches;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\PackageRules;
use App\Domain\Marketing\Showcase\FoundingOffer;
use App\Domain\Marketing\Showcase\LiveDemo;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Site\Templates\SiteTemplate;
use App\Domain\Sre\SreCosts;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Sre\SreMembership;
use App\Domain\Syndication\Launches\PortalLaunch;
use App\Domain\Syndication\Launches\PortalLaunches;
use App\Domain\Voice\PrivateLines;
use App\Http\Controllers\Controller;
use App\Models\User;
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
                'ai_allowance' => $plan->ai_allowance,
                'free_launches' => $plan->free_launches, // Sprint 31.1
                'allowed_templates' => $plan->allowed_templates,
                ...$plan->toPublicArray(),
            ]),
            'packages' => SellerPackage::query()->whereNull('storefront_id')->ordered()->get()->map(fn (SellerPackage $package): array => [
                'id' => $package->id,
                'active' => $package->active,
                ...$package->toPublicArray(),
                'photo_enhancements' => $package->photo_enhancements, // Sprint 44.1
                'line_minutes_month' => $package->line_minutes_month, // Sprint 71.5
                'line_texts_month' => $package->line_texts_month,
            ]),
            'sre' => $this->sreReport($settings),
            'messaging' => [
                'allowance' => (array) $settings->get('messaging.allowance', []),
                'overage_cents' => (array) $settings->get('messaging.overage_cents', []),
                'seller_cap' => (int) $settings->get('messaging.seller_cap', 300),
            ],
            'proceeds' => [
                'discharge_fee_cents' => (array) $settings->get('proceeds.discharge_fee_cents', config('proceeds.discharge_fee_cents')),
                'conveyancing_cents' => (int) $settings->get('proceeds.conveyancing_cents', config('proceeds.conveyancing_cents')),
            ],
            'esign' => [
                'allowance' => (array) $settings->get('esign.allowance', []),
                'overage_cents' => (int) $settings->get('esign.overage_cents', 990),
            ],
            'id_checks' => [
                'allowance' => (array) $settings->get('id_checks.allowance', []),
                'overage_cents' => (int) $settings->get('id_checks.overage_cents', 250),
            ],
            'contracts' => [ // the contract bundle (Sprint 17.1)
                'partner_name' => $settings->string('contracts.partner_name'),
                'partner_email' => $settings->string('contracts.partner_email'),
                'prices_cents' => (array) $settings->get('contracts.prices_cents', []),
                'orders' => ContractOrder::query()->with('listing')->latest('id')->limit(20)->get()->map(fn (ContractOrder $c) => [
                    'id' => $c->id, 'address' => $c->listing?->displayAddress(), 'state' => $c->state, 'status' => $c->status, 'label' => $c->label(),
                    'due_at' => $c->due_at?->toIso8601String(), 'overdue' => $c->isOpen() && $c->due_at !== null && $c->due_at->isPast(),
                ])->values(),
            ],
            // Sprint 31.1: the launch fee for listings sent through Soldly's portal accounts.
            'srePackagesEnabled' => (bool) $settings->get('sre.packages_enabled', false), // Sprint 31.2
            'portalLaunches' => [
                'fee_cents' => app(PortalLaunches::class)->feeCents(),
                'recent' => PortalLaunch::query()->with('listing')->latest('id')->limit(30)->get()->map(fn (PortalLaunch $l) => [
                    'agency' => (string) Agency::query()->whereKey($l->agency_id)->value('name'),
                    'address' => $l->listing?->displayAddress() ?? 'Removed listing',
                    'status' => $l->status,
                    'amount_cents' => $l->amount_cents,
                    'at' => $l->created_at?->toIso8601String(),
                ])->values(),
            ],
            'channels' => PackageRules::CHANNELS,
            'templates' => SiteTemplate::query()->ordered()->get(['key', 'name'])->map(fn (SiteTemplate $t) => ['key' => $t->key, 'name' => $t->name])->values(),
            // Sprint 39.1: Soldly AI credits each plan includes, and the top-up pack.
            'aiCredits' => ['included' => app(AiCredits::class)->includedByPlan(), 'pack' => app(AiCredits::class)->pack(), 'report' => app(AiCredits::class)->report()],
            // Sprint 38.4: GST on top of Soldly's prices, and subscriptions still on older prices.
            'gst' => [
                'percent' => Gst::percent(),
                'registered' => (bool) config('soldly.legal.gst_registered', true),
                'old_prices' => app(AgencyBilling::class)->onOldPrices()->map(fn (AgencySubscription $s) => [
                    'agency' => $s->agency->name, 'plan' => $s->plan->name, 'next_bill' => $s->current_period_ends_at?->toIso8601String(),
                ])->values(),
            ],
            'founding' => app(FoundingOffer::class)->settings(), // Sprint 52.2
            'leadFee' => ['fee_cents' => app(AssistedLeadFees::class)->feeCents(), 'credit_days' => AssistedLeadFees::CREDIT_DAYS, // Sprint 70.1
                'max_agents' => app(AppraisalMatches::class)->maxChoices(), 'wait_hours' => round(app(AppraisalMatches::class)->waitMinutes() / 60, 1)], // Sprint 71.6
            'numberCosts' => (array) config('messaging.voice.costs_usd'), // Sprint 71.11
            'liveDemoUrl' => (string) $settings->get(LiveDemo::SETTING, ''), // Sprint 52.4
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
            'price_on_application' => ['boolean'], // Sprint 35.7
            // Website tiers (Sprint 30.1).
            'pricing_model' => ['nullable', Rule::in(AgencyPlan::MODELS)],
            'included_agents' => ['nullable', 'required_if:pricing_model,per_agency', 'integer', 'min:1', 'max:9999'],
            'extra_agent_monthly_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'extra_agent_yearly_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'sre_feed_monthly_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'sre_feed_yearly_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            // Pages, AI and templates by tier (Sprint 30.7).
            'page_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'ai_allowance' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'free_launches' => ['nullable', 'integer', 'min:0', 'max:1000'], // Sprint 31.1
            'allowed_templates' => ['nullable', 'array'],
            'allowed_templates.*' => ['string', 'max:40'],
        ], [
            'included_agents.required_if' => 'Say how many agents the agency price includes.',
        ]);

        // Website tier fields are only changed when the form sends them.
        $tier = [];
        if (isset($data['pricing_model'])) {
            $perAgency = $data['pricing_model'] === AgencyPlan::PER_AGENCY;
            $tier = [
                'pricing_model' => $data['pricing_model'],
                'included_agents' => $perAgency ? (int) $data['included_agents'] : null,
                'extra_agent_monthly_cents' => $perAgency ? $this->cents($data['extra_agent_monthly_price'] ?? 0) : 0,
                'extra_agent_yearly_cents' => $perAgency ? $this->cents($data['extra_agent_yearly_price'] ?? 0) : 0,
                'sre_feed_monthly_cents' => $this->cents($data['sre_feed_monthly_price'] ?? 0),
                'sre_feed_yearly_cents' => $this->cents($data['sre_feed_yearly_price'] ?? 0),
            ];
        }
        if ($request->has('page_limit')) {
            $tier['page_limit'] = $data['page_limit'] ?? null;
        }
        if ($request->has('free_launches')) {
            $tier['free_launches'] = (int) ($data['free_launches'] ?? 0);
        }
        if ($request->has('ai_allowance')) {
            $tier['ai_allowance'] = $data['ai_allowance'] ?? null;
        }
        if ($request->has('allowed_templates')) {
            $tier['allowed_templates'] = $data['allowed_templates'] === null ? null : array_values(array_unique((array) $data['allowed_templates']));
        }
        $plan->update([
            ...$tier,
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
            'price_on_application' => $request->boolean('price_on_application'),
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
            'channels' => ['sometimes', 'array', 'max:4'],
            'channels.*' => ['string', Rule::in(array_keys(PackageRules::CHANNELS))],
            'includes_sre' => ['sometimes', 'boolean'],
            'photo_enhancements' => ['sometimes', 'integer', 'min:0', 'max:200'], // Sprint 44.1
            'line_minutes_month' => ['sometimes', 'integer', 'min:0', 'max:2000'], // Sprint 71.5: the private number's monthly limit
            'line_texts_month' => ['sometimes', 'integer', 'min:0', 'max:5000'],
        ]);
        foreach (['line_minutes_month', 'line_texts_month'] as $limit) {
            // Packages set the month's limits; the top-up add-on what it adds (Sprint 71.11).
            if (array_key_exists($limit, $data) && (! $package->is_addon || $package->slug === PrivateLines::TOP_UP)) {
                $package->{$limit} = (int) $data[$limit];
            }
        }
        if (array_key_exists('photo_enhancements', $data) && ! $package->is_addon) {
            $package->photo_enhancements = (int) $data['photo_enhancements'];
        }

        if ($request->has('includes_sre') && ! $package->is_addon) { // SRE FlexSale included (Sprint 30.3)
            $package->includes_sre = $request->boolean('includes_sre');
        }
        if (array_key_exists('channels', $data) && ! $package->is_addon) {
            $package->channels = app(PackageRules::class)->clean((array) $data['channels']);
        }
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

    /** Switches the SRE package picker on once SRE's packages API is live (Sprint 31.2). */
    public function updateSrePackages(Request $request, Settings $settings): RedirectResponse
    {
        $settings->set('sre.packages_enabled', $request->boolean('enabled'));

        return back()->with('status', 'sre-packages-saved');
    }

    /** The launch fee for listings sent through Soldly's portal accounts (Sprint 31.1). */
    public function updatePortalLaunches(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['fee' => ['required', 'numeric', 'min:0', 'max:10000']]);
        $settings->set('portals.launch_fee_cents', $this->cents($data['fee']));

        return back()->with('status', 'launch-fee-saved');
    }

    /** What an agency pays HQ for an assisted seller lead; $0 keeps leads free and shared by three (Sprint 70.1). */
    public function updateLeadFee(Request $request, AssistedLeadFees $fees): RedirectResponse
    {
        $data = $request->validate(['fee' => ['required', 'numeric', 'min:0', 'max:5000'],
            // Sprint 71.6: how many agents an owner chooses, and how long they wait before choosing more.
            'max_agents' => ['sometimes', 'integer', 'between:3,5'], 'wait_hours' => ['sometimes', 'numeric', 'between:1,48']]);
        $user = $request->user();
        abort_if($user === null, 403);
        $fees->setFee($this->cents($data['fee']), $user);
        if (isset($data['max_agents'])) {
            app(Settings::class)->set(AppraisalMatches::MAX_SETTING, (int) $data['max_agents']);
        }
        if (isset($data['wait_hours'])) {
            app(Settings::class)->set(AppraisalMatches::WAIT_SETTING, (int) round((float) $data['wait_hours'] * 60));
        }

        return back()->with('status', 'lead-fee-saved');
    }

    /** Credits each plan includes a month, and the top-up pack (Sprint 39.1). */
    public function updateAiCredits(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'included' => ['required', 'array'], 'included.*' => ['required', 'integer', 'min:0', 'max:1000000'],
            'pack_credits' => ['required', 'integer', 'min:1', 'max:1000000'], 'pack_price' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);
        $plans = AgencyPlan::query()->pluck('slug')->all();
        $settings->set('ai_credits.included', array_map('intval', array_intersect_key($data['included'], array_flip($plans))));
        $settings->set('ai_credits.pack', ['credits' => (int) $data['pack_credits'], 'price_cents' => $this->cents($data['pack_price'])]);

        return back()->with('status', 'ai-credits-saved');
    }

    /** The GST rate added to Soldly's own prices (Sprint 38.4). Existing subscriptions move only when HQ says. */
    public function updateGst(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['gst_percent' => ['required', 'numeric', 'min:0', 'max:50']]);
        $settings->set(Gst::SETTING, round((float) $data['gst_percent'], 2));

        return back()->with('status', 'gst-saved');
    }

    /** Moves every subscription on older prices to the current prices plus GST, from its next bill (Sprint 38.4). */
    public function moveToGst(Request $request, AgencyBilling $billing): RedirectResponse
    {
        $by = $request->user();
        abort_unless($by instanceof User, 403);
        foreach ($billing->onOldPrices() as $subscription) {
            $billing->moveToCurrentPrices($subscription, $by);
        }

        return back()->with('status', 'gst-moved');
    }

    /** The founding-agency offer on the home page (Sprint 52.2): off until HQ switches it on. */
    public function updateFounding(Request $request, FoundingOffer $offer): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'places' => ['required', 'integer', 'min:1', 'max:100'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
        ]);
        $offer->save(['enabled' => (bool) $data['enabled'], 'places' => (int) $data['places'], 'months' => (int) $data['months']]);

        return back()->with('status', 'founding-saved');
    }

    /** The booking page every "Book a demo" opens, such as GoHighLevel or Calendly (Sprint 52.4). Empty: our own demo page. */
    public function updateLiveDemo(Request $request, LiveDemo $demo): RedirectResponse
    {
        $data = $request->validate(['url' => ['nullable', 'url', 'starts_with:https://', 'max:300']], ['url.starts_with' => 'Use the full https address of your booking page.']);
        $demo->save($data['url'] ?? null);

        return back()->with('status', 'live-demo-saved');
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

    public function updateMessaging(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'allowance' => ['required', 'array'],
            'allowance.*' => ['required', 'integer', 'min:0', 'max:1000000'],
            'overage_cents.sms' => ['required', 'integer', 'min:0', 'max:100'],
            'overage_cents.whatsapp' => ['required', 'integer', 'min:0', 'max:100'],
            'seller_cap' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);
        $plans = AgencyPlan::query()->pluck('slug')->all();
        $settings->set('messaging.allowance', array_map('intval', array_intersect_key($data['allowance'], array_flip($plans))));
        $settings->set('messaging.overage_cents', ['sms' => (int) $data['overage_cents']['sms'], 'whatsapp' => (int) $data['overage_cents']['whatsapp']]);
        $settings->set('messaging.seller_cap', (int) $data['seller_cap']);

        return back()->with('status', 'messaging-saved');
    }

    /** Buyer ID checks: included each month by plan, and the price of each check beyond that. */
    public function updateIdChecks(Request $request, Settings $settings): RedirectResponse
    {
        $this->saveMetered($request, $settings, 'id_checks');

        return back()->with('status', 'id-checks-saved');
    }

    /** Documents sent for signing: included each month by plan, and the price of each one beyond that. */
    public function updateEsign(Request $request, Settings $settings): RedirectResponse
    {
        $this->saveMetered($request, $settings, 'esign');

        return back()->with('status', 'esign-saved');
    }

    /** The net proceeds calculator's starting figures: discharge registration fees by state and a typical conveyancing fee. */
    public function updateProceeds(Request $request, Settings $settings): RedirectResponse
    {
        $states = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];
        $data = $request->validate([
            'discharge_fee_cents' => ['required', 'array'],
            'discharge_fee_cents.*' => ['nullable', 'integer', 'min:0', 'max:500000'],
            'conveyancing_cents' => ['required', 'integer', 'min:0', 'max:2000000'],
        ]);
        $fees = [];
        foreach ($states as $state) {
            $value = $data['discharge_fee_cents'][$state] ?? null;
            $fees[$state] = $value === null ? null : (int) $value;
        }
        $settings->set('proceeds.discharge_fee_cents', $fees);
        $settings->set('proceeds.conveyancing_cents', (int) $data['conveyancing_cents']);

        return back()->with('status', 'proceeds-saved');
    }

    public function updateContracts(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'partner_name' => ['required', 'string', 'max:120'],
            'partner_email' => ['nullable', 'email', 'max:190'],
            'prices_cents' => ['required', 'array'],
            'prices_cents.*' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
        $prices = [];
        foreach (array_keys((array) config('contracts.bundles')) as $state) {
            $prices[$state] = (int) ($data['prices_cents'][$state] ?? 0);
        }
        $settings->set('contracts.partner_name', trim((string) $data['partner_name']));
        $settings->set('contracts.partner_email', trim((string) ($data['partner_email'] ?? '')));
        $settings->set('contracts.prices_cents', $prices);

        return back()->with('status', 'contracts-saved');
    }

    /** A new private link for the partner, for an open contract job. */
    public function resendContract(ContractOrder $contract, ContractBundles $contracts): RedirectResponse
    {
        $contracts->resend($contract);

        return back()->with('status', 'contract-link-sent');
    }

    private function saveMetered(Request $request, Settings $settings, string $key): void
    {
        $data = $request->validate([
            'allowance' => ['required', 'array'],
            'allowance.*' => ['required', 'integer', 'min:0', 'max:100000'],
            'overage_cents' => ['required', 'integer', 'min:0', 'max:5000'],
        ]);
        $plans = AgencyPlan::query()->pluck('slug')->all();
        $settings->set($key.'.allowance', array_map('intval', array_intersect_key($data['allowance'], array_flip($plans))));
        $settings->set($key.'.overage_cents', (int) $data['overage_cents']);
    }

    public function updateSre(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'agency_discount_percent' => ['required', 'integer', 'min:0', 'max:90'],
            'seller_discount_percent' => ['required', 'integer', 'min:0', 'max:90'],
            'package_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'], // Sprint 31.4
            'referral_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], // Sprint 32.1, off by default
        ]);
        if ($request->has('referral_percent')) {
            $settings->set('sre.referral_percent', (float) ($data['referral_percent'] ?? 0));
        }
        if ($request->has('package_cost')) {
            $settings->set('sre.package_cost_cents', $this->cents($data['package_cost'] ?? 0));
        }
        $settings->set('sre.agency_discount_percent', (int) $data['agency_discount_percent']);
        $settings->set('sre.seller_discount_percent', (int) $data['seller_discount_percent']);

        // New agency percentage: move members' subscriptions to the new coupon.
        foreach (SreMembership::query()->whereNotNull('agency_id')->get() as $membership) {
            try {
                app(SreDiscounts::class)->syncAgency($membership);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'sre-saved');
    }

    /**
     * socialrealestate.ai members and what the member price has given away.
     *
     * @return array<string, mixed>
     */
    private function sreReport(Settings $settings): array
    {
        $memberships = SreMembership::query()->orderByDesc('id')->limit(200)->get();
        $agencies = Agency::query()->whereIn('id', $memberships->pluck('agency_id')->filter())->pluck('name', 'id');
        $users = User::query()->whereIn('id', $memberships->pluck('user_id')->filter())->pluck('name', 'id');

        return [
            'agency_discount_percent' => (int) $settings->get('sre.agency_discount_percent', 20),
            'seller_discount_percent' => (int) $settings->get('sre.seller_discount_percent', 15),
            'package_cost_cents' => app(SreCosts::class)->perPackageCents(), // Sprint 31.4
            'referral_percent' => (float) $settings->get('sre.referral_percent', 0), // Sprint 32.1
            'members' => $memberships->filter(fn (SreMembership $m) => $m->isMember())->count(),
            'linked' => $memberships->count(),
            'seller_discount_cents' => (int) Order::query()->sum('member_discount_cents'),
            'rows' => $memberships->map(fn (SreMembership $m) => [
                'id' => $m->id,
                'name' => $m->agency_id !== null ? (string) $agencies->get($m->agency_id) : (string) $users->get((int) $m->user_id),
                'kind' => $m->agency_id !== null ? 'Agency' : 'Private seller',
                'account' => $m->account_name ?? $m->account_id,
                'summary' => $m->summary(),
                'member' => $m->isMember(),
                'checked_at' => $m->checked_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function cents(mixed $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }
}
