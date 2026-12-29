<?php

namespace App\Domain\Marketing\Models;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A subscription plan an agency buys to run its own branded private-sale service.
 * Every plan includes unlimited sellers. Checkout and trials are added in Sprint 2.
 *
 * @property string $audience agency or solo (Sprint 69.1)
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property int $monthly_price_cents GST inclusive
 * @property int $yearly_price_cents GST inclusive
 * @property int $trial_days
 * @property int|null $max_offices null means unlimited
 * @property int|null $max_members null means unlimited
 * @property list<string> $features
 * @property bool $highlighted
 * @property int $sort_order
 * @property bool $active
 * @property bool $price_on_application shows "Book a call" instead of a price; never bought online (Sprint 35.7)
 * @property string $pricing_model flat, per_agent or per_agency (Sprint 30.1)
 * @property int|null $included_agents agents included in a per-agency price
 * @property int $extra_agent_monthly_cents
 * @property int $extra_agent_yearly_cents
 * @property int $sre_feed_monthly_cents per agent on a per-agent plan, otherwise per agency
 * @property int $sre_feed_yearly_cents
 * @property array<string, array{id: string, cents: int}>|null $stripe_component_prices
 * @property int|null $page_limit website pages included; null is unlimited (Sprint 30.7)
 * @property int $free_launches free launches through Soldly's portal accounts each month (Sprint 31.1)
 * @property int|null $ai_allowance AI uses for website pages a month; null is the default
 * @property list<string>|null $allowed_templates template keys this tier can use; null is all
 */
class AgencyPlan extends Model
{
    use Auditable;

    protected $fillable = [
        'slug', 'name', 'summary', 'monthly_price_cents', 'yearly_price_cents', 'trial_days', 'price_on_application',
        'max_offices', 'max_members', 'features', 'highlighted', 'sort_order', 'active',
        'pricing_model', 'included_agents', 'extra_agent_monthly_cents', 'extra_agent_yearly_cents',
        'sre_feed_monthly_cents', 'sre_feed_yearly_cents', 'page_limit', 'ai_allowance', 'allowed_templates', 'free_launches', 'audience',
    ];

    public const FLAT = 'flat';

    public const PER_AGENT = 'per_agent';

    public const PER_AGENCY = 'per_agency';

    public const MODELS = [self::FLAT, self::PER_AGENT, self::PER_AGENCY];

    /** Who a plan is for (Sprint 69.1): agencies, or licensed agents who trade on their own. */
    public const FOR_AGENCIES = 'agency';

    public const FOR_SOLO = 'solo';

    /** @var array<string, mixed> */
    protected $attributes = ['audience' => self::FOR_AGENCIES, 'pricing_model' => self::FLAT, 'extra_agent_monthly_cents' => 0, 'extra_agent_yearly_cents' => 0, 'sre_feed_monthly_cents' => 0, 'sre_feed_yearly_cents' => 0];

    protected function casts(): array
    {
        return [
            'monthly_price_cents' => 'integer',
            'yearly_price_cents' => 'integer',
            'trial_days' => 'integer',
            'max_offices' => 'integer',
            'max_members' => 'integer',
            'features' => 'array',
            'highlighted' => 'boolean', 'price_on_application' => 'boolean',
            'sort_order' => 'integer',
            'active' => 'boolean',
            'included_agents' => 'integer',
            'extra_agent_monthly_cents' => 'integer',
            'extra_agent_yearly_cents' => 'integer',
            'sre_feed_monthly_cents' => 'integer',
            'sre_feed_yearly_cents' => 'integer',
            'stripe_component_prices' => 'array',
            'page_limit' => 'integer',
            'ai_allowance' => 'integer',
            'free_launches' => 'integer',
            'allowed_templates' => 'array',
        ];
    }

    /**
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * Plans for agencies (Sprint 69.1): every public agency list, sign-up and Billing uses this.
     *
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeForAgencies(Builder $query): void
    {
        $query->where('audience', self::FOR_AGENCIES);
    }

    /**
     * Plans for solo agents (Sprint 69.1).
     *
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeForSolo(Builder $query): void
    {
        $query->where('audience', self::FOR_SOLO);
    }

    public function isSolo(): bool
    {
        return $this->audience === self::FOR_SOLO;
    }

    /**
     * Plans that can be chosen at sign-up or in Billing: not priced on application (Sprint 35.7).
     *
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopePurchasable(Builder $query): void
    {
        $query->where('active', true)->where('price_on_application', false);
    }

    /**
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('monthly_price_cents');
    }

    /**
     * @return array{slug: string, name: string, summary: string, monthly_price_cents: int, yearly_price_cents: int, trial_days: int, max_offices: int|null, max_members: int|null, features: list<string>, highlighted: bool, pricing_model: string, included_agents: int|null, extra_agent_monthly_cents: int, extra_agent_yearly_cents: int, sre_feed_monthly_cents: int, sre_feed_yearly_cents: int, page_limit: int|null, price_on_application: bool, book_url: string|null, ai_credits: int, audience: string}
     */
    public function toPublicArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->summary,
            'monthly_price_cents' => $this->monthly_price_cents,
            'yearly_price_cents' => $this->yearly_price_cents,
            'trial_days' => $this->trial_days,
            'max_offices' => $this->max_offices,
            'max_members' => $this->max_members,
            // A tool HQ switched off for this plan is not promised on the price card (tester report, 19 Dec 2026).
            'features' => AgentTools::cardFeatures((string) $this->slug, (array) $this->features),
            'highlighted' => $this->highlighted,
            'pricing_model' => $this->pricing_model,
            'included_agents' => $this->included_agents,
            'extra_agent_monthly_cents' => $this->extra_agent_monthly_cents,
            'extra_agent_yearly_cents' => $this->extra_agent_yearly_cents,
            'sre_feed_monthly_cents' => $this->sre_feed_monthly_cents,
            'sre_feed_yearly_cents' => $this->sre_feed_yearly_cents,
            'page_limit' => $this->page_limit,
            'price_on_application' => (bool) $this->price_on_application,
            // Public pages book with Soldly; the MCS calendar is only for the back office (owner, 14 Dec 2026; Sprint 39.4).
            'book_url' => $this->price_on_application ? '/demo?plan='.$this->slug : null,
            'ai_credits' => app(AiCredits::class)->includedByPlan()[$this->slug] ?? 0, // Sprint 39.4
            'audience' => (string) ($this->audience ?? self::FOR_AGENCIES), // Sprint 69.1
        ];
    }
}
