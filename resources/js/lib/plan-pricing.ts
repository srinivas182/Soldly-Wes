/**
 * What a website tier costs (Sprint 30.1). The same sums as App\Domain\Agency\Subscriptions\PlanPricing,
 * for the price calculators on the pricing and billing pages.
 */
export type PricingModel = 'flat' | 'per_agent' | 'per_agency';

export interface TierPricing {
    name: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    pricing_model?: PricingModel;
    included_agents?: number | null;
    extra_agent_monthly_cents?: number;
    extra_agent_yearly_cents?: number;
    sre_feed_monthly_cents?: number;
    sre_feed_yearly_cents?: number;
}

export interface QuoteLine {
    component: 'base' | 'extra_agent' | 'sre_feed';
    label: string;
    quantity: number;
    unit_cents: number;
    total_cents: number;
}

export interface Quote {
    lines: QuoteLine[];
    /** Before GST. */
    subtotal_cents: number;
    gst_cents: number;
    /** What is charged: the subtotal plus GST. */
    total_cents: number;
    agents: number;
}

/** The GST added to one price (Sprint 38.4): per line, as Stripe charges it. */
export const gstOn = (cents: number, gstPercent: number): number => Math.round((cents * gstPercent) / 100);

const agentsLabel = (n: number) => (n === 1 ? '1 agent' : `${n} agents`);

export function quote(plan: TierPricing, interval: 'month' | 'year', agents: number, sreFeed: boolean, gstPercent = 0): Quote {
    const n = Math.max(0, Math.floor(agents));
    const year = interval === 'year';
    const model = plan.pricing_model ?? 'flat';
    const base = year ? plan.yearly_price_cents : plan.monthly_price_cents;
    const line = (component: QuoteLine['component'], label: string, quantity: number, unit: number): QuoteLine => ({
        component,
        label,
        quantity,
        unit_cents: unit,
        total_cents: quantity * unit,
    });
    const lines: QuoteLine[] = [];

    if (model === 'per_agent') {
        lines.push(line('base', `${plan.name} website, per agent`, Math.max(1, n), base));
    } else if (model === 'per_agency' && plan.included_agents === 0) {
        lines.push(line('base', `${plan.name}: agency fee`, 1, base)); // Sprint 37.2: agency fee plus a price per agent
    } else if (model === 'per_agency' && plan.included_agents != null) {
        lines.push(line('base', `${plan.name} website, ${agentsLabel(plan.included_agents)} included`, 1, base));
    } else {
        lines.push(line('base', `${plan.name} website`, 1, base));
    }

    const extra = model === 'per_agency' && plan.included_agents != null ? Math.max(0, n - plan.included_agents) : 0;
    const extraCents = (year ? plan.extra_agent_yearly_cents : plan.extra_agent_monthly_cents) ?? 0;
    if (extra > 0 && extraCents > 0) {
        lines.push(line('extra_agent', plan.included_agents === 0 ? 'Agents' : 'Extra agents', extra, extraCents));
    }

    const sre = (year ? plan.sre_feed_yearly_cents : plan.sre_feed_monthly_cents) ?? 0;
    if (sreFeed && sre > 0) {
        lines.push(
            model === 'per_agent'
                ? line('sre_feed', 'socialrealestate.ai feed, per agent', Math.max(1, n), sre)
                : line('sre_feed', 'socialrealestate.ai feed', 1, sre),
        );
    }

    const subtotal = lines.reduce((sum, l) => sum + l.total_cents, 0);
    const gst = lines.reduce((sum, l) => sum + gstOn(l.unit_cents, gstPercent) * l.quantity, 0);

    return { lines, subtotal_cents: subtotal, gst_cents: gst, total_cents: subtotal + gst, agents: n };
}

/** A short line under a price: how the tier is charged. */
export function priceUnit(plan: TierPricing, interval: 'month' | 'year', format: (cents: number) => string): string {
    const period = interval === 'year' ? 'a year' : 'a month';
    const model = plan.pricing_model ?? 'flat';
    if (model === 'per_agent') {
        return `per agent ${period}`;
    }
    if (model === 'per_agency' && plan.included_agents != null) {
        const extra = (interval === 'year' ? plan.extra_agent_yearly_cents : plan.extra_agent_monthly_cents) ?? 0;
        if (plan.included_agents === 0) {
            return `${period} for the agency${extra > 0 ? `, plus ${format(extra)} per agent` : ''}`;
        }
        return `${period}, ${agentsLabel(plan.included_agents)} included${extra > 0 ? `, then ${format(extra)} per extra agent` : ''}`;
    }
    return period;
}

/**
 * The price with the first agent included (owner, 28 Dec 2026): for plans priced as an agency fee plus a price per agent,
 * the headline is the agency fee and one agent together, so the cards don't all show the same agency fee. Null for
 * other plans. The amounts charged don't change.
 */
export function firstAgentPrice(
    plan: TierPricing & { monthly_price_cents: number; yearly_price_cents: number },
): { monthly: number; yearly: number; extraMonthly: number; extraYearly: number } | null {
    const extraMonthly = plan.extra_agent_monthly_cents ?? 0;
    if (plan.pricing_model !== 'per_agency' || plan.included_agents !== 0 || extraMonthly <= 0) {
        return null;
    }
    const extraYearly = plan.extra_agent_yearly_cents ?? extraMonthly * 10;

    return { monthly: plan.monthly_price_cents + extraMonthly, yearly: plan.yearly_price_cents + extraYearly, extraMonthly, extraYearly };
}

/** " + GST" after a plan price, when Soldly adds GST on top (Sprint 38.4). */
export const plusGst = (gstPercent: number): string => (gstPercent > 0 ? ' + GST' : '');

/** One line for the pricing pages: whether prices include GST, and the rate added. */
export const gstSentence = (gstPercent: number): string =>
    gstPercent > 0 ? `Prices are before GST; GST of ${gstPercent}% is added when you pay.` : 'No GST is added.';
