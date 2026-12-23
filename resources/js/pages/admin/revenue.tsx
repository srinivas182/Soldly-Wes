import { router } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';

export interface MonthRow {
    month: string;
    subscriptions_cents: number;
    packages_cents: number;
    website_work_cents: number;
    ai_credits_cents: number;
    refunds_cents: number;
    net_cents: number;
    mrr_cents: number | null;
    paying_agencies: number | null;
    active_agencies: number | null;
    active_agents: number | null;
    new_agencies: number;
    new_agents: number;
    new_sellers: number;
    new_listings: number;
    sold: number;
    withdrawn: number;
    enquiries: number;
    offers: number;
    trials_ended: number;
    trial_conversion: number | null;
    churned: number;
    churn: number | null;
}

export interface NamedCents {
    name: string;
    cents: number;
}

export interface RevenueProps {
    months: number;
    choices: number[];
    monthly: MonthRow[];
    plans: NamedCents[];
    packages: NamedCents[];
    states: NamedCents[];
    now_since: string | null;
    marketplace: { sold: number; median_days_to_sell: number | null; enquiries_per_listing: number | null; offers_per_sale: number | null };
    top_agencies: { agency: string; listed: number; sold: number; paid_cents: number }[];
    monthly_summary: boolean;
    /** Sprint 59.5: failed or paused agency plans. */
    payment_problems?: number;
}

export function monthLabel(month: string): string {
    const [y, m] = month.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('en-AU', { month: 'short', year: '2-digit' });
}

export const pct = (value: number | null) => (value === null ? '–' : `${Math.round(value * 1000) / 10}%`);
const num = (value: number | null) => (value === null ? '–' : value.toLocaleString('en-AU'));
const money = (cents: number | null) => (cents === null ? '–' : formatCents(cents));

/** Net revenue per month as columns: one series, values in the table below and on hover or focus. */
function MonthlyColumns({ rows }: { rows: MonthRow[] }) {
    const max = Math.max(1, ...rows.map((r) => r.net_cents));
    return (
        <div className="flex h-48 items-end gap-0.5" role="img" aria-label="Net revenue by month; the same figures are in the table below.">
            {rows.map((r, i) => (
                <div key={r.month} className="group relative flex h-full flex-1 flex-col items-center justify-end">
                    <div
                        tabIndex={0}
                        className={`${i === rows.length - 1 ? 'bg-brand-green' : 'bg-brand-green/45'} w-full max-w-10 rounded-t outline-offset-2`}
                        style={{ height: `${Math.max(0, (r.net_cents / max) * 100)}%`, minHeight: r.net_cents > 0 ? 2 : 0 }}
                        aria-label={`${monthLabel(r.month)}: ${money(r.net_cents)}`}
                    />
                    <span className="pointer-events-none absolute -top-6 hidden rounded bg-neutral-900 px-2 py-0.5 text-xs whitespace-nowrap text-white group-focus-within:block group-hover:block">
                        {monthLabel(r.month)}: {money(r.net_cents)}
                    </span>
                    <span className="mt-1 text-[11px] text-neutral-600">{monthLabel(r.month)}</span>
                </div>
            ))}
        </div>
    );
}

/** A breakdown as single-hue bars with the amount written beside each. */
export function Breakdown({ rows, empty }: { rows: NamedCents[]; empty: string }) {
    if (rows.length === 0) {
        return <p className="text-sm text-neutral-600">{empty}</p>;
    }
    const max = Math.max(1, ...rows.map((r) => r.cents));
    return (
        <ul className="space-y-2">
            {rows.map((r) => (
                <li key={r.name} className="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 text-sm">
                    <span className="truncate text-neutral-800" title={r.name}>
                        {r.name}
                    </span>
                    <span className="h-2.5 rounded-r bg-neutral-100">
                        <span className="bg-brand-green block h-full rounded-r" style={{ width: `${(r.cents / max) * 100}%` }} />
                    </span>
                    <span className="text-neutral-900 tabular-nums">{money(r.cents)}</span>
                </li>
            ))}
        </ul>
    );
}

function Download({ table, months }: { table: string; months: number }) {
    return (
        <a href={`/admin/revenue.csv?table=${table}&months=${months}`} className="text-brand-green text-sm font-medium underline">
            Download CSV
        </a>
    );
}

/** Admin → Revenue and growth (Sprint 15A.2): trends from the daily snapshot. */
export default function Revenue({
    months,
    choices,
    monthly,
    plans,
    packages,
    states,
    now_since,
    marketplace,
    top_agencies,
    monthly_summary,
    payment_problems = 0,
}: RevenueProps) {
    const total = monthly.reduce((sum, r) => sum + r.net_cents, 0);
    const latest = monthly[monthly.length - 1];

    return (
        <BackOfficeShell area="admin" title="Revenue and growth">
            <PageHeader
                title="Revenue and growth"
                description="Soldly’s own revenue without GST (not agencies’ own sales), sign-ups and the marketplace, month by month."
                actions={
                    <label className="flex items-center gap-2 text-sm">
                        <span>Show</span>
                        <select
                            value={months}
                            onChange={(e) => router.get('/admin/revenue', { months: e.target.value }, { preserveScroll: true })}
                            className="rounded-md border border-neutral-300 px-2 py-1"
                        >
                            {choices.map((c) => (
                                <option key={c} value={c}>
                                    Last {c} months
                                </option>
                            ))}
                        </select>
                    </label>
                }
            />

            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                <Stat label={`Net revenue, ${months} months`} value={money(total)} />
                <Stat label="Monthly recurring revenue" value={money(latest?.mrr_cents ?? null)} />
                <Stat label="Paying agencies" value={num(latest?.paying_agencies ?? null)} />
                <Stat label="Active agents (30 days)" value={num(latest?.active_agents ?? null)} />
            </div>
            <p className="mt-2 text-xs text-neutral-600">
                {now_since === null
                    ? 'MRR and active people are recorded each night from the first snapshot; earlier months show “–”.'
                    : `MRR and active people are recorded each night from ${now_since}; earlier months show “–”, never an estimate.`}
            </p>

            <div className="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <SectionCard title="Net revenue by month">
                    <MonthlyColumns rows={monthly} />
                </SectionCard>
                <SectionCard title={latest ? `Where it came from, ${monthLabel(latest.month)}` : 'Where it came from'}>
                    {latest ? (
                        <Breakdown
                            empty="Nothing collected this month yet."
                            rows={[
                                { name: 'Agency plans', cents: latest.subscriptions_cents },
                                { name: 'Seller packages', cents: latest.packages_cents },
                                { name: 'Website work', cents: latest.website_work_cents },
                                { name: 'AI credit packs', cents: latest.ai_credits_cents },
                            ].filter((r) => r.cents > 0)}
                        />
                    ) : (
                        <p className="text-sm text-neutral-600">Nothing recorded yet.</p>
                    )}
                    {payment_problems > 0 && (
                        <div className="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
                            <p className="font-semibold">
                                {payment_problems === 1 ? '1 agency’s payment needs a hand' : `${payment_problems} agencies’ payments need a hand`}
                            </p>
                            <p className="mt-1 text-sm text-neutral-700">Their card failed or their plan is paused. Stripe tries again by itself.</p>
                            <a
                                href="/admin/billing?view=subscriptions&filter=past_due"
                                className="text-brand-green mt-2 inline-block text-sm font-semibold underline"
                            >
                                See failed payments
                            </a>
                        </div>
                    )}
                </SectionCard>
            </div>

            <SectionCard title="Month by month" className="mt-5">
                <div className="mb-2 text-right">
                    <Download table="monthly" months={months} />
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[56rem] text-right text-sm tabular-nums">
                        <caption className="sr-only">Revenue, growth and the marketplace by month</caption>
                        <thead className="text-xs text-neutral-600">
                            <tr>
                                <th scope="col" className="py-2 text-left">
                                    Month
                                </th>
                                <th scope="col">Plans</th>
                                <th scope="col">Packages</th>
                                <th scope="col">Websites</th>
                                <th scope="col">AI packs</th>
                                <th scope="col">Refunds</th>
                                <th scope="col">Net</th>
                                <th scope="col">MRR</th>
                                <th scope="col">New agencies</th>
                                <th scope="col">New agents</th>
                                <th scope="col">New sellers</th>
                                <th scope="col">Trial conversion</th>
                                <th scope="col">Churn</th>
                                <th scope="col">Listed</th>
                                <th scope="col">Sold</th>
                                <th scope="col">Enquiries</th>
                                <th scope="col">Offers</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-100">
                            {[...monthly].reverse().map((r) => (
                                <tr key={r.month}>
                                    <th scope="row" className="py-2 text-left font-medium">
                                        {monthLabel(r.month)}
                                    </th>
                                    <td>{money(r.subscriptions_cents)}</td>
                                    <td>{money(r.packages_cents)}</td>
                                    <td>{money(r.website_work_cents)}</td>
                                    <td>{money(r.ai_credits_cents)}</td>
                                    <td>{r.refunds_cents > 0 ? `−${money(r.refunds_cents)}` : money(0)}</td>
                                    <td className="font-medium">{money(r.net_cents)}</td>
                                    <td>{money(r.mrr_cents)}</td>
                                    <td>{num(r.new_agencies)}</td>
                                    <td>{num(r.new_agents)}</td>
                                    <td>{num(r.new_sellers)}</td>
                                    <td>{r.trials_ended === 0 ? '–' : `${pct(r.trial_conversion)} of ${r.trials_ended}`}</td>
                                    <td>{pct(r.churn)}</td>
                                    <td>{num(r.new_listings)}</td>
                                    <td>{num(r.sold)}</td>
                                    <td>{num(r.enquiries)}</td>
                                    <td>{num(r.offers)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <div className="mt-5 grid gap-5 lg:grid-cols-3">
                <SectionCard title="Plans">
                    <Breakdown rows={plans} empty="No plan payments in this period." />
                    <div className="mt-3">
                        <Download table="plans" months={months} />
                    </div>
                </SectionCard>
                <SectionCard title="Seller packages">
                    <Breakdown rows={packages} empty="No package sales in this period." />
                    <div className="mt-3">
                        <Download table="packages" months={months} />
                    </div>
                </SectionCard>
                <SectionCard title="By state">
                    <Breakdown rows={states} empty="Nothing paid in this period." />
                    <p className="mt-2 text-xs text-neutral-600">Packages by the home’s state; plans by the agency’s licence state.</p>
                    <div className="mt-3">
                        <Download table="states" months={months} />
                    </div>
                </SectionCard>
            </div>

            <SectionCard title="Marketplace" className="mt-5">
                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Stat label="Homes sold" value={num(marketplace.sold)} />
                    <Stat
                        label="Median days to sell"
                        value={marketplace.median_days_to_sell === null ? '–' : `${marketplace.median_days_to_sell} days`}
                    />
                    <Stat label="Enquiries per home listed" value={num(marketplace.enquiries_per_listing)} />
                    <Stat label="Offers per sale" value={num(marketplace.offers_per_sale)} />
                </div>
            </SectionCard>

            <SectionCard title="Top agencies by homes listed" className="mt-5">
                {top_agencies.length === 0 ? (
                    <p className="text-sm text-neutral-600">No agency listings in this period.</p>
                ) : (
                    <>
                        <table className="w-full text-right text-sm tabular-nums">
                            <caption className="sr-only">The ten agencies with the most homes listed</caption>
                            <thead className="text-xs text-neutral-600">
                                <tr>
                                    <th scope="col" className="py-2 text-left">
                                        Agency
                                    </th>
                                    <th scope="col">Listed</th>
                                    <th scope="col">Sold</th>
                                    <th scope="col">Paid us (no GST)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100">
                                {top_agencies.map((a) => (
                                    <tr key={a.agency}>
                                        <th scope="row" className="py-2 text-left font-medium">
                                            {a.agency}
                                        </th>
                                        <td>{num(a.listed)}</td>
                                        <td>{num(a.sold)}</td>
                                        <td>{money(a.paid_cents)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <div className="mt-3">
                            <Download table="agencies" months={months} />
                        </div>
                    </>
                )}
            </SectionCard>

            <SectionCard title="Monthly summary email" className="mt-5">
                <label className="flex items-start gap-3 text-sm">
                    <input
                        type="checkbox"
                        className="mt-0.5"
                        checked={monthly_summary}
                        onChange={(e) => router.put('/admin/revenue/summary', { on: e.target.checked }, { preserveScroll: true })}
                    />
                    <span>Email super admins last month against the month before, on the 1st of each month.</span>
                </label>
            </SectionCard>
        </BackOfficeShell>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border border-neutral-200 bg-white p-4">
            <p className="text-xs text-neutral-600">{label}</p>
            <p className="mt-1 text-xl font-semibold text-neutral-900 tabular-nums">{value}</p>
        </div>
    );
}
