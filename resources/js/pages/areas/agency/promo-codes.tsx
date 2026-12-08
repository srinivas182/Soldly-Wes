import { router, useForm, usePage } from '@inertiajs/react';
import { Ticket } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Code {
    id: number;
    code: string;
    description: string | null;
    label: string;
    package_slugs: string[];
    max_uses: number | null;
    uses: number;
    expires_at: string | null;
    active: boolean;
    usable: boolean;
}

interface PromoCodesProps {
    codes: Code[];
    packages: { slug: string; name: string }[];
    area: 'agency' | 'admin';
    base: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

/** Promo codes for seller packages: $ or % off, optional expiry, use limit and packages. */
export default function PromoCodes({ codes, packages, area, base }: PromoCodesProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        code: '',
        description: '',
        kind: 'percent',
        value: '',
        package_slugs: [] as string[],
        max_uses: '',
        expires_at: '',
    });
    const names = Object.fromEntries(packages.map((p) => [p.slug, p.name]));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const toggle = (slug: string) =>
        form.setData(
            'package_slugs',
            form.data.package_slugs.includes(slug) ? form.data.package_slugs.filter((s) => s !== slug) : [...form.data.package_slugs, slug],
        );

    return (
        <BackOfficeShell area={area} title="Promo codes">
            <PageHeader title="Promo codes" description="Discounts sellers enter at checkout." />
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="Your codes">
                    {codes.length === 0 ? (
                        <EmptyState icon={Ticket} title="No promo codes yet">
                            Create one for a campaign, a partner or a referral.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {codes.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-mono font-semibold">
                                            {c.code} <span className="font-sans font-normal">· {c.label}</span>
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            {c.package_slugs.length ? c.package_slugs.map((s) => names[s] ?? s).join(', ') : 'All packages'} · used{' '}
                                            {c.uses}
                                            {c.max_uses !== null ? ` of ${c.max_uses}` : ''} times
                                            {c.expires_at
                                                ? ` · ends ${new Date(c.expires_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' })}`
                                                : ''}
                                        </p>
                                        {c.description && <p className="text-brand-muted text-sm">{c.description}</p>}
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <StatusBadge tone={c.usable ? 'green' : 'gray'}>{c.usable ? 'Live' : c.active ? 'Ended' : 'Off'}</StatusBadge>
                                        <button
                                            type="button"
                                            className="text-brand-green min-h-10 text-sm font-medium underline"
                                            aria-label={`${c.active ? 'Turn off' : 'Turn on'} ${c.code}`}
                                            onClick={() => router.patch(`${base}/${c.id}`, { active: !c.active }, { preserveScroll: true })}
                                        >
                                            {c.active ? 'Turn off' : 'Turn on'}
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="New promo code" className="h-fit">
                    <form onSubmit={submit} className="space-y-4" noValidate>
                        <div>
                            <label htmlFor="promo-code" className="font-medium">
                                Code
                            </label>
                            <input
                                id="promo-code"
                                className={`${field} font-mono uppercase`}
                                value={form.data.code}
                                onChange={(e) => form.setData('code', e.target.value)}
                            />
                            <InputError message={form.errors.code} className="mt-1" />
                        </div>
                        <fieldset>
                            <legend className="font-medium">Discount</legend>
                            <div className="mt-1.5 flex gap-2">
                                <select
                                    aria-label="Discount type"
                                    className="border-brand-line rounded-xl border bg-white px-3"
                                    value={form.data.kind}
                                    onChange={(e) => form.setData('kind', e.target.value)}
                                >
                                    <option value="percent">% off</option>
                                    <option value="amount">$ off</option>
                                </select>
                                <input
                                    aria-label={form.data.kind === 'percent' ? 'Percent off' : 'Dollars off'}
                                    inputMode="decimal"
                                    className="border-brand-line focus-visible:ring-brand-green block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2"
                                    value={form.data.value}
                                    onChange={(e) => form.setData('value', e.target.value)}
                                />
                            </div>
                            <InputError message={form.errors.value} className="mt-1" />
                        </fieldset>
                        <fieldset>
                            <legend className="font-medium">Applies to</legend>
                            <p className="text-brand-muted text-sm">Leave all unticked for every package.</p>
                            <div className="mt-2 grid gap-1 sm:grid-cols-2">
                                {packages.map((p) => (
                                    <label key={p.slug} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={form.data.package_slugs.includes(p.slug)}
                                            onChange={() => toggle(p.slug)}
                                        />
                                        {p.name}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="promo-max" className="font-medium">
                                    Use limit <span className="text-brand-muted font-normal">(optional)</span>
                                </label>
                                <input
                                    id="promo-max"
                                    type="number"
                                    min={1}
                                    className={field}
                                    value={form.data.max_uses}
                                    onChange={(e) => form.setData('max_uses', e.target.value)}
                                />
                                <InputError message={form.errors.max_uses} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="promo-expires" className="font-medium">
                                    Ends <span className="text-brand-muted font-normal">(optional)</span>
                                </label>
                                <input
                                    id="promo-expires"
                                    type="date"
                                    className={field}
                                    value={form.data.expires_at}
                                    onChange={(e) => form.setData('expires_at', e.target.value)}
                                />
                                <InputError message={form.errors.expires_at} className="mt-1" />
                            </div>
                        </div>
                        <div>
                            <label htmlFor="promo-description" className="font-medium">
                                Note for your team <span className="text-brand-muted font-normal">(optional)</span>
                            </label>
                            <input
                                id="promo-description"
                                className={field}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Create code
                        </button>
                        {flash.status === 'promo-created' && (
                            <p role="status" className="text-tone-green-fg text-sm">
                                Promo code created.
                            </p>
                        )}
                    </form>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
