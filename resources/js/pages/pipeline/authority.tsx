import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { type MarketingItem, MarketingItems } from '@/components/soldly/marketing-items';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

import { type DealData } from './deal';

type Owner = { name: string; email: string; mobile: string };
type Comparable = { address: string; price: string; sold: string };

interface AuthorityProps {
    area: 'agency' | 'agent';
    authority: {
        id: number;
        state: string;
        form: string;
        authority_type: string;
        starts_on: string;
        ends_on: string;
        price_low: number | null;
        price_high: number | null;
        comparables: { address: string; price: number; sold: string }[];
        commission_percent: string;
        commission_note: string | null;
        marketing: { item: string; cost_cents: number }[];
        disclosures: string | null;
        owners: Owner[];
        title_reference: string | null;
        cooling_off_waived: boolean;
        guide_confirmed: boolean;
        just_sold_consent: boolean | null;
        uploaded: boolean;
        status: string;
        status_label: string;
        signing_opens_at: string | null;
        cooling_off_ends_at: string | null;
        signed_at: string | null;
        listing_id: string | null;
        price_changes: { low: number; high: number | null; at: string; by: string }[];
    };
    deal: DealData;
    problems: string[];
    /** A proposal exists to copy from while the authority is being prepared (Sprint 24.2). */
    can_copy_proposal?: boolean;
    types: Record<string, string>;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function PriceChange({ area, id, state }: { area: string; id: number; state: string }) {
    const form = useForm({ price_low: '', price_high: '' });

    return (
        <form
            className="grid gap-3 sm:grid-cols-3 sm:items-end"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, price_high: d.price_high || null }));
                form.post(`/${area}/authorities/${id}/price`, { preserveScroll: true });
            }}
        >
            <label className="text-sm font-medium">
                New {state === 'VIC' ? 'estimated selling price' : 'price guide'} from ($)
                <input
                    className={input}
                    inputMode="numeric"
                    value={form.data.price_low}
                    onChange={(e) => form.setData('price_low', e.target.value)}
                    required
                />
                <InputError message={form.errors.price_low} />
            </label>
            <label className="text-sm font-medium">
                To ($, optional)
                <input
                    className={input}
                    inputMode="numeric"
                    value={form.data.price_high}
                    onChange={(e) => form.setData('price_high', e.target.value)}
                />
                <InputError message={form.errors.price_high} />
            </label>
            <div>
                <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                    Update and tell the owners
                </button>
            </div>
        </form>
    );
}

/** The listing authority: fill it in, check the state's rules, send it, follow it. */
export default function Authority({ area, authority: a, deal, problems, types, can_copy_proposal = false }: AuthorityProps) {
    const draft = a.status === 'draft';
    const [file, setFile] = useState<File | null>(null);
    const form = useForm({
        form: a.form,
        authority_type: a.authority_type,
        starts_on: a.starts_on,
        ends_on: a.ends_on,
        price_low: a.price_low ? String(a.price_low) : '',
        price_high: a.price_high ? String(a.price_high) : '',
        comparables: a.comparables.map((c) => ({ address: c.address, price: String(c.price), sold: c.sold })) as Comparable[],
        commission_percent: a.commission_percent,
        commission_note: a.commission_note ?? '',
        marketing: a.marketing.map((m) => ({ item: m.item, cost: String(m.cost_cents / 100) })) as MarketingItem[],
        disclosures: a.disclosures ?? '',
        owners: a.owners as Owner[],
        title_reference: a.title_reference ?? '',
        cooling_off_waived: a.cooling_off_waived,
        guide_confirmed: a.guide_confirmed,
        just_sold_consent: a.just_sold_consent ?? false,
    });
    const errors = form.errors as Record<string, string>;
    const setOwner = (i: number, key: keyof Owner, v: string) =>
        form.setData(
            'owners',
            form.data.owners.map((o, n) => (n === i ? { ...o, [key]: v } : o)),
        );
    const setComp = (i: number, key: keyof Comparable, v: string) =>
        form.setData(
            'comparables',
            form.data.comparables.map((c, n) => (n === i ? { ...c, [key]: v } : c)),
        );

    return (
        <BackOfficeShell area={area} title="Listing authority">
            <PageHeader title={`Listing authority: ${deal.address}`} description={`${a.state} · ${a.status_label}`} />
            <FlashStatus />
            <p className="mb-4 flex flex-wrap gap-4">
                <Link href={`/${area}/pipeline/${deal.id}`} className="underline">
                    Back to the prospect
                </Link>
                <a target="_blank" rel="noopener noreferrer" href={`/${area}/authorities/${a.id}/pdf`} className="underline">
                    Download the agreement (PDF)
                </a>
                {a.listing_id && a.status === 'signed' && (
                    <Link href={`/${area}/listings/${a.listing_id}/edit`} className="underline">
                        Open the listing
                    </Link>
                )}
                {can_copy_proposal && (
                    <button
                        type="button"
                        className="underline"
                        onClick={() => router.post(`/${area}/authorities/${a.id}/from-proposal`, {}, { preserveScroll: true, preserveState: false })}
                    >
                        Copy from the proposal
                    </button>
                )}
            </p>
            {!draft && (
                <SectionCard title={a.status_label}>
                    <div className="grid gap-2 text-sm">
                        {a.status === 'guide_sent' && (
                            <p>The owners have the NSW guide and the proposed agreement. It goes for signing at {a.signing_opens_at}.</p>
                        )}
                        {a.status === 'signing' && <p>Out for signing with every owner and you. You'll be told when it is done.</p>}
                        {a.status === 'signed' && <p>Signed {a.signed_at}. The draft listing is ready in the Listing Studio.</p>}
                        {a.cooling_off_ends_at && (
                            <p className="font-medium">
                                NSW cooling-off: the owners can cancel until {a.cooling_off_ends_at}. Don't advertise until then.
                            </p>
                        )}
                        {a.price_changes.length > 0 && (
                            <ul>
                                {a.price_changes.map((c) => (
                                    <li key={c.at}>
                                        Price changed to ${c.low.toLocaleString('en-AU')}
                                        {c.high ? ` to $${c.high.toLocaleString('en-AU')}` : ''} by {c.by}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {a.status === 'signed' && <PriceChange area={area} id={a.id} state={a.state} />}
                        {['guide_sent', 'signing'].includes(a.status) && (
                            <div>
                                <button
                                    type="button"
                                    className="text-sm underline"
                                    onClick={() => {
                                        const reason = window.prompt('Why are you cancelling it?');
                                        if (reason) {
                                            router.post(`/${area}/authorities/${a.id}/cancel`, { reason }, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Cancel this authority
                                </button>
                            </div>
                        )}
                    </div>
                </SectionCard>
            )}
            <form
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, price_low: d.price_low || null, price_high: d.price_high || null }));
                    form.put(`/${area}/authorities/${a.id}`, { preserveScroll: true, onSuccess: () => form.setDefaults() }); // saved: Send is ready (Sprint 24.4)
                }}
            >
                <fieldset disabled={!draft} className="contents">
                    <SectionCard title="The agreement">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <fieldset className="text-sm sm:col-span-2">
                                <legend className="font-medium">Which form</legend>
                                <label className="mr-4">
                                    <input type="radio" checked={form.data.form === 'soldly'} onChange={() => form.setData('form', 'soldly')} />{' '}
                                    SoldSolo's {a.state} agreement
                                </label>
                                <label>
                                    <input type="radio" checked={form.data.form === 'upload'} onChange={() => form.setData('form', 'upload')} /> My
                                    own form (for example from REI Forms Live), as a PDF
                                </label>
                            </fieldset>
                            <label className="text-sm font-medium">
                                Type
                                <select
                                    className={input}
                                    value={form.data.authority_type}
                                    onChange={(e) => form.setData('authority_type', e.target.value)}
                                >
                                    {Object.entries(types).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm font-medium">
                                Title reference (optional)
                                <input
                                    className={input}
                                    value={form.data.title_reference}
                                    onChange={(e) => form.setData('title_reference', e.target.value)}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Starts
                                <input
                                    type="date"
                                    className={input}
                                    value={form.data.starts_on}
                                    onChange={(e) => form.setData('starts_on', e.target.value)}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Ends
                                <input
                                    type="date"
                                    className={input}
                                    value={form.data.ends_on}
                                    onChange={(e) => form.setData('ends_on', e.target.value)}
                                />
                                <InputError message={form.errors.ends_on} />
                            </label>
                        </div>
                    </SectionCard>
                    <SectionCard title="Owners who sign">
                        <div className="grid gap-3">
                            {form.data.owners.map((o, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_10rem_auto] sm:items-end">
                                    <label className="text-sm font-medium">
                                        Name
                                        <input className={input} value={o.name} onChange={(e) => setOwner(i, 'name', e.target.value)} />
                                    </label>
                                    <label className="text-sm font-medium">
                                        Email
                                        <input
                                            type="email"
                                            className={input}
                                            value={o.email}
                                            onChange={(e) => setOwner(i, 'email', e.target.value)}
                                        />
                                    </label>
                                    <label className="text-sm font-medium">
                                        Mobile
                                        <input
                                            type="tel"
                                            className={input}
                                            value={o.mobile}
                                            onChange={(e) => setOwner(i, 'mobile', e.target.value)}
                                        />
                                    </label>
                                    {form.data.owners.length > 1 && (
                                        <button
                                            type="button"
                                            className="text-sm underline"
                                            onClick={() =>
                                                form.setData(
                                                    'owners',
                                                    form.data.owners.filter((_, n) => n !== i),
                                                )
                                            }
                                        >
                                            Remove
                                        </button>
                                    )}
                                </div>
                            ))}
                            <InputError message={errors['owners.0.email'] ?? errors['owners.0.name']} />
                            <button
                                type="button"
                                className="justify-self-start text-sm underline"
                                onClick={() => form.setData('owners', [...form.data.owners, { name: '', email: '', mobile: '' }])}
                            >
                                Add another owner
                            </button>
                        </div>
                    </SectionCard>
                    <SectionCard title={a.state === 'VIC' ? 'Estimated selling price and comparable sales' : 'Price and comparable sales'}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm font-medium">
                                From ($)
                                <input
                                    className={input}
                                    inputMode="numeric"
                                    value={form.data.price_low}
                                    onChange={(e) => form.setData('price_low', e.target.value)}
                                />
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
                        <div className="mt-3 grid gap-2">
                            {form.data.comparables.map((c, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                                    <input
                                        className={input}
                                        aria-label={`Sale ${i + 1} address`}
                                        value={c.address}
                                        onChange={(e) => setComp(i, 'address', e.target.value)}
                                    />
                                    <input
                                        className={input}
                                        aria-label={`Sale ${i + 1} price ($)`}
                                        inputMode="numeric"
                                        value={c.price}
                                        onChange={(e) => setComp(i, 'price', e.target.value)}
                                    />
                                    <input
                                        type="date"
                                        className={input}
                                        aria-label={`Sale ${i + 1} date sold`}
                                        value={c.sold}
                                        onChange={(e) => setComp(i, 'sold', e.target.value)}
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
                            <button
                                type="button"
                                className="justify-self-start text-sm underline"
                                onClick={() => form.setData('comparables', [...form.data.comparables, { address: '', price: '', sold: '' }])}
                            >
                                Add a comparable sale
                            </button>
                        </div>
                    </SectionCard>
                    <SectionCard title="Commission, marketing and disclosures">
                        <div className="grid gap-4">
                            <div className="grid gap-3 sm:grid-cols-2">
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
                                    Commission note (optional)
                                    <input
                                        className={input}
                                        value={form.data.commission_note}
                                        onChange={(e) => form.setData('commission_note', e.target.value)}
                                    />
                                </label>
                            </div>
                            <MarketingItems items={form.data.marketing} onChange={(v) => form.setData('marketing', v)} />
                            <label className="text-sm font-medium">
                                Rebates, referral fees or other benefits you must disclose
                                <textarea
                                    className={input}
                                    rows={3}
                                    value={form.data.disclosures}
                                    onChange={(e) => form.setData('disclosures', e.target.value)}
                                    placeholder="None"
                                />
                            </label>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.just_sold_consent}
                                    onChange={(e) => form.setData('just_sold_consent', e.target.checked)}
                                />
                                After the sale, the owners agree we can show the address and the price (if they disclose it) in just-sold marketing.
                                Without this, pieces show only the suburb.
                            </label>
                            {a.state === 'NSW' && form.data.form === 'soldly' && (
                                <label className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={form.data.cooling_off_waived}
                                        onChange={(e) => form.setData('cooling_off_waived', e.target.checked)}
                                    />
                                    The owners want to waive the cooling-off period. (Allowed only because SoldSolo sends them the guide and this
                                    agreement a business day before signing; the waiver is part of what they sign.)
                                </label>
                            )}
                            {a.state === 'NSW' && form.data.form === 'upload' && (
                                <label className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={form.data.guide_confirmed}
                                        onChange={(e) => form.setData('guide_confirmed', e.target.checked)}
                                    />
                                    I gave the owners the NSW guide and the proposed agreement at least one business day ago.
                                </label>
                            )}
                        </div>
                    </SectionCard>
                    {draft && (
                        <div>
                            <button type="submit" disabled={form.processing} className="border-brand-line rounded-xl border px-4 py-2 font-semibold">
                                Save
                            </button>
                        </div>
                    )}
                </fieldset>
            </form>
            {draft && form.data.form === 'upload' && (
                <SectionCard title="Your form">
                    <form
                        className="flex flex-wrap items-end gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (file) {
                                router.post(`/${area}/authorities/${a.id}/upload`, { file }, { forceFormData: true, preserveScroll: true });
                            }
                        }}
                    >
                        <label className="text-sm font-medium">
                            {a.uploaded ? 'Replace the PDF' : 'Upload the PDF'}
                            <input type="file" accept="application/pdf" className={input} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                        </label>
                        <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                            Upload
                        </button>
                    </form>
                </SectionCard>
            )}
            {draft && (
                <SectionCard title="Send it">
                    {problems.length > 0 ? (
                        <ul className="list-disc pl-5 text-sm text-red-700">
                            {problems.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm">
                            {a.state === 'NSW' && form.data.form === 'soldly'
                                ? 'The owners get the NSW guide and this agreement now; it goes for signing on the next business day.'
                                : 'It goes to every owner, then you, to sign.'}
                        </p>
                    )}
                    <InputError message={errors.authority} />
                    <button
                        type="button"
                        disabled={problems.length > 0 || form.isDirty}
                        className="bg-brand-green mt-3 rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                        onClick={() => router.post(`/${area}/authorities/${a.id}/send`, {}, { preserveScroll: true })}
                    >
                        Send to the owners
                    </button>
                    {form.isDirty && <p className="text-brand-muted mt-1 text-xs">Save your changes first.</p>}
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
