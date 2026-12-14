<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The main site's ways to sell, websites for agents, pricing and joining (Sprint 29.7). Prices come
 * from the admin area, never from code: Soldly's own packages on SoldSolo Homes, agency plans, and
 * the Get Help tasks agents do for private sellers.
 */
class SellPagesController extends Controller
{
    public function __construct(private readonly Seo $seo) {}

    /** The three ways to sell, side by side. */
    public function sell(): Response
    {
        $this->seo->set([
            'title' => 'Three ways to sell your home',
            'description' => 'Sell it yourself, sell with an agent\'s help, or sell with an agent. Compare what you do, what it costs and who each suits.',
            'indexable' => true, 'canonical' => '/sell',
        ]);

        return Inertia::render('platform/sell', ['privateFrom' => $this->cheapest(), 'houseUrl' => $this->houseUrl()]);
    }

    public function privately(): Response
    {
        $this->seo->set([
            'title' => 'Sell your home yourself',
            'description' => 'Fixed-price packages to sell privately: listing on realestate.com.au and Domain, open homes, offers and paperwork, step by step.',
            'indexable' => true, 'canonical' => '/sell/privately',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'privately', 'packages' => $this->packages(), 'tasks' => [], 'houseUrl' => $this->houseUrl()]);
    }

    /** Rent out privately (Sprint 30.8): packages for private landlords, listed until leased. */
    public function rentPrivately(): Response
    {
        $this->seo->set([
            'title' => 'Rent out your property privately',
            'description' => 'List your rental on realestate.com.au, Domain and '.Brand::name().' until it is leased, with online applications and tenant selection in one place.',
            'indexable' => true, 'canonical' => '/rent-out-privately',
        ]);
        $packages = SellerPackage::query()->active()->forLandlords()->whereNull('storefront_id')->ordered()->get();

        return Inertia::render('platform/rent-privately', [
            'packages' => array_values($packages->map->toPublicArray()->all()),
        ]);
    }

    public function assisted(): Response
    {
        $this->seo->set([
            'title' => 'Sell with an agent\'s help',
            'description' => 'Sell privately and book a local agent only for the parts you want: a price review, open homes, negotiating or paperwork.',
            'indexable' => true, 'canonical' => '/sell/agent-assisted',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'assisted', 'packages' => $this->packages(), 'tasks' => $this->tasks(), 'houseUrl' => $this->houseUrl()]);
    }

    public function withAgent(): Response
    {
        $this->seo->set([
            'title' => 'Sell with a local agent',
            'description' => 'Compare local agents and ask up to three for a free appraisal, or let us match you with agents who cover your suburb.',
            'indexable' => true, 'canonical' => '/sell/with-an-agent',
        ]);

        return Inertia::render('platform/sell-way', ['way' => 'agent', 'packages' => [], 'tasks' => [], 'houseUrl' => $this->houseUrl()]);
    }

    /** Websites for agents and agencies: the tiers arrive in Sprint 30; until then, register interest. */
    public function websites(): Response
    {
        $this->seo->set([
            'title' => 'Websites for agents and agencies',
            'description' => 'Your own real estate website, CRM and listing distribution on Soldly, without building or maintaining your own system.',
            'indexable' => true, 'canonical' => '/websites',
        ]);

        return Inertia::render('platform/websites', ['plans' => $this->plans()]);
    }

    public function pricing(): Response
    {
        $this->seo->set([
            'title' => 'Prices',
            'description' => 'Private-seller packages and agency plans in one place. Prices include GST.',
            'indexable' => true, 'canonical' => '/pricing',
        ]);

        return Inertia::render('platform/pricing', ['packages' => $this->packages(), 'plans' => $this->plans(), 'houseUrl' => $this->houseUrl()]);
    }

    /**
     * For agents thinking of going independent (Sprint 35.7): what they keep today against what
     * they would keep on a SoldSolo plan. Indicative, worked out from their own figures and our
     * plan prices; the figures are in the address so the result can be shared.
     */
    public function independent(): Response
    {
        $this->seo->set([
            'title' => 'Going independent? See what you would keep',
            'description' => 'Compare what you keep today with what you would keep running your own business on SoldSolo. Your figures, our prices, no sign-up.',
            'indexable' => true, 'canonical' => '/go-independent',
        ]);
        $plans = AgencyPlan::query()->active()->ordered()->get();

        return Inertia::render('platform/independent', [
            'plans' => $plans->where('price_on_application', false)->map(fn (AgencyPlan $p) => ['slug' => $p->slug, 'name' => $p->name, 'monthly_price_cents' => $p->monthly_price_cents])->values(),
            'bespoke' => $plans->firstWhere('price_on_application', true)?->toPublicArray(),
        ]);
    }

    /** "I want to…": sends each person to the right sign-up. */
    public function join(): Response
    {
        $this->seo->set(['title' => 'Join', 'description' => 'Sell your home, buy or rent, or join as an agent or agency.', 'indexable' => true, 'canonical' => '/join']);

        return Inertia::render('platform/start', ['houseUrl' => $this->houseUrl()]);
    }

    private function house(): ?Storefront
    {
        return Storefront::query()->where('is_house', true)->first();
    }

    private function houseUrl(): string
    {
        return rtrim($this->house()?->url() ?? (string) config('app.url'), '/');
    }

    /**
     * Soldly's own private-seller packages (SoldSolo Homes), as set in the admin area.
     *
     * @return Collection<int, SellerPackage>
     */
    private function packageModels(): Collection
    {
        $house = $this->house();

        return SellerPackage::query()->active()->packages()->ordered()
            ->where(fn (Builder $q) => $house !== null ? $q->whereNull('storefront_id')->orWhere('storefront_id', $house->id) : $q->whereNull('storefront_id'))
            ->get();
    }

    /** @return list<array<string, mixed>> */
    private function packages(): array
    {
        return array_values($this->packageModels()->map->toPublicArray()->all());
    }

    private function cheapest(): ?int
    {
        $cents = $this->packageModels()->where('price_cents', '>', 0)->min('price_cents');

        return is_numeric($cents) ? intdiv((int) $cents, 100) : null;
    }

    /** @return list<array<string, mixed>> */
    private function plans(): array
    {
        return array_values(AgencyPlan::query()->active()->ordered()->get()->map->toPublicArray()->all());
    }

    /**
     * What agents do for private sellers through Get Help (config/marketplace.php).
     *
     * @return list<array{key: string, label: string, help: string}>
     */
    private function tasks(): array
    {
        $tasks = [];
        foreach ((array) config('marketplace.tasks', []) as $key => $task) {
            if (is_array($task) && isset($task['label'], $task['help'])) {
                $tasks[] = ['key' => (string) $key, 'label' => (string) $task['label'], 'help' => (string) $task['help']];
            }
        }

        return $tasks;
    }
}
