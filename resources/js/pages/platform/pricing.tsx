import { usePage } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';

import { ListedOn } from '@/components/soldly/listed-on';
import { PriceCalculator } from '@/components/soldly/price-calculator';
import { type AgencyPlanData, PlanCards } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';
import { gstSentence } from '@/lib/plan-pricing';

interface ComparisonRow {
    area: string;
    title: string;
    ai: boolean;
    plans: Record<string, boolean>;
}

export interface PricingProps {
    plans: AgencyPlanData[];
    comparison: ComparisonRow[];
    trialDays?: number;
}

/** Pricing for agencies and agents (Sprint 37.2): plans, a calculator and what each plan includes. */
export default function Pricing({ plans, comparison, trialDays = 14 }: PricingProps) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    const priced = plans.filter((p) => !p.price_on_application);
    const areas = [...new Set(comparison.map((r) => r.area))];

    return (
        <PlatformLayout title="Simple pricing that grows with your agency">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Simple pricing that grows with your agency.</h1>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    Every plan includes your first agent. Where you choose them and hold the accounts, you can publish direct to{' '}
                    <ListedOn prefix="" /> and other portals. Try any plan free for {trialDays} days, with no card needed and no lock-in contract.{' '}
                    {gstPercent > 0 ? 'Prices exclude GST.' : gstSentence(gstPercent)}
                </p>

                <p className="text-brand-green mt-6 font-semibold">Pay yearly and get 12 months for the price of 10.</p>
                <div className="mt-4">
                    <PlanCards plans={plans} />
                </div>
                <div className="text-brand-muted mt-4 max-w-3xl space-y-1 text-sm">
                    <p>Portal fees may apply.</p>
                    <p>
                        Mix and match plans across your team: each agent can be on their own plan, paid by the agency or the agent. Agency features,
                        such as your own domain and the number of offices, follow the agency’s plan.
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
                                            <th key={p.slug} scope="col" className="w-16 px-1 py-3 text-center text-xs sm:w-auto sm:px-4 sm:text-sm">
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
                                                                <Minus className="text-brand-muted mx-auto size-5" aria-label="Not included" />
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

                <div className="border-brand-line mt-12 rounded-2xl border bg-white p-6">
                    <h2 className="text-xl font-bold">Selling your own home?</h2>
                    <p className="text-brand-muted mt-1">
                        Agencies on our platform can sell it privately for a fixed fee. Ask local agencies for a free appraisal.
                    </p>
                    <a href="/sell" className="text-brand-green mt-3 inline-block font-semibold underline">
                        Sell with a local agency
                    </a>
                </div>
                <p className="text-brand-muted mt-6 text-sm">
                    <a href="/go-independent" className="underline">
                        Going independent? See what you would keep.
                    </a>
                </p>
            </section>
        </PlatformLayout>
    );
}
