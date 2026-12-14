import { useId, useState } from 'react';

import { useGstPercent } from '@/hooks/use-gst-percent';
import { formatCents, formatPrice } from '@/lib/money';
import { type TierPricing, quote } from '@/lib/plan-pricing';

/**
 * "What would we pay?" (Sprint 30.1): pick a tier, the number of agents and the SRE feed, and see
 * the price part by part before signing up or changing plan.
 */
export function PriceCalculator({
    plans,
    startAgents = 1,
    showSre = true,
}: {
    plans: (TierPricing & { slug: string })[];
    startAgents?: number;
    showSre?: boolean;
}) {
    const id = useId();
    const gstPercent = useGstPercent(); // GST on top (Sprint 38.4)
    const [slug, setSlug] = useState(plans.find((p) => p.pricing_model && p.pricing_model !== 'flat')?.slug ?? plans[0]?.slug ?? '');
    const [agents, setAgents] = useState(Math.max(1, startAgents));
    const [sre, setSre] = useState(false);
    const [interval, setInterval] = useState<'month' | 'year'>('month');
    const plan = plans.find((p) => p.slug === slug);
    if (!plan) {
        return null;
    }
    const q = quote(plan, interval, agents, sre, gstPercent);
    const hasSre = showSre && ((interval === 'year' ? plan.sre_feed_yearly_cents : plan.sre_feed_monthly_cents) ?? 0) > 0;

    return (
        <section aria-labelledby={`${id}-title`} className="border-brand-line rounded-2xl border bg-white p-6">
            <h3 id={`${id}-title`} className="text-lg font-bold">
                Work out your price
            </h3>
            <div className="mt-4 grid gap-4 sm:grid-cols-3">
                <label className="text-sm font-medium">
                    Plan
                    <select
                        value={slug}
                        onChange={(e) => setSlug(e.target.value)}
                        className="border-brand-line mt-1 block min-h-11 w-full rounded-xl border px-3"
                    >
                        {plans.map((p) => (
                            <option key={p.slug} value={p.slug}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    Agents with a website
                    <input
                        type="number"
                        min={1}
                        max={500}
                        value={agents}
                        onChange={(e) => setAgents(Math.min(500, Math.max(1, Number(e.target.value) || 1)))}
                        className="border-brand-line mt-1 block min-h-11 w-full rounded-xl border px-3"
                    />
                </label>
                <label className="text-sm font-medium">
                    Billed
                    <select
                        value={interval}
                        onChange={(e) => setInterval(e.target.value as 'month' | 'year')}
                        className="border-brand-line mt-1 block min-h-11 w-full rounded-xl border px-3"
                    >
                        <option value="month">Monthly</option>
                        <option value="year">Yearly</option>
                    </select>
                </label>
            </div>
            {hasSre && (
                <label className="mt-4 flex min-h-11 items-center gap-3 text-sm">
                    <input type="checkbox" checked={sre} onChange={(e) => setSre(e.target.checked)} className="size-5" />
                    Also send our listings to socialrealestate.ai
                </label>
            )}
            <table className="mt-4 w-full text-sm">
                <caption className="sr-only">Price for {plan.name}</caption>
                <tbody>
                    {q.lines.map((l) => (
                        <tr key={l.component} className="border-brand-line border-b">
                            <th scope="row" className="py-2 text-left font-normal">
                                {l.label}
                                {l.quantity > 1 && <span className="text-brand-muted"> × {l.quantity}</span>}
                            </th>
                            <td className="py-2 text-right">{formatCents(l.total_cents)}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    {gstPercent > 0 && (
                        <>
                            <tr>
                                <th scope="row" className="pt-3 text-left font-normal">
                                    Subtotal
                                </th>
                                <td className="pt-3 text-right">{formatCents(q.subtotal_cents)}</td>
                            </tr>
                            <tr>
                                <th scope="row" className="pt-1 text-left font-normal">
                                    GST ({gstPercent}%)
                                </th>
                                <td className="pt-1 text-right">{formatPrice(q.gst_cents)}</td>
                            </tr>
                        </>
                    )}
                    <tr>
                        <th scope="row" className="pt-3 text-left">
                            Total {interval === 'year' ? 'a year' : 'a month'}
                            {gstPercent > 0 ? ', including GST' : ''}
                        </th>
                        <td className="pt-3 text-right text-lg font-extrabold" aria-live="polite">
                            {formatPrice(q.total_cents)}
                        </td>
                    </tr>
                </tfoot>
            </table>
            <p className="text-brand-muted mt-3 text-xs">
                You only pay for agents whose website is switched on. Admins and assistants are free. Adding or removing an agent changes your bill
                from that day.
            </p>
        </section>
    );
}
