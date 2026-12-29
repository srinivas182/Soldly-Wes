import { usePage } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';

import { ListedOn } from '@/components/soldly/listed-on';
import { type Audience, AudienceTabs } from '@/components/soldly/marketing/audiences';
import { PriceCalculator } from '@/components/soldly/price-calculator';
import { type AgencyPlanData, PackageCards, PlanCards, type SellerPackageData } from '@/components/soldly/price-cards';
import { formatCents } from '@/lib/money';
import PlatformLayout from '@/layouts/platform-layout';
import { gstSentence, plusGst } from '@/lib/plan-pricing';

interface ComparisonRow {
    area: string;
    title: string;
    ai: boolean;
    plans: Record<string, boolean>;
}

export interface SoloPlanData {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    features: string[];
    highlighted: boolean;
    ai_credits: number;
}

export interface PricingProps {
    plans: AgencyPlanData[];
    comparison: ComparisonRow[];
    trialDays?: number;
    /** Sprint 69.1: one tab for each audience. */
    audience?: Audience;
    soloPlans?: SoloPlanData[];
    sellerPackages?: SellerPackageData[];
    sellersOpen?: boolean;
    houseUrl?: string | null;
}

const HEADINGS: Record<Audience, { title: string; text: string }> = {
    agencies: { title: 'Simple pricing that grows with your agency.', text: '' },
    agents: {
        title: 'Plans for agents who work in their own name.',
        text: 'For licensed agents trading on their own. Your own website, contacts and listings, with no team or office costs.',
    },
    sellers: {
        title: 'Sell your home for one fixed price.',
        text: 'No commission. Choose a package and sell it yourself, or ask for a verified local agent to help.',
    },
};

/** Solo agent plans (Sprint 69.3): one person, so one price, with no agency fee. */
function SoloCards({ plans, trialDays }: { plans: SoloPlanData[]; trialDays: number }) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    return (
        <div className="grid gap-6 md:grid-cols-3">
            {plans.map((p) => (
                <article
                    key={p.slug}
                    className={`flex flex-col rounded-2xl border bg-white p-6 ${p.highlighted ? 'border-brand-ink shadow-[inset_0_4px_0_var(--color-brand-green)]' : 'border-brand-line'}`}
                >
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-xl font-bold">{p.name}</h2>
                        {p.highlighted && (
                            <span className="bg-brand-mint text-brand-green rounded-full px-3 py-1 text-xs font-semibold">Recommended</span>
                        )}
                    </div>
                    <p className="text-brand-muted mt-1">{p.summary}</p>
                    <p className="mt-5">
                        <span className="font-display text-4xl font-extrabold tracking-tight">{formatCents(p.monthly_price_cents)}</span>
                        <span className="text-brand-muted"> a month{plusGst(gstPercent)}</span>
                    </p>
                    <p className="text-brand-muted text-sm">
                        or {formatCents(p.yearly_price_cents)} a year{plusGst(gstPercent)}
                    </p>
                    <p className="text-brand-green mt-2 text-sm font-semibold">{p.ai_credits.toLocaleString('en-AU')} AI credits a month</p>
                    <ul className="mt-5 flex-1 space-y-2">
                        {p.features.map((f) => (
                            <li key={f} className="flex gap-2">
                                <Check className="text-brand-green mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{f}</span>
                            </li>
                        ))}
                    </ul>
                    <a
                        href={`/solo-agents/join?plan=${p.slug}`}
                        aria-label={`Start my free trial on ${p.name}`}
                        className={`mt-6 inline-flex min-h-12 items-center justify-center rounded-full px-5 font-semibold ${p.highlighted ? 'bg-brand-ink text-white' : 'border-brand-ink border'}`}
                    >
                        Start my free trial
                    </a>
                </article>
            ))}
            <p className="text-brand-muted text-sm md:col-span-3">
                Free for {trialDays} days, no card needed. You need a real estate licence that lets you trade in your own name; we check it when you
                join. Hiring? Move to an agency plan any time and keep your website, contacts and listings.
            </p>
        </div>
    );
}

/** Pricing for agencies and agents (Sprint 37.2): plans, a calculator and what each plan includes. */
export default function Pricing({
    plans,
    comparison,
    trialDays = 14,
    audience = 'agencies',
    soloPlans = [],
    sellerPackages = [],
    sellersOpen = false,
    houseUrl = null,
}: PricingProps) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    const priced = plans.filter((p) => !p.price_on_application);
    const areas = [...new Set(comparison.map((r) => r.area))];

    return (
        <PlatformLayout title={HEADINGS[audience].title.replace(/\.$/, '')}>
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <div className="mb-8">
                    <AudienceTabs current={audience} page="pricing" sellersOpen={sellersOpen} />
                </div>
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{HEADINGS[audience].title}</h1>
                {audience === 'agents' && (
                    <>
                        <p className="text-brand-muted mt-2 max-w-2xl">{HEADINGS.agents.text}</p>
                        <p className="text-brand-green mt-6 font-semibold">Pay yearly and get 12 months for the price of 10.</p>
                        <div className="mt-4">
                            <SoloCards plans={soloPlans} trialDays={trialDays} />
                        </div>
                    </>
                )}
                {audience === 'sellers' && (
                    <>
                        <p className="text-brand-muted mt-2 max-w-2xl">{HEADINGS.sellers.text}</p>
                        <div className="mt-8">
                            <PackageCards
                                packages={sellerPackages}
                                startUrl={`${houseUrl ?? ''}/estimate`}
                                buyUrl={(p) => (p.price_cents > 0 ? `/packages/buy?package=${encodeURIComponent(p.slug)}` : null)}
                            />
                        </div>
                    </>
                )}
                {audience === 'agencies' && (
                    <>
                        <p className="text-brand-muted mt-2 max-w-2xl">
                            Every plan includes your first agent. Where you choose them and hold the accounts, you can publish direct to{' '}
                            <ListedOn prefix="" /> and other portals. Try any plan free for {trialDays} days, with no card needed and no lock-in
                            contract. {gstPercent > 0 ? 'Prices exclude GST.' : gstSentence(gstPercent)}
                        </p>

                        <p className="text-brand-green mt-6 font-semibold">Pay yearly and get 12 months for the price of 10.</p>
                        <div className="mt-4">
                            <PlanCards plans={plans} />
                        </div>
                        <div className="text-brand-muted mt-4 max-w-3xl space-y-1 text-sm">
                            <p>Portal fees may apply.</p>
                            <p>
                                Mix and match plans across your team: each agent can be on their own plan, paid by the agency or the agent. Agency
                                features, such as your own domain and the number of offices, follow the agency’s plan.
                            </p>
                        </div>
                        {priced.length > 0 && (
                            <div className="mt-6 max-w-2xl">
                                <PriceCalculator plans={priced} />
                            </div>
                        )}

                        {comparison.length > 0 && priced.length > 0 && (
                            <section aria-labelledby="compare-plans" className="mt-14">
                                <h2 id="compare-plans" className="text-2xl font-bold">
                                    What each plan includes
                                </h2>
                                <p className="text-brand-muted mt-1 text-sm">AI features are marked. Everything not listed here is in every plan.</p>
                                <div className="border-brand-line mt-4 overflow-x-auto rounded-2xl border bg-white">
                                    <table className="w-full text-left text-sm">
                                        <caption className="sr-only">Features in each plan</caption>
                                        <thead className="bg-brand-cream">
                                            <tr>
                                                <th scope="col" className="px-3 py-3 sm:px-4">
                                                    Feature
                                                </th>
                                                {priced.map((p) => (
                                                    <th
                                                        key={p.slug}
                                                        scope="col"
                                                        className="w-16 px-1 py-3 text-center text-xs sm:w-auto sm:px-4 sm:text-sm"
                                                    >
                                                        {p.name}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr className="border-brand-line border-t">
                                                <th scope="row" className="px-3 py-2.5 font-semibold sm:px-4">
                                                    AI credits a month, shared by the agency
                                                    <span className="text-brand-muted block text-xs font-normal">
                                                        A website bot chat or an AI assistant request uses one
                                                    </span>
                                                </th>
                                                {priced.map((p) => (
                                                    <td key={p.slug} className="px-1 py-2.5 text-center font-semibold sm:px-4">
                                                        {(p.ai_credits ?? 0).toLocaleString('en-AU')}
                                                    </td>
                                                ))}
                                            </tr>
                                        </tbody>
                                        {areas.map((area) => (
                                            <tbody key={area}>
                                                <tr>
                                                    <th
                                                        colSpan={priced.length + 1}
                                                        scope="colgroup"
                                                        className="bg-brand-cream/50 text-brand-muted px-3 py-2 text-xs tracking-wide uppercase sm:px-4"
                                                    >
                                                        {area}
                                                    </th>
                                                </tr>
                                                {comparison
                                                    .filter((r) => r.area === area)
                                                    .map((r) => (
                                                        <tr key={r.title} className="border-brand-line border-t">
                                                            <th scope="row" className="px-3 py-2.5 font-normal sm:px-4">
                                                                {r.title}
                                                                {r.ai && (
                                                                    <span className="bg-brand-mint text-brand-green ml-2 rounded px-1.5 py-0.5 text-xs font-semibold">
                                                                        AI
                                                                    </span>
                                                                )}
                                                            </th>
                                                            {priced.map((p) => (
                                                                <td key={p.slug} className="px-1 py-2.5 text-center sm:px-4">
                                                                    {r.plans[p.slug] ? (
                                                                        <Check className="text-brand-green mx-auto size-5" aria-label="Included" />
                                                                    ) : (
                                                                        <Minus
                                                                            className="text-brand-muted mx-auto size-5"
                                                                            aria-label="Not included"
                                                                        />
                                                                    )}
                                                                </td>
                                                            ))}
                                                        </tr>
                                                    ))}
                                            </tbody>
                                        ))}
                                    </table>
                                </div>
                            </section>
                        )}
                    </>
                )}
                {!sellersOpen && (
                    <div className="border-brand-line mt-12 rounded-2xl border bg-white p-6">
                        <h2 className="text-xl font-bold">Selling your own home?</h2>
                        <p className="text-brand-muted mt-1">Ask verified local agents on our platform for a free appraisal.</p>
                        <a href="/sell" className="text-brand-green mt-3 inline-block font-semibold underline">
                            Find a local agent
                        </a>
                    </div>
                )}
                {audience !== 'sellers' && (
                    <p className="text-brand-muted mt-10 text-sm">
                        <a href="/go-independent" className="underline">
                            Going independent? See what you would keep.
                        </a>
                    </p>
                )}
            </section>
        </PlatformLayout>
    );
}
