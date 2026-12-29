import { Link, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';

import { type FaqItem, FaqList } from '@/components/soldly/faq';
import { AudienceJourney } from '@/components/soldly/marketing/audiences';
import { HeroCarousel } from '@/components/soldly/marketing/hero-carousel';
import {
    AustralianRules,
    DemoBand,
    DesignsStrip,
    FinalCta,
    Founding,
    type FoundingOffer,
    IncomeCalculator,
    Integrations,
    Pains,
    PlatformMap,
    PortalsStrip,
    SectionTitle,
    SwitchSteps,
} from '@/components/soldly/marketing/home-sections';
import { BookCallLink } from '@/components/soldly/price-cards';
import { RecentlyAdded } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents } from '@/lib/money';
import { firstAgentPrice, gstSentence, plusGst, priceUnit, type PricingModel } from '@/lib/plan-pricing';
import { type SharedData } from '@/types';

export interface AgencyPlan {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    trial_days: number;
    max_offices: number | null;
    max_members: number | null;
    features: string[];
    highlighted: boolean;
    pricing_model?: PricingModel;
    included_agents?: number | null;
    extra_agent_monthly_cents?: number;
    extra_agent_yearly_cents?: number;
    price_on_application?: boolean;
    book_url?: string | null;
    ai_credits?: number;
}

interface PlatformHomeProps {
    plans: AgencyPlan[];
    faqs: FaqItem[];
    srePercent?: number;
    trialDays?: number;
    fromCents?: number | null;
    /** The founding-agency offer, when HQ has it on and places are left (Sprint 52.2). */
    founding?: FoundingOffer | null;
    /** Releases HQ leaves on the site (Sprint 36.2). */
    recent?: { id: number; title: string; body: string; date: string | null }[];
    /** Sprint 69.3: what the visitor journey shows solo agents and private sellers. */
    soloFromCents?: number;
    sellerFromCents?: number | null;
    sellersOpen?: boolean;
    siteBase?: string;
}

/**
 * The price on a plan card (Sprint 52.2: "Priced per agent"). An agency fee plus a price per agent shows the
 * per-agent price as the big number and the agency fee under it; every other plan shows its price as before.
 */
function PlanPrice({ plan, gstPercent }: { plan: AgencyPlan; gstPercent: number }) {
    const first = firstAgentPrice(plan);
    if (first) {
        // The agency fee and the first agent together (owner, 28 Dec 2026), the same as /pricing.
        return (
            <>
                <p className="mt-6">
                    <span className="font-display text-5xl font-extrabold tracking-tight">{formatCents(first.monthly)}</span>
                    <span className="text-brand-muted"> a month{plusGst(gstPercent)}</span>
                </p>
                <p className="font-semibold">Includes your first agent</p>
                <p className="text-brand-muted">Extra agents {formatCents(first.extraMonthly)} each a month</p>
                <p className="text-brand-muted mt-1">
                    Yearly: {formatCents(first.yearly)}, plus {formatCents(first.extraYearly)} per extra agent{plusGst(gstPercent)}
                </p>
            </>
        );
    }

    return (
        <>
            <p className="mt-6">
                <span className="font-display text-5xl font-extrabold tracking-tight">{formatCents(plan.monthly_price_cents)}</span>
                <span className="font-semibold">{plusGst(gstPercent)}</span>
                <span className="text-brand-muted"> {priceUnit(plan, 'month', formatCents)}</span>
            </p>
            <p className="text-brand-muted text-sm">
                or {formatCents(plan.yearly_price_cents)}
                {plusGst(gstPercent)} a year
            </p>
        </>
    );
}

function Plans({ plans, srePercent, trialDays }: { plans: AgencyPlan[]; srePercent: number; trialDays: number }) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0; // plan prices are before GST (Sprint 38.4)

    return (
        <section id="pricing" aria-labelledby="pricing-title" className="scroll-mt-6 py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="pricing-title">Simple pricing that grows with your agency.</SectionTitle>
                <p className="text-brand-muted mt-5 max-w-2xl text-lg">
                    Every plan includes your first agent. Try any plan free for {trialDays} days, with no card needed and no lock-in contract.{' '}
                    {gstPercent > 0 ? 'Prices exclude GST.' : gstSentence(gstPercent)}
                </p>
                <p className="text-brand-green mt-8 font-semibold">Pay yearly and get 12 months for the price of 10.</p>
                <div className="border-brand-line mt-4 grid overflow-hidden rounded-2xl border bg-white md:grid-cols-3">
                    {plans.map((plan) => (
                        <div
                            key={plan.slug}
                            className={`border-brand-line flex flex-col border-b p-7 md:border-r md:border-b-0 md:last:border-r-0 ${plan.highlighted ? 'bg-[#f3f7f5] shadow-[inset_0_4px_0_var(--color-brand-green)]' : ''}`}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="font-display text-2xl font-bold">{plan.name}</h3>
                                {plan.highlighted && (
                                    <span className="bg-brand-mint text-brand-green rounded-full px-3 py-1 text-xs font-semibold">Recommended</span>
                                )}
                            </div>
                            <p className="text-brand-muted mt-1">{plan.summary}</p>
                            {plan.price_on_application ? (
                                <p className="font-display mt-6 text-3xl font-extrabold tracking-tight">Price on application</p>
                            ) : (
                                <PlanPrice plan={plan} gstPercent={gstPercent} />
                            )}
                            {srePercent > 0 && plan.monthly_price_cents > 0 && !plan.price_on_application && (
                                <p className="text-brand-green mt-1 text-sm font-medium">
                                    {formatCents(Math.round((plan.monthly_price_cents * (100 - srePercent)) / 100))}/month for socialrealestate.ai
                                    members
                                </p>
                            )}
                            {(plan.ai_credits ?? 0) > 0 && (
                                <p className="text-brand-green mt-2 text-sm font-semibold">
                                    {(plan.ai_credits ?? 0).toLocaleString('en-AU')} AI credits a month, shared by the agency
                                </p>
                            )}
                            <ul className="mt-5 flex-1 space-y-2">
                                {plan.features.map((feature) => (
                                    <li key={feature} className="flex gap-2">
                                        <Check className="text-brand-green mt-1 size-4 shrink-0" aria-hidden="true" />
                                        <span>{feature}</span>
                                    </li>
                                ))}
                            </ul>
                            {plan.price_on_application ? (
                                <BookCallLink
                                    plan={plan}
                                    className="border-brand-ink mt-6 inline-flex min-h-12 items-center justify-center rounded-full border px-5 font-semibold"
                                />
                            ) : (
                                <Link
                                    href={`/agencies/join?plan=${plan.slug}`}
                                    aria-label={`Start my free trial of ${plan.name}`}
                                    className={`mt-6 inline-flex min-h-12 items-center justify-center rounded-full px-5 font-semibold ${plan.highlighted ? 'bg-brand-ink text-white' : 'border-brand-ink border'}`}
                                >
                                    Start my free trial
                                </Link>
                            )}
                        </div>
                    ))}
                </div>
                <p className="text-brand-muted mt-4 text-sm">
                    Portal fees may apply. Mix and match plans across your team; agency features, such as your own domain, follow the agency’s plan.
                </p>
                <Link href="/pricing" className="text-brand-green mt-3 inline-block font-semibold underline underline-offset-4">
                    Compare every plan in detail
                </Link>
            </div>
        </section>
    );
}

/** Soldly for agencies: the main site's home page (Sprint 52.2). */
export default function PlatformHome({
    plans,
    faqs,
    srePercent = 0,
    trialDays = 14,
    fromCents = null,
    founding = null,
    recent = [],
    soloFromCents = 6900,
    sellerFromCents = null,
    sellersOpen = false,
    siteBase = 'soldsolo.com.au',
}: PlatformHomeProps) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';

    return (
        <PlatformLayout
            tone="dark"
            title="Build your own agency. Say yes to every seller."
            description={`Offer sellers the option that suits them, from a private sale to full service, and earn at every level. List everywhere in one click and run your whole agency from one login.${fromCents ? ` Plans from ${formatCents(fromCents)} a month.` : ''}`}
        >
            <HeroCarousel name={name} trialDays={trialDays} />
            <AudienceJourney
                name={name}
                agencyPlan={plans.find((p) => !p.price_on_application) ?? null}
                soloFromCents={soloFromCents}
                sellerFromCents={sellerFromCents}
                siteBase={siteBase}
                sellersOpen={sellersOpen}
            />
            <PortalsStrip />
            <PlatformMap name={name} />
            <Pains name={name} />
            <DemoBand name={name} />
            <IncomeCalculator name={name} plans={plans} />
            <Integrations name={name} />
            <DesignsStrip />
            <AustralianRules name={name} />
            <SwitchSteps name={name} />
            <Plans plans={plans} srePercent={srePercent} trialDays={trialDays} />
            {founding && <Founding offer={founding} />}
            {faqs.length > 0 && (
                <section aria-labelledby="questions-title" className="mx-auto grid max-w-6xl gap-10 px-4 py-20 sm:px-6 lg:grid-cols-[.8fr_1.2fr]">
                    <div>
                        <SectionTitle id="questions-title">Questions agencies ask</SectionTitle>
                        <p className="text-brand-muted mt-4 text-lg">
                            Short answers. More in the{' '}
                            <Link href="/help" className="text-brand-green underline">
                                help centre
                            </Link>
                            .
                        </p>
                    </div>
                    <FaqList items={faqs} />
                </section>
            )}
            <RecentlyAdded items={recent} />
            <FinalCta name={name} trialDays={trialDays} />
        </PlatformLayout>
    );
}
