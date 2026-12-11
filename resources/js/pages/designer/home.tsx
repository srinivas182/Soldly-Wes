import { router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { price } from '@/pages/areas/agency/marketing/library';

type Props = {
    designer: {
        business_name: string;
        status: string;
        reason: string | null;
        share: number;
        stripe_status: string;
        payouts: boolean;
        can_sell_paid: boolean;
    };
    templates: {
        id: number;
        kind: string;
        name: string;
        status: string;
        price_cents: number;
        note: string | null;
        installs: number;
        rating: number | null;
        ratings: number;
    }[];
    sales: { id: number; template: string; status: string; price_cents: number; earned_cents: number; date: string | null }[];
    earned_cents: number;
    kinds: { key: string; label: string }[];
    maxPrice: number;
};

type NewTemplate = { kind: string; name: string; description: string; style: string; price: number };

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const statusLabel: Record<string, string> = { draft: 'Draft', in_review: 'In review', published: 'In the library', rejected: 'Needs changes' };

/** The designer's home (Sprint 12.3): application status, payouts, templates and earnings. */
export default function DesignerHome({ designer, templates, sales, earned_cents, kinds, maxPrice }: Props) {
    const form = useForm<NewTemplate>({ kind: kinds[0]?.key ?? 'brochure', name: '', description: '', style: '', price: 0 });
    const create: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/designer/templates');
    };
    const approved = designer.status === 'approved';

    return (
        <BackOfficeShell area="designer" title="My templates">
            <PageHeader
                title={designer.business_name}
                description={`You keep ${designer.share}% of each sale. SoldSolo reviews every template before agencies see it.`}
            />
            <FlashStatus />
            {designer.status === 'applied' && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-xl p-3 text-sm">
                    We're looking at your application. You'll get an email when it's decided.
                </p>
            )}
            {(designer.status === 'rejected' || designer.status === 'suspended') && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mb-5 rounded-xl p-3 text-sm">
                    {designer.status === 'rejected' ? "Your application wasn't approved" : 'Your designer account is suspended'}
                    {designer.reason ? `: ${designer.reason}` : '.'}
                </p>
            )}
            {approved && (
                <div className="grid gap-6 lg:grid-cols-2">
                    <SectionCard title="Payouts">
                        <p className="text-sm">
                            {designer.can_sell_paid
                                ? 'Payouts are set up with Stripe. Your share of each sale is paid to your bank account.'
                                : "To sell paid templates, set up payouts with Stripe. Free templates don't need this."}
                        </p>
                        {!designer.can_sell_paid && (
                            <button
                                type="button"
                                className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                onClick={() => router.post('/designer/payouts')}
                            >
                                {designer.stripe_status === 'none' ? 'Set up payouts' : 'Finish setting up payouts'}
                            </button>
                        )}
                        <p className="mt-3 text-sm">
                            Earned so far: <span className="font-semibold">{price(earned_cents).replace('Free', '$0')}</span>
                        </p>
                    </SectionCard>
                    <SectionCard title="Start a template">
                        <form onSubmit={create} noValidate className="space-y-3">
                            <label className="block text-sm font-medium">
                                Piece
                                <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                    {kinds.map((k) => (
                                        <option key={k.key} value={k.key}>
                                            {k.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block text-sm font-medium">
                                Name
                                <input
                                    className={field}
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    maxLength={80}
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="block text-sm font-medium">
                                Short description
                                <input
                                    className={field}
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    maxLength={300}
                                />
                                <InputError message={form.errors.description} />
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium">
                                    Style <span className="text-brand-muted font-normal">(optional)</span>
                                    <input
                                        className={field}
                                        value={form.data.style}
                                        onChange={(e) => form.setData('style', e.target.value)}
                                        maxLength={40}
                                        placeholder="Minimal"
                                    />
                                </label>
                                <label className="block text-sm font-medium">
                                    Price in dollars, GST included
                                    <input
                                        className={field}
                                        type="number"
                                        min={0}
                                        max={maxPrice}
                                        value={form.data.price}
                                        onChange={(e) => form.setData('price', Number(e.target.value))}
                                    />
                                    <InputError message={form.errors.price} />
                                </label>
                            </div>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Start designing
                            </button>
                        </form>
                    </SectionCard>
                </div>
            )}
            {templates.length > 0 && (
                <SectionCard title="Your templates" className="mt-6">
                    <ul className="divide-y">
                        {templates.map((t) => (
                            <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                <span>
                                    <span className="font-medium">{t.name}</span>
                                    <span className="text-brand-muted">
                                        {' '}
                                        · {t.kind} · {price(t.price_cents)} · {statusLabel[t.status] ?? t.status}
                                        {t.status === 'published' &&
                                            ` · added by ${t.installs}${t.rating !== null ? ` · ${t.rating}/5 from ${t.ratings}` : ''}`}
                                    </span>
                                    {t.note && t.status === 'rejected' && <span className="text-tone-amber-fg block">SoldSolo's note: {t.note}</span>}
                                </span>
                                {t.status === 'draft' || t.status === 'rejected' ? (
                                    <a
                                        href={`/designer/templates/${t.id}`}
                                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                                    >
                                        Edit <span className="sr-only">{t.name}</span>
                                    </a>
                                ) : (
                                    <button
                                        type="button"
                                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                                        onClick={() => router.post(`/designer/templates/${t.id}/copy`)}
                                    >
                                        New version <span className="sr-only">of {t.name}</span>
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {sales.length > 0 && (
                <SectionCard title="Sales" className="mt-6">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted">
                                <th className="py-1 font-medium">Date</th>
                                <th className="py-1 font-medium">Template</th>
                                <th className="py-1 font-medium">Price</th>
                                <th className="py-1 font-medium">Your share</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sales.map((s) => (
                                <tr key={s.id} className="border-brand-line border-t">
                                    <td className="py-1.5">{s.date}</td>
                                    <td className="py-1.5">{s.template}</td>
                                    <td className="py-1.5">{price(s.price_cents)}</td>
                                    <td className="py-1.5">
                                        {s.status === 'refunded' ? 'Refunded' : s.status === 'pending' ? 'Not paid' : price(s.earned_cents)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
