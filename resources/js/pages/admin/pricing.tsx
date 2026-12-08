import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';

interface PlanRow {
    id: number;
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
    active: boolean;
}

interface PackageRow {
    id: number;
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    active: boolean;
}

interface PricingProps {
    plans: PlanRow[];
    packages: PackageRow[];
    savings: { commission_rate: number; compare_package: string };
}

const input =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 outline-none focus-visible:ring-2';

const statusText: Record<string, string> = {
    'plan-saved': 'Agency plan saved.',
    'package-saved': 'Seller package saved.',
    'savings-saved': 'Savings calculator saved.',
};

function lines(text: string): string[] {
    return text
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: React.ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            {children}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

function Toggles({
    id,
    highlighted,
    active,
    set,
}: {
    id: string;
    highlighted: boolean;
    active: boolean;
    set: (k: 'highlighted' | 'active', v: boolean) => void;
}) {
    return (
        <div className="flex flex-wrap gap-5 text-sm">
            <label htmlFor={`${id}-hi`} className="inline-flex items-center gap-2">
                <input
                    id={`${id}-hi`}
                    type="checkbox"
                    className="size-4"
                    checked={highlighted}
                    onChange={(e) => set('highlighted', e.target.checked)}
                />
                Highlight as most popular
            </label>
            <label htmlFor={`${id}-on`} className="inline-flex items-center gap-2">
                <input id={`${id}-on`} type="checkbox" className="size-4" checked={active} onChange={(e) => set('active', e.target.checked)} />
                Shown on the site
            </label>
        </div>
    );
}

function PlanEditor({ plan }: { plan: PlanRow }) {
    const id = `plan-${plan.slug}`;
    const { data, setData, transform, put, processing, errors } = useForm({
        name: plan.name,
        summary: plan.summary,
        monthly_price: String(plan.monthly_price_cents / 100),
        yearly_price: String(plan.yearly_price_cents / 100),
        trial_days: String(plan.trial_days),
        max_offices: plan.max_offices === null ? '' : String(plan.max_offices),
        max_members: plan.max_members === null ? '' : String(plan.max_members),
        features: plan.features.join('\n'),
        highlighted: plan.highlighted,
        active: plan.active,
    });

    transform((d) => ({ ...d, features: lines(d.features), max_offices: d.max_offices || null, max_members: d.max_members || null }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/admin/pricing/plans/${plan.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-brand-line space-y-3 rounded-xl border p-4" aria-label={`${plan.name} plan`}>
            <div className="flex items-center justify-between">
                <h3 className="font-semibold">
                    {plan.name} · {formatCents(plan.monthly_price_cents)}/month
                </h3>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`${id}-name`} label="Name" error={errors.name}>
                    <input id={`${id}-name`} className={input} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                </Field>
                <Field id={`${id}-summary`} label="Short description" error={errors.summary}>
                    <input id={`${id}-summary`} className={input} value={data.summary} onChange={(e) => setData('summary', e.target.value)} />
                </Field>
                <Field id={`${id}-m`} label="Monthly price ($, incl. GST)" error={errors.monthly_price}>
                    <input
                        id={`${id}-m`}
                        inputMode="decimal"
                        className={input}
                        value={data.monthly_price}
                        onChange={(e) => setData('monthly_price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-y`} label="Yearly price ($, incl. GST)" error={errors.yearly_price}>
                    <input
                        id={`${id}-y`}
                        inputMode="decimal"
                        className={input}
                        value={data.yearly_price}
                        onChange={(e) => setData('yearly_price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-t`} label="Free trial (days)" error={errors.trial_days}>
                    <input
                        id={`${id}-t`}
                        inputMode="numeric"
                        className={input}
                        value={data.trial_days}
                        onChange={(e) => setData('trial_days', e.target.value)}
                    />
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field id={`${id}-o`} label="Offices (empty = unlimited)" error={errors.max_offices}>
                        <input
                            id={`${id}-o`}
                            inputMode="numeric"
                            className={input}
                            value={data.max_offices}
                            onChange={(e) => setData('max_offices', e.target.value)}
                        />
                    </Field>
                    <Field id={`${id}-u`} label="Team (empty = unlimited)" error={errors.max_members}>
                        <input
                            id={`${id}-u`}
                            inputMode="numeric"
                            className={input}
                            value={data.max_members}
                            onChange={(e) => setData('max_members', e.target.value)}
                        />
                    </Field>
                </div>
            </div>
            <Field id={`${id}-f`} label="Features (one per line)" error={errors.features}>
                <textarea id={`${id}-f`} rows={6} className={input} value={data.features} onChange={(e) => setData('features', e.target.value)} />
            </Field>
            <Toggles id={id} highlighted={data.highlighted} active={data.active} set={(k, v) => setData(k, v)} />
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save {plan.name}
            </button>
        </form>
    );
}

function PackageEditor({ pkg }: { pkg: PackageRow }) {
    const id = `pkg-${pkg.slug}`;
    const { data, setData, transform, put, processing, errors } = useForm({
        name: pkg.name,
        summary: pkg.summary,
        price: String(pkg.price_cents / 100),
        billing_note: pkg.billing_note,
        features: pkg.features.join('\n'),
        highlighted: pkg.highlighted,
        active: pkg.active,
    });

    transform((d) => ({ ...d, features: lines(d.features) }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/admin/pricing/packages/${pkg.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-brand-line space-y-3 rounded-xl border p-4" aria-label={`${pkg.name} package`}>
            <h3 className="font-semibold">
                {pkg.name} · {formatCents(pkg.price_cents)}
            </h3>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`${id}-name`} label="Name" error={errors.name}>
                    <input id={`${id}-name`} className={input} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                </Field>
                <Field id={`${id}-p`} label="Price ($, incl. GST)" error={errors.price}>
                    <input
                        id={`${id}-p`}
                        inputMode="decimal"
                        className={input}
                        value={data.price}
                        onChange={(e) => setData('price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-summary`} label="Short description" error={errors.summary}>
                    <input id={`${id}-summary`} className={input} value={data.summary} onChange={(e) => setData('summary', e.target.value)} />
                </Field>
                <Field id={`${id}-b`} label="Billing note" error={errors.billing_note}>
                    <input id={`${id}-b`} className={input} value={data.billing_note} onChange={(e) => setData('billing_note', e.target.value)} />
                </Field>
            </div>
            <Field id={`${id}-f`} label="Features (one per line)" error={errors.features}>
                <textarea id={`${id}-f`} rows={5} className={input} value={data.features} onChange={(e) => setData('features', e.target.value)} />
            </Field>
            <Toggles id={id} highlighted={data.highlighted} active={data.active} set={(k, v) => setData(k, v)} />
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save {pkg.name}
            </button>
        </form>
    );
}

function SavingsEditor({ savings, packages }: { savings: PricingProps['savings']; packages: PackageRow[] }) {
    const { data, setData, put, processing, errors } = useForm({
        commission_percent: String(Math.round(savings.commission_rate * 10000) / 100),
        compare_package: savings.compare_package,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/savings', { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <Field id="commission" label="Typical agent commission (%)" error={errors.commission_percent}>
                <input
                    id="commission"
                    inputMode="decimal"
                    className={input}
                    value={data.commission_percent}
                    onChange={(e) => setData('commission_percent', e.target.value)}
                />
            </Field>
            <Field id="compare" label="Compare against package" error={errors.compare_package}>
                <select id="compare" className={input} value={data.compare_package} onChange={(e) => setData('compare_package', e.target.value)}>
                    {packages.map((p) => (
                        <option key={p.slug} value={p.slug}>
                            {p.name}
                        </option>
                    ))}
                </select>
            </Field>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save calculator
            </button>
        </form>
    );
}

/** Super admin: agency plans, seller packages and the savings calculator. */
export default function Pricing({ plans, packages, savings }: PricingProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="admin" title="Plans and pricing">
            <PageHeader title="Plans and pricing" description="Changes show on the public sites straight away and are recorded in the audit trail." />
            {flash.status && statusText[flash.status] && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl px-4 py-3 text-sm font-medium">
                    {statusText[flash.status]}
                </p>
            )}
            <div className="space-y-5">
                <SectionCard title="Agency plans (soldly.com.au)">
                    <div className="grid gap-4 xl:grid-cols-3">
                        {plans.map((plan) => (
                            <PlanEditor key={plan.id} plan={plan} />
                        ))}
                    </div>
                </SectionCard>
                <SectionCard title="Seller packages (Soldly's own storefront)">
                    <div className="grid gap-4 xl:grid-cols-2">
                        {packages.map((pkg) => (
                            <PackageEditor key={pkg.id} pkg={pkg} />
                        ))}
                    </div>
                </SectionCard>
                <SectionCard title="Savings calculator">
                    <SavingsEditor savings={savings} packages={packages} />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
