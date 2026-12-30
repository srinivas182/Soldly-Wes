import { Link, router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { type MarketingItem, MarketingItems } from '@/components/soldly/marketing-items';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

import { type DealData } from './deal';

type Comparable = { address: string; price: string; sold: string; notes: string; source: string };

interface ProposalProps {
    area: 'agency' | 'agent';
    proposal: {
        id: number;
        status: string;
        intro: string | null;
        about: string | null;
        method_of_sale: string;
        price_low: number | null;
        price_high: number | null;
        comparables: { address: string; price: number; sold: string; notes?: string | null; source: string }[];
        marketing: { item: string; cost_cents: number }[];
        commission_percent: string | null;
        fees_note: string | null;
        demand: { count: number | null; strong: number | null } | null;
        url: string | null;
        sent_at: string | null;
        first_viewed_at: string | null;
        view_count: number;
        accepted: string | null;
        sections_read: { label: string; seconds: number }[];
    };
    deal: DealData;
    suggestions: { address: string; price: number; sold: string; source: string }[];
    problems: string[];
    methods: Record<string, string>;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

/** Build, check and send a proposal; then see when it is opened and what was read. */
export default function ProposalEditor({ area, proposal, deal, suggestions, problems, methods }: ProposalProps) {
    const locked = ['accepted', 'withdrawn'].includes(proposal.status);
    const form = useForm({
        intro: proposal.intro ?? '',
        about: proposal.about ?? '',
        method_of_sale: proposal.method_of_sale,
        price_low: proposal.price_low ? String(proposal.price_low) : '',
        price_high: proposal.price_high ? String(proposal.price_high) : '',
        comparables: proposal.comparables.map((c) => ({
            address: c.address,
            price: String(c.price),
            sold: c.sold,
            notes: c.notes ?? '',
            source: c.source,
        })) as Comparable[],
        marketing: proposal.marketing.map((m) => ({ item: m.item, cost: String(m.cost_cents / 100) })) as MarketingItem[],
        commission_percent: proposal.commission_percent ?? '',
        fees_note: proposal.fees_note ?? '',
    });
    const setComparable = (i: number, key: keyof Comparable, value: string) =>
        form.setData(
            'comparables',
            form.data.comparables.map((c, n) => (n === i ? { ...c, [key]: value } : c)),
        );
    const chosen = new Set(form.data.comparables.map((c) => c.address));
    const errors = form.errors as Record<string, string>;

    return (
        <BackOfficeShell area={area} title="Proposal">
            <PageHeader title={`Proposal for ${deal.name}`} description={deal.address} />
            <FlashStatus />
            <p className="mb-4 flex flex-wrap gap-4">
                <Link href={`/${area}/pipeline/${deal.id}`} className="underline">
                    Back to the prospect
                </Link>
                <a target="_blank" rel="noopener noreferrer" href={`/${area}/proposals/${proposal.id}/pdf`} className="underline">
                    Download as a PDF
                </a>
                {proposal.url && (
                    <a href={proposal.url} target="_blank" rel="noreferrer" className="underline">
                        See it as the owner does
                    </a>
                )}
            </p>
            {proposal.status !== 'draft' && (
                <SectionCard title="Since you sent it">
                    <p className="text-sm">
                        Sent {proposal.sent_at}.{' '}
                        {proposal.first_viewed_at
                            ? `First opened ${proposal.first_viewed_at}, opened ${proposal.view_count} times.`
                            : 'Not opened yet.'}
                        {proposal.accepted && ` Accepted by ${proposal.accepted}.`}
                    </p>
                    <ul className="mt-2 grid gap-1 text-sm sm:grid-cols-3">
                        {proposal.sections_read.map((s) => (
                            <li key={s.label}>
                                {s.label}: {s.seconds > 0 ? `${Math.max(1, Math.round(s.seconds / 60))} min` : 'not read'}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            <form
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        ...d,
                        price_low: d.price_low || null,
                        price_high: d.price_high || null,
                        commission_percent: d.commission_percent || null,
                    }));
                    form.put(`/${area}/proposals/${proposal.id}`, { preserveScroll: true, onSuccess: () => form.setDefaults() }); // saved: Send is ready (Sprint 24.4)
                }}
            >
                <fieldset disabled={locked} className="contents">
                    <SectionCard title="Introduction">
                        <textarea
                            className={input}
                            rows={3}
                            aria-label="Introduction"
                            value={form.data.intro}
                            onChange={(e) => form.setData('intro', e.target.value)}
                        />
                    </SectionCard>
                    <SectionCard title="Price and comparable sales">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm font-medium">
                                From ($)
                                <input
                                    className={input}
                                    inputMode="numeric"
                                    value={form.data.price_low}
                                    onChange={(e) => form.setData('price_low', e.target.value)}
                                />
                                <InputError message={form.errors.price_low} />
                            </label>
                            <label className="text-sm font-medium">
                                To ($)
                                <input
                                    className={input}
                                    inputMode="numeric"
                                    value={form.data.price_high}
                                    onChange={(e) => form.setData('price_high', e.target.value)}
                                />
                                <InputError message={form.errors.price_high} />
                            </label>
                        </div>
                        <p className="mt-4 text-sm font-medium">Comparable sales</p>
                        <div className="mt-2 grid gap-2">
                            {form.data.comparables.map((c, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-[2fr_1fr_1fr_2fr_auto]">
                                    <input
                                        className={input}
                                        aria-label={`Sale ${i + 1} address`}
                                        value={c.address}
                                        onChange={(e) => setComparable(i, 'address', e.target.value)}
                                    />
                                    <input
                                        className={input}
                                        aria-label={`Sale ${i + 1} price ($)`}
                                        inputMode="numeric"
                                        value={c.price}
                                        onChange={(e) => setComparable(i, 'price', e.target.value)}
                                    />
                                    <input
                                        type="date"
                                        className={input}
                                        aria-label={`Sale ${i + 1} date sold`}
                                        value={c.sold}
                                        onChange={(e) => setComparable(i, 'sold', e.target.value)}
                                    />
                                    <input
                                        className={input}
                                        aria-label={`Sale ${i + 1} notes`}
                                        placeholder="Why it compares"
                                        value={c.notes}
                                        onChange={(e) => setComparable(i, 'notes', e.target.value)}
                                    />
                                    <button
                                        type="button"
                                        className="text-sm underline"
                                        onClick={() =>
                                            form.setData(
                                                'comparables',
                                                form.data.comparables.filter((_, n) => n !== i),
                                            )
                                        }
                                    >
                                        Remove
                                    </button>
                                </div>
                            ))}
                            <InputError message={errors['comparables.0.address'] ?? errors['comparables.0.price']} />
                            <button
                                type="button"
                                className="justify-self-start text-sm underline"
                                onClick={() =>
                                    form.setData('comparables', [
                                        ...form.data.comparables,
                                        { address: '', price: '', sold: '', notes: '', source: 'Agent' },
                                    ])
                                }
                            >
                                Add a sale
                            </button>
                        </div>
                        {suggestions.filter((s) => !chosen.has(s.address)).length > 0 && (
                            <div className="mt-4">
                                <p className="text-sm font-medium">Recent sales on SoldSolo nearby</p>
                                <ul className="mt-1 grid gap-1 text-sm">
                                    {suggestions
                                        .filter((s) => !chosen.has(s.address))
                                        .map((s) => (
                                            <li key={s.address} className="flex flex-wrap items-center gap-2">
                                                {s.address}: ${s.price.toLocaleString('en-AU')}, sold {s.sold}
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        form.setData('comparables', [
                                                            ...form.data.comparables,
                                                            { address: s.address, price: String(s.price), sold: s.sold, notes: '', source: s.source },
                                                        ])
                                                    }
                                                >
                                                    Use this sale
                                                </button>
                                            </li>
                                        ))}
                                </ul>
                            </div>
                        )}
                    </SectionCard>
                    <SectionCard title="Buyers looking now">
                        <p className="text-sm">
                            {proposal.demand?.count
                                ? `${proposal.demand.count} buyers on SoldSolo are looking for a home like this. This is shown to the owner.`
                                : 'Fewer than 3 buyers on SoldSolo match this home right now, so the proposal doesn’t mention it.'}
                        </p>
                    </SectionCard>
                    <SectionCard title="Method of sale and marketing">
                        <div className="grid gap-4">
                            <label className="text-sm font-medium">
                                Method of sale
                                <select
                                    className={input}
                                    value={form.data.method_of_sale}
                                    onChange={(e) => form.setData('method_of_sale', e.target.value)}
                                >
                                    {Object.entries(methods).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <MarketingItems items={form.data.marketing} onChange={(v) => form.setData('marketing', v)} />
                        </div>
                    </SectionCard>
                    <SectionCard title="Commission and fees">
                        <div className="grid gap-3">
                            <label className="text-sm font-medium">
                                Commission (%, including GST)
                                <input
                                    className={input}
                                    inputMode="decimal"
                                    value={form.data.commission_percent}
                                    onChange={(e) => form.setData('commission_percent', e.target.value)}
                                />
                                <InputError message={form.errors.commission_percent} />
                            </label>
                            <label className="text-sm font-medium">
                                Note on fees
                                <textarea
                                    className={input}
                                    rows={2}
                                    value={form.data.fees_note}
                                    onChange={(e) => form.setData('fees_note', e.target.value)}
                                />
                            </label>
                        </div>
                    </SectionCard>
                    <SectionCard title="About the agency">
                        <textarea
                            className={input}
                            rows={3}
                            aria-label="About the agency"
                            value={form.data.about}
                            onChange={(e) => form.setData('about', e.target.value)}
                        />
                    </SectionCard>
                    {!locked && (
                        <div>
                            <button type="submit" disabled={form.processing} className="border-brand-line rounded-xl border px-4 py-2 font-semibold">
                                Save
                            </button>
                        </div>
                    )}
                </fieldset>
            </form>
            {!locked && (
                <SectionCard title={proposal.status === 'draft' ? 'Send it' : 'Send it again'}>
                    {problems.length > 0 ? (
                        <ul className="list-disc pl-5 text-sm text-red-700">
                            {problems.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm">It goes to {deal.email} with a private link. You'll be told when it is opened.</p>
                    )}
                    <InputError message={errors.proposal} />
                    <button
                        type="button"
                        disabled={problems.length > 0 || form.isDirty}
                        className="bg-brand-green mt-3 rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                        onClick={() => router.post(`/${area}/proposals/${proposal.id}/send`, {}, { preserveScroll: true })}
                    >
                        Send to {deal.name}
                    </button>
                    {form.isDirty && <p className="text-brand-muted mt-1 text-xs">Save your changes first.</p>}
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
