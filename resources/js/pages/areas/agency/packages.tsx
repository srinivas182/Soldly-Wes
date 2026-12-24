import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Download, Package } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { PackageCards, type SellerPackageData } from '@/components/soldly/price-cards';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';
import { postJson } from '@/lib/post-json';
import { qrSvg } from '@/lib/qr';
import { type SharedData } from '@/types';

export interface PackageRow {
    id: number;
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    is_addon: boolean;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    active: boolean;
    sort_order: number;
    channels?: string[];
    service_level?: string;
    agent_jobs?: string[];
    success_fee_kind?: string | null;
    success_fee_cents?: number | null;
    success_fee_percent?: number | null;
    success_fee_cap_cents?: number | null;
}

/**
 * Sprint 30.2: where packages publish. The agency sets its own prices (no HQ minimum since 15C.1).
 * Sprint 15C.2: who does the work (service level) and the jobs an agent-assisted package includes.
 */
interface ChannelRules {
    channels: Record<string, string>;
    levels: Record<string, string>;
    jobs: Record<string, string>;
}

export const DEFAULT_RULES: ChannelRules = {
    channels: { sre: 'socialrealestate.ai', rea: 'realestate.com.au', domain: 'Domain', website: 'Our website' },
    levels: { diy: 'You sell it', assisted: 'Agent-assisted', full: 'Agent sells it' },
    jobs: {
        appraisal: 'Price appraisal',
        photos: 'Professional photos',
        copy: 'Write the ad',
        open_homes: 'Host open homes',
        private_inspections: 'Host private inspections',
        follow_up: 'Follow up buyers',
        negotiate: 'Negotiate offers',
        contract: 'Prepare the contract',
        settlement: 'See it through to settlement',
    },
};

export const LEVEL_HELP: Record<string, string> = {
    diy: 'You list and market the home; the seller runs inspections and talks to buyers.',
    assisted: 'Tick the jobs your agent does. The seller sees each one on the package.',
    full: 'Your agent does every job, from the appraisal to settlement.',
};

interface PackagesProps {
    packages: PackageRow[];
    missingTemplates: number;
    signupUrl: string;
    storefrontUrl: string;
    refundPolicy?: string;
    refundPolicies?: Record<string, string>;
    privateSelling?: boolean;
    channels?: Record<string, string>;
    levels?: Record<string, string>;
    jobs?: Record<string, string>;
    /** Sprint 15C.5: paid this month, by package id. */
    sales?: Record<number, { count: number; cents: number }>;
    starters?: { level: string; name: string; level_label: string }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const primary = 'bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const secondary = 'border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-5 text-sm font-semibold';

export function PackageForm({ initial, onDone, rules }: { initial: PackageRow | null; onDone: () => void; rules: ChannelRules }) {
    const form = useForm({
        name: initial?.name ?? '',
        summary: initial?.summary ?? '',
        price: initial ? String(initial.price_cents / 100) : '',
        is_addon: initial?.is_addon ?? false,
        billing_note: initial?.billing_note ?? 'Until sold',
        features: (initial?.features ?? ['']).join('\n'),
        highlighted: initial?.highlighted ?? false,
        active: initial?.active ?? true,
        sort_order: initial?.sort_order ?? 50,
        channels: initial?.channels ?? ['sre', 'website', 'rea', 'domain'], // socialrealestate.ai on by default (Sprint 38.1)
        service_level: initial?.service_level ?? 'assisted',
        agent_jobs: initial?.agent_jobs ?? [],
        // Sprint 15C.4: an optional fee when the home sells.
        success_fee_kind: initial?.success_fee_kind ?? '',
        success_fee: initial?.success_fee_cents ? String(initial.success_fee_cents / 100) : '',
        success_fee_percent: initial?.success_fee_percent ? String(initial.success_fee_percent) : '',
        success_fee_cap: initial?.success_fee_cap_cents ? String(initial.success_fee_cap_cents / 100) : '',
    });
    const toggleJob = (j: string, on: boolean) =>
        form.setData('agent_jobs', on ? [...form.data.agent_jobs.filter((x) => x !== j), j] : form.data.agent_jobs.filter((x) => x !== j));
    const toggleChannel = (c: string, on: boolean) =>
        form.setData('channels', on ? [...form.data.channels.filter((x) => x !== c), c] : form.data.channels.filter((x) => x !== c));
    form.transform((d) => ({ ...d, features: d.features.split('\n').filter((f) => f.trim() !== '') }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (initial) {
            form.put(`/agency/packages/${initial.id}`, options);
        } else {
            form.post('/agency/packages', options);
        }
    };
    const id = initial ? `p${initial.id}` : 'new';
    const errors = form.errors as Record<string, string | undefined>;

    // Side by side only when the form itself has room (it also opens inside the narrow package list):
    // container queries, not the window width (QA round 2, 19 Dec 2026).
    return (
        <div className="@container">
            <div className="grid gap-6 @3xl:grid-cols-[1fr_18rem]">
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <p className="font-medium">Step 1: Name and price</p>
                    <div className="grid gap-4 @md:grid-cols-[1fr_10rem]">
                        <div>
                            <label htmlFor={`${id}-name`} className="font-medium">
                                Name
                            </label>
                            <input
                                id={`${id}-name`}
                                className={field}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                            <InputError message={form.errors.name} className="mt-1" />
                        </div>
                        <div>
                            <label htmlFor={`${id}-price`} className="font-medium">
                                Price inc GST ($)
                            </label>
                            <input
                                id={`${id}-price`}
                                inputMode="decimal"
                                className={field}
                                value={form.data.price}
                                onChange={(e) => form.setData('price', e.target.value)}
                            />
                            <InputError message={form.errors.price} className="mt-1" />
                        </div>
                    </div>
                    {!form.data.is_addon && (
                        <fieldset>
                            <legend className="font-medium">Step 2: Who does the work</legend>
                            <div className="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                                {Object.entries(rules.levels).map(([key, label]) => (
                                    <label key={key} className="flex min-h-10 items-center gap-2">
                                        <input
                                            type="radio"
                                            name={`${id}-level`}
                                            className="size-4"
                                            checked={form.data.service_level === key}
                                            onChange={() => form.setData('service_level', key)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            <p className="text-brand-muted mt-1 text-sm">{LEVEL_HELP[form.data.service_level]}</p>
                            {form.data.service_level === 'assisted' && (
                                <div className="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-2">
                                    {Object.entries(rules.jobs).map(([key, label]) => (
                                        <label key={key} className="flex min-h-10 items-center gap-2">
                                            <input
                                                type="checkbox"
                                                className="size-4"
                                                checked={form.data.agent_jobs.includes(key)}
                                                onChange={(e) => toggleJob(key, e.target.checked)}
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                            )}
                        </fieldset>
                    )}
                    {!form.data.is_addon && (
                        <fieldset>
                            <legend className="font-medium">Step 3: Success fee when the home sells</legend>
                            <div className="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                                {[
                                    ['', 'None'],
                                    ['fixed', 'A set amount'],
                                    ['percent', 'A percentage of the sale price'],
                                ].map(([key, label]) => (
                                    <label key={key} className="flex min-h-10 items-center gap-2">
                                        <input
                                            type="radio"
                                            name={`${id}-fee`}
                                            className="size-4"
                                            checked={form.data.success_fee_kind === key}
                                            onChange={() => form.setData('success_fee_kind', key)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            {form.data.success_fee_kind === 'fixed' && (
                                <div className="mt-2 max-w-48">
                                    <label htmlFor={`${id}-fee-amount`} className="text-sm">
                                        Amount inc GST ($)
                                    </label>
                                    <input
                                        id={`${id}-fee-amount`}
                                        inputMode="decimal"
                                        className={field}
                                        value={form.data.success_fee}
                                        onChange={(e) => form.setData('success_fee', e.target.value)}
                                    />
                                    <InputError message={errors.success_fee} className="mt-1" />
                                </div>
                            )}
                            {form.data.success_fee_kind === 'percent' && (
                                <div className="mt-2 grid max-w-md gap-3 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor={`${id}-fee-percent`} className="text-sm">
                                            Percentage (inc GST)
                                        </label>
                                        <input
                                            id={`${id}-fee-percent`}
                                            inputMode="decimal"
                                            className={field}
                                            value={form.data.success_fee_percent}
                                            onChange={(e) => form.setData('success_fee_percent', e.target.value)}
                                        />
                                        <InputError message={errors.success_fee_percent} className="mt-1" />
                                    </div>
                                    <div>
                                        <label htmlFor={`${id}-fee-cap`} className="text-sm">
                                            Up to ($, optional)
                                        </label>
                                        <input
                                            id={`${id}-fee-cap`}
                                            inputMode="decimal"
                                            className={field}
                                            value={form.data.success_fee_cap}
                                            onChange={(e) => form.setData('success_fee_cap', e.target.value)}
                                        />
                                    </div>
                                </div>
                            )}
                            <p className="text-brand-muted mt-1 text-sm">
                                Shown on the package, and the seller agrees to it before paying. It is due only if the home sells.
                            </p>
                        </fieldset>
                    )}
                    {!form.data.is_addon && (
                        <fieldset>
                            <legend className="font-medium">Step 4: Where it's published</legend>
                            <div className="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                                {Object.entries(rules.channels).map(([key, label]) => (
                                    <label key={key} className="flex min-h-10 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={form.data.channels.includes(key)}
                                            onChange={(e) => toggleChannel(key, e.target.checked)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            <p className="text-brand-muted mt-1 text-sm">You set the price. Portal fees you pay are your own costs to cover.</p>
                        </fieldset>
                    )}
                    <div>
                        <label htmlFor={`${id}-summary`} className="font-medium">
                            Short description
                        </label>
                        <input
                            id={`${id}-summary`}
                            className={field}
                            value={form.data.summary}
                            onChange={(e) => form.setData('summary', e.target.value)}
                        />
                        <InputError message={form.errors.summary} className="mt-1" />
                    </div>
                    <div>
                        <label htmlFor={`${id}-features`} className="font-medium">
                            Step 5: Anything else included <span className="text-brand-muted font-normal">(optional, one per line)</span>
                        </label>
                        <textarea
                            id={`${id}-features`}
                            rows={4}
                            className={field}
                            value={form.data.features}
                            onChange={(e) => form.setData('features', e.target.value)}
                        />
                        <InputError message={errors.features ?? errors['features.0']} className="mt-1" />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor={`${id}-note`} className="font-medium">
                                Price note
                            </label>
                            <input
                                id={`${id}-note`}
                                className={field}
                                value={form.data.billing_note}
                                onChange={(e) => form.setData('billing_note', e.target.value)}
                            />
                            <InputError message={form.errors.billing_note} className="mt-1" />
                        </div>
                        <div>
                            <label htmlFor={`${id}-order`} className="font-medium">
                                Order on the page
                            </label>
                            <input
                                id={`${id}-order`}
                                type="number"
                                min={0}
                                max={999}
                                className={field}
                                value={form.data.sort_order}
                                onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                            />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-x-6 gap-y-2">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.is_addon}
                                onChange={(e) => form.setData('is_addon', e.target.checked)}
                            />
                            Add-on (bought on top of a package)
                        </label>
                        {!form.data.is_addon && (
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.highlighted}
                                    onChange={(e) => form.setData('highlighted', e.target.checked)}
                                />
                                Most popular
                            </label>
                        )}
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.active}
                                onChange={(e) => form.setData('active', e.target.checked)}
                            />
                            Shown to sellers
                        </label>
                    </div>
                    <div className="flex gap-3">
                        <button type="submit" disabled={form.processing} className={primary}>
                            {initial ? 'Save changes' : 'Add'}
                        </button>
                        <button type="button" className={secondary} onClick={onDone}>
                            Cancel
                        </button>
                    </div>
                </form>
                <PackagePreview data={form.data} />
            </div>
        </div>
    );
}

/**
 * Sprint 15C.5: the card exactly as sellers will see it, worked out by the server from the form as it
 * is now (the same lines sellers get, including the jobs and the success fee). Nothing is saved.
 */
export function PackagePreview({ data }: { data: Record<string, unknown> }) {
    const [card, setCard] = useState<SellerPackageData | null>(null);
    const body = JSON.stringify(data);
    useEffect(() => {
        const timer = window.setTimeout(() => {
            const d = JSON.parse(body) as Record<string, unknown>;
            const features = String(d.features ?? '')
                .split('\n')
                .filter((f) => f.trim() !== '');
            postJson<{ package: SellerPackageData }>('/agency/packages/preview', { ...d, features, price: d.price === '' ? '0' : d.price })
                .then((r) => setCard(r.package))
                .catch(() => setCard(null));
        }, 400);
        return () => window.clearTimeout(timer);
    }, [body]);

    return (
        <aside aria-label="Preview for sellers" className="@3xl:sticky @3xl:top-4 @3xl:self-start">
            <p className="mb-2 text-sm font-medium">What sellers will see</p>
            {card ? (
                <PackageCards packages={[card]} startUrl="#" />
            ) : (
                <p className="text-brand-muted text-sm">Fill in a name, a summary and a price to see the card.</p>
            )}
        </aside>
    );
}

/** The agency's own seller packages and add-ons, and the link and QR code that bring sellers in. */
export default function Packages({
    packages,
    missingTemplates,
    signupUrl,
    storefrontUrl,
    refundPolicy,
    refundPolicies,
    privateSelling = true,
    channels,
    levels,
    jobs,
    sales = {},
    starters = [],
}: PackagesProps) {
    const rules: ChannelRules = {
        channels: channels ?? DEFAULT_RULES.channels,
        levels: levels ?? DEFAULT_RULES.levels,
        jobs: jobs ?? DEFAULT_RULES.jobs,
    };
    const { flash } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [copied, setCopied] = useState(false);
    const qrLink = `${signupUrl}?utm_source=qr&utm_medium=print`;
    const svg = useMemo(() => qrSvg(qrLink, 'QR code for your seller sign-up page'), [qrLink]);
    const groups: [string, PackageRow[]][] = [
        ['Packages', packages.filter((p) => !p.is_addon)],
        ['Add-ons', packages.filter((p) => p.is_addon)],
    ];

    // A ready-made package or a copy opens straight away for its price and wording (PACK-01, 19 Dec 2026):
    // it used to be added quietly at the bottom, which looked as if nothing happened.
    useEffect(() => {
        if ((flash.status === 'starter-added' || flash.status === 'package-duplicated') && flash.id) {
            setEditing(flash.id);
            window.setTimeout(() => document.getElementById(`package-${flash.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50);
        }
    }, [flash.status, flash.id]);

    // Sprint 15C.5: Move up and Move down save the new order of that group.
    const move = (rows: PackageRow[], index: number, by: number) => {
        const ids = rows.map((r) => r.id);
        const [id] = ids.splice(index, 1);
        ids.splice(index + by, 0, id);
        router.put('/agency/packages/order', { ids }, { preserveScroll: true });
    };

    const download = () => {
        const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'seller-sign-up-qr.svg';
        a.click();
        URL.revokeObjectURL(url);
    };

    return (
        <BackOfficeShell area="agency" title="Packages and pricing">
            <PageHeader
                title="Packages and pricing"
                description="What sellers can buy on your storefront. Prices include GST; payments go straight to your Stripe account."
                actions={
                    <div className="flex flex-wrap gap-3">
                        <Link href="/agency/promo-codes" className={secondary}>
                            Promo codes
                        </Link>
                        <button type="button" className={primary} onClick={() => setEditing('new')}>
                            Add a package or add-on
                        </button>
                    </div>
                }
            />
            {(flash.status === 'starter-added' || flash.status === 'package-duplicated') && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    {flash.status === 'starter-added' ? 'Ready-made package added, hidden for now.' : 'Copy made, hidden for now.'} Check the price,
                    then switch it on.
                </p>
            )}
            {flash.status === 'templates-copied' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    SoldSolo's packages were added. Edit them to suit your agency.
                </p>
            )}

            <SectionCard title="Private selling" className="mb-5">
                {(flash.status === 'private-selling-on' || flash.status === 'private-selling-off') && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-3 rounded-xl px-4 py-3 text-sm font-medium">
                        {flash.status === 'private-selling-on' ? 'Sellers can now buy your packages.' : 'Your packages are hidden from sellers.'}
                    </p>
                )}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="max-w-2xl text-sm">
                        {privateSelling
                            ? 'On: sellers can buy your private-selling (agent-assisted) packages on your website. Sellers already on a package keep it either way.'
                            : 'Off: your website shows no packages, and sellers cannot buy one. Turn it on to offer private selling with your help.'}
                    </p>
                    <button
                        type="button"
                        className={privateSelling ? secondary : primary}
                        onClick={() =>
                            router.put('/agency/packages/private-selling', { private_selling_enabled: !privateSelling }, { preserveScroll: true })
                        }
                    >
                        {privateSelling ? 'Turn private selling off' : 'Turn private selling on'}
                    </button>
                </div>
            </SectionCard>

            <div className="grid gap-5 xl:grid-cols-[1.6fr_1fr]">
                <div className="space-y-5">
                    {editing === 'new' && (
                        <SectionCard title="New package or add-on">
                            <PackageForm initial={null} onDone={() => setEditing(null)} rules={rules} />
                        </SectionCard>
                    )}
                    {packages.length === 0 && (
                        <EmptyState icon={Package} title="No packages yet">
                            Start from SoldSolo's packages and change them to suit you.
                        </EmptyState>
                    )}
                    {starters.length > 0 && (
                        <div className="border-brand-line rounded-2xl border border-dashed bg-white p-4">
                            <p className="font-medium">Start from a ready-made package</p>
                            <p className="text-brand-muted text-sm">
                                One for each way of working. Each starts hidden so you can set your price first.
                            </p>
                            <div className="mt-3 flex flex-wrap gap-3">
                                {starters.map((st) => (
                                    <button
                                        key={st.level}
                                        type="button"
                                        className={secondary}
                                        onClick={() => router.post('/agency/packages/starters', { level: st.level }, { preserveScroll: true })}
                                    >
                                        {st.name} ({st.level_label})
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                    {missingTemplates > 0 && (
                        <div className="border-brand-line flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-dashed bg-white p-4">
                            <p>
                                {missingTemplates} of SoldSolo's packages and add-ons {missingTemplates === 1 ? 'is' : 'are'} not on your storefront.
                            </p>
                            <button
                                type="button"
                                className={secondary}
                                onClick={() => router.post('/agency/packages/templates', {}, { preserveScroll: true })}
                            >
                                Add them
                            </button>
                        </div>
                    )}
                    {groups.map(([title, rows]) =>
                        rows.length === 0 ? null : (
                            <SectionCard key={title} title={title}>
                                <ul className="divide-brand-line divide-y">
                                    {rows.map((p) => (
                                        <li key={p.id} id={`package-${p.id}`} className="scroll-mt-24 py-4">
                                            {editing === p.id ? (
                                                <PackageForm initial={p} onDone={() => setEditing(null)} rules={rules} />
                                            ) : (
                                                // Sprint 61.1 (QA v13): the actions always sit in one row under the details, so they line up on every package.
                                                <div className="grid gap-2">
                                                    <div className="min-w-0">
                                                        <p className="font-semibold">
                                                            {p.name} · {formatCentsExact(p.price_cents)}
                                                            <span className="text-brand-muted text-sm font-normal"> {p.billing_note}</span>
                                                        </p>
                                                        <p className="text-brand-muted text-sm">{p.summary}</p>
                                                        {!p.is_addon && (p.channels?.length ?? 0) > 0 && (
                                                            <p className="text-brand-muted text-sm">
                                                                Published on: {(p.channels ?? []).map((c) => rules.channels[c] ?? c).join(', ')}
                                                            </p>
                                                        )}
                                                        <div className="mt-1 flex flex-wrap gap-2">
                                                            {!p.is_addon && p.service_level && (
                                                                <StatusBadge tone="gray">
                                                                    {rules.levels[p.service_level] ?? p.service_level}
                                                                    {p.service_level === 'assisted' ? ` · ${(p.agent_jobs ?? []).length} jobs` : ''}
                                                                </StatusBadge>
                                                            )}
                                                            {p.highlighted && <StatusBadge tone="purple">Most popular</StatusBadge>}
                                                            {!p.active && <StatusBadge tone="gray">Hidden</StatusBadge>}
                                                        </div>
                                                        <p className="text-brand-muted mt-1 text-sm">
                                                            Sold this month: {sales[p.id]?.count ?? 0}
                                                            {sales[p.id] ? ` (${formatCentsExact(sales[p.id].cents)})` : ''}
                                                        </p>
                                                    </div>
                                                    <div className="border-brand-line flex flex-wrap gap-x-4 border-t pt-1">
                                                        {rows.indexOf(p) > 1 && (
                                                            <button
                                                                type="button"
                                                                className="text-brand-green min-h-10 text-sm font-medium underline"
                                                                aria-label={`Move ${p.name} to the top`}
                                                                onClick={() => move(rows, rows.indexOf(p), -rows.indexOf(p))}
                                                            >
                                                                Move to top
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            className="text-brand-green min-h-10 text-sm font-medium underline disabled:opacity-40"
                                                            aria-label={`Move ${p.name} up`}
                                                            disabled={rows.indexOf(p) === 0}
                                                            onClick={() => move(rows, rows.indexOf(p), -1)}
                                                        >
                                                            Move up
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="text-brand-green min-h-10 text-sm font-medium underline disabled:opacity-40"
                                                            aria-label={`Move ${p.name} down`}
                                                            disabled={rows.indexOf(p) === rows.length - 1}
                                                            onClick={() => move(rows, rows.indexOf(p), 1)}
                                                        >
                                                            Move down
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="text-brand-green min-h-10 text-sm font-medium underline"
                                                            aria-label={`Duplicate ${p.name}`}
                                                            onClick={() =>
                                                                router.post(`/agency/packages/${p.id}/duplicate`, {}, { preserveScroll: true })
                                                            }
                                                        >
                                                            Duplicate
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="text-brand-green min-h-10 text-sm font-medium underline"
                                                            aria-label={`Edit ${p.name}`}
                                                            onClick={() => setEditing(p.id)}
                                                        >
                                                            Edit
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="text-tone-red-fg min-h-10 text-sm font-medium underline"
                                                            aria-label={`Remove ${p.name}`}
                                                            onClick={() => {
                                                                if (window.confirm(`Remove ${p.name} from your storefront?`)) {
                                                                    router.delete(`/agency/packages/${p.id}`, { preserveScroll: true });
                                                                }
                                                            }}
                                                        >
                                                            Remove
                                                        </button>
                                                    </div>
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        ),
                    )}
                </div>

                <div className="space-y-5">
                    {refundPolicies && (
                        <SectionCard title="Refund policy">
                            <label htmlFor="refund-policy" className="text-sm">
                                Shown to sellers at checkout. You refund sellers in your own Stripe account.
                            </label>
                            <select
                                id="refund-policy"
                                className={field}
                                value={refundPolicy}
                                onChange={(e) =>
                                    router.put('/agency/packages/refund-policy', { refund_policy: e.target.value }, { preserveScroll: true })
                                }
                            >
                                {Object.entries(refundPolicies).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </SectionCard>
                    )}
                    <SectionCard title="Seller sign-up link" className="h-fit">
                        <p className="text-sm">
                            Share this link, or print the QR code on flyers and signboards. It opens your storefront's sign-up page.
                        </p>
                        <div className="mt-3 flex gap-2">
                            <input readOnly aria-label="Link to share" className={`${field} mt-0`} value={signupUrl} />
                            <button
                                type="button"
                                className={secondary}
                                onClick={() => {
                                    void navigator.clipboard?.writeText(signupUrl);
                                    setCopied(true);
                                }}
                            >
                                <Copy className="size-4" aria-hidden="true" /> {copied ? 'Copied' : 'Copy'}
                            </button>
                        </div>
                        <div className="mx-auto mt-5 w-48" dangerouslySetInnerHTML={{ __html: svg }} />
                        <div className="mt-4 flex flex-wrap justify-center gap-3">
                            <button type="button" className={secondary} onClick={download}>
                                <Download className="size-4" aria-hidden="true" /> Download QR code
                            </button>
                            <a
                                href={storefrontUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="text-brand-green inline-flex min-h-11 items-center text-sm font-medium underline"
                            >
                                View storefront
                            </a>
                        </div>
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}
