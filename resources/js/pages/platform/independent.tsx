import { useMemo, useState } from 'react';

import { BookCallLink } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';
import { calculate, EXAMPLE, fromQuery, type IndependentInputs, toQuery } from '@/lib/independent';

interface Plan {
    slug: string;
    name: string;
    monthly_price_cents: number;
}

export interface IndependentProps {
    plans: Plan[];
    bespoke: { name: string; summary: string; book_url?: string | null } | null;
}

type Figures = Omit<IndependentInputs, 'planMonthly'>;

const FIELDS: { key: keyof Figures; label: string; help: string; suffix?: string; prefix?: string }[] = [
    { key: 'sales', label: 'Sales a year', help: 'How many homes you sell in a year.' },
    { key: 'price', label: 'Average sale price', help: 'Across your sales.', prefix: '$' },
    { key: 'rate', label: 'Commission', help: 'Your usual fee, including GST.', suffix: '%' },
    { key: 'share', label: 'Your share today', help: 'The part of each commission you keep now.', suffix: '%' },
    { key: 'feesToday', label: 'Fees you pay your agency today, a month', help: 'Desk fee, franchise or marketing levies. 0 if none.', prefix: '$' },
    {
        key: 'costsOwn',
        label: 'Your own costs on your own, a month',
        help: 'Insurance, accounts, phone, office: anything apart from SoldSolo.',
        prefix: '$',
    },
];

const dollars = (n: number) => (n < 0 ? '−$' : '$') + Math.abs(n).toLocaleString('en-AU');
const input = 'border-brand-line block w-full rounded-lg border bg-white px-3 py-2 text-base';

/** "Going independent?" savings calculator for agents (Sprint 35.7). */
export default function Independent({ plans, bespoke }: IndependentProps) {
    const initial = useMemo(() => fromQuery(typeof window === 'undefined' ? '' : window.location.search), []);
    const [figures, setFigures] = useState<Figures>({ ...EXAMPLE, ...initial });
    const [planSlug, setPlanSlug] = useState(plans.find((p) => p.slug === initial.plan)?.slug ?? plans[0]?.slug ?? '');
    const [copied, setCopied] = useState(false);
    const plan = plans.find((p) => p.slug === planSlug);
    const result = calculate({ ...figures, planMonthly: (plan?.monthly_price_cents ?? 0) / 100 });
    const shareUrl = typeof window === 'undefined' ? '' : `${window.location.origin}/go-independent?${toQuery(figures, planSlug)}`;

    return (
        <PlatformLayout title="Going independent?">
            <section className="mx-auto max-w-5xl px-4 py-8 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Going independent? See what you would keep</h1>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    Put in your own figures. We start you with an example; change every number to yours. Nothing is saved and you don’t need to sign
                    up.
                </p>
                <div className="mt-8 grid gap-8 lg:grid-cols-[1fr_22rem]">
                    <form className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => e.preventDefault()}>
                        {FIELDS.map((f) => (
                            <label key={f.key} className="block text-sm">
                                <span className="font-medium">{f.label}</span>
                                <span className="mt-1 flex items-center gap-2">
                                    {f.prefix && <span aria-hidden="true">{f.prefix}</span>}
                                    <input
                                        type="number"
                                        inputMode="decimal"
                                        min={0}
                                        step="any"
                                        className={input}
                                        value={Number.isFinite(figures[f.key]) ? figures[f.key] : ''}
                                        onChange={(e) => setFigures({ ...figures, [f.key]: e.target.value === '' ? 0 : Number(e.target.value) })}
                                        aria-describedby={`${f.key}-help`}
                                    />
                                    {f.suffix && <span aria-hidden="true">{f.suffix}</span>}
                                </span>
                                <span id={`${f.key}-help`} className="text-brand-muted mt-1 block">
                                    {f.help}
                                </span>
                            </label>
                        ))}
                        {plans.length > 0 && (
                            <label className="block text-sm sm:col-span-2">
                                <span className="font-medium">SoldSolo plan</span>
                                <select className={`${input} mt-1`} value={planSlug} onChange={(e) => setPlanSlug(e.target.value)}>
                                    {plans.map((p) => (
                                        <option key={p.slug} value={p.slug}>
                                            {p.name}: {dollars(p.monthly_price_cents / 100)} a month
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </form>

                    <aside aria-live="polite" className="bg-brand-cream h-fit rounded-2xl p-5 lg:sticky lg:top-6">
                        <h2 className="text-lg font-bold">A year, before tax</h2>
                        <dl className="mt-3 space-y-3 text-sm">
                            <div>
                                <dt className="text-brand-muted">Commission from your sales</dt>
                                <dd className="text-lg font-semibold">{dollars(result.commission)}</dd>
                                <dd className="text-brand-muted text-xs">From your figures.</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">You keep today</dt>
                                <dd className="text-lg font-semibold">{dollars(result.keepToday)}</dd>
                                <dd className="text-brand-muted text-xs">Your share, less your agency fees. From your figures.</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">You would keep on your own</dt>
                                <dd className="text-lg font-semibold">{dollars(result.keepOwn)}</dd>
                                <dd className="text-brand-muted text-xs">
                                    All of the commission, less your own costs and{' '}
                                    {plan ? `the ${plan.name} plan (our price, including GST)` : 'your SoldSolo plan'}.
                                </dd>
                            </div>
                            <div className="border-brand-line border-t pt-3">
                                <dt className="font-semibold">Difference</dt>
                                <dd className={`text-2xl font-extrabold ${result.difference >= 0 ? 'text-brand-green' : ''}`}>
                                    {dollars(result.difference)}
                                </dd>
                            </div>
                        </dl>
                        <p className="text-brand-muted mt-3 text-xs">
                            Indicative only, not financial advice. Running your own agency needs the licence your state requires, and costs vary.
                            Check your figures with your accountant.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <a
                                href={`/agencies/join?plan=${planSlug}`}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Start a free trial
                            </a>
                            <button
                                type="button"
                                className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-4 text-sm font-medium"
                                onClick={() => {
                                    void navigator.clipboard?.writeText(shareUrl).then(() => setCopied(true));
                                    window.history.replaceState(null, '', `/go-independent?${toQuery(figures, planSlug)}`);
                                }}
                            >
                                {copied ? 'Link copied' : 'Copy a link to this'}
                            </button>
                        </div>
                        {bespoke && (
                            <p className="mt-4 text-sm">
                                Bigger plans? {bespoke.summary} <BookCallLink plan={bespoke} className="font-semibold underline" />
                            </p>
                        )}
                    </aside>
                </div>
            </section>
        </PlatformLayout>
    );
}
