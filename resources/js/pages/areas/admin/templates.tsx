import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { price } from '@/pages/areas/agency/marketing/library';

type Template = {
    id: number;
    kind: string;
    kind_key: string;
    name: string;
    description: string | null;
    designer: string;
    price_cents: number;
    status: string;
    submitted_at: string | null;
    note: string | null;
};

type Props = {
    queue: Template[];
    published: Template[];
    designers: {
        id: number;
        business_name: string;
        email: string;
        website: string | null;
        about: string | null;
        status: string;
        stripe_status: string;
        reason: string | null;
    }[];
    sales: {
        id: number;
        template: string;
        agency: string;
        price_cents: number;
        designer_cents: number;
        status: string;
        invoice: string | null;
        date: string | null;
    }[];
    samples: { brands: { id: string; label: string }[]; listings: { id: string; label: string }[] };
    checks: string[];
};

const outline = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white';
const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

function ask(message: string): string | null {
    const reason = window.prompt(message);
    return reason !== null && reason.trim() !== '' ? reason.trim() : null;
}

/** Template review for the SoldSolo team (Sprint 12.3). */
export default function AdminTemplates({ queue, published, designers, sales, samples, checks }: Props) {
    const [open, setOpen] = useState<Template | null>(queue[0] ?? null);
    const [brand, setBrand] = useState(samples.brands[0]?.id ?? '');
    const [listing, setListing] = useState(samples.listings[0]?.id ?? '');
    const src = open ? `/admin/templates/${open.id}/preview?brand=${brand}&listing=${listing}` : '';
    const review = (t: Template, decision: string, note: string | null) =>
        router.post(`/admin/templates/${t.id}/review`, { decision, note }, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Design and templates">
            <PageHeader
                title="Design and templates"
                description="Review designers' templates before agencies see them, and look after designers and template sales."
                actions={
                    <span className="flex gap-4">
                        <a href="/admin/design-system" className="text-brand-green font-medium underline">
                            Design system
                        </a>
                        <a href="/admin/reel-music" className="text-brand-green font-medium underline">
                            Music for listing videos
                        </a>
                    </span>
                }
            />
            <FlashStatus />
            <StatStrip
                stats={[
                    { label: 'Waiting for review', value: queue.length, tone: queue.length > 0 ? 'alert' : 'normal' },
                    { label: 'In the library', value: published.length },
                    { label: 'Designers', value: designers.length },
                    { label: 'Templates sold', value: sales.length },
                ]}
            />
            <SectionCard title={`Waiting for review (${queue.length})`}>
                {queue.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing to review.</p>
                ) : (
                    <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
                        <ul className="space-y-2">
                            {queue.map((t) => (
                                <li key={t.id}>
                                    <button
                                        type="button"
                                        aria-pressed={open?.id === t.id}
                                        onClick={() => setOpen(t)}
                                        className={`w-full rounded-xl border p-3 text-left text-sm ${open?.id === t.id ? 'border-brand-ink' : 'border-brand-line'}`}
                                    >
                                        <span className="block font-medium">{t.name}</span>
                                        <span className="text-brand-muted block">
                                            {t.kind} · {t.designer} · {price(t.price_cents)}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                        {open && (
                            <div>
                                <p className="text-sm">{open.description}</p>
                                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                    <label className="block text-sm font-medium">
                                        Sample brand
                                        <select className={field} value={brand} onChange={(e) => setBrand(e.target.value)}>
                                            {samples.brands.map((b) => (
                                                <option key={b.id} value={b.id}>
                                                    {b.label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="block text-sm font-medium">
                                        Sample listing
                                        <select className={field} value={listing} onChange={(e) => setListing(e.target.value)}>
                                            {samples.listings.map((l) => (
                                                <option key={l.id} value={l.id}>
                                                    {l.label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                </div>
                                {open.kind_key === 'social' ? (
                                    <img
                                        src={src}
                                        alt={`Preview of ${open.name}`}
                                        className="border-brand-line mt-3 max-h-[60vh] rounded-xl border"
                                    />
                                ) : (
                                    <iframe
                                        key={src}
                                        src={src}
                                        title={`Preview of ${open.name}`}
                                        className="border-brand-line mt-3 h-[60vh] w-full rounded-xl border"
                                    />
                                )}
                                <fieldset className="mt-3">
                                    <legend className="text-sm font-medium">Check before publishing</legend>
                                    <ul className="text-brand-muted mt-1 list-disc pl-5 text-sm">
                                        {checks.map((c) => (
                                            <li key={c}>{c}</li>
                                        ))}
                                    </ul>
                                </fieldset>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <button type="button" className={solid} onClick={() => review(open, 'publish', null)}>
                                        Publish
                                    </button>
                                    <button
                                        type="button"
                                        className={outline}
                                        onClick={() => {
                                            const note = ask('What should the designer change?');
                                            if (note) {
                                                review(open, 'decline', note);
                                            }
                                        }}
                                    >
                                        Send back with a note
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </SectionCard>

            <SectionCard title="Designers" className="mt-6">
                <ul className="divide-y">
                    {designers.map((d) => (
                        <li key={d.id} className="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                            <span className="max-w-xl">
                                <span className="font-medium">{d.business_name}</span>
                                <span className="text-brand-muted">
                                    {' '}
                                    · {d.email} · {d.status} · payouts {d.stripe_status}
                                </span>
                                {d.website && (
                                    <a href={d.website} target="_blank" rel="noreferrer" className="text-brand-green ml-1 underline">
                                        portfolio<span className="sr-only"> (opens in a new tab)</span>
                                    </a>
                                )}
                                {d.about && <span className="mt-1 block">{d.about}</span>}
                            </span>
                            <span className="flex gap-2">
                                {d.status !== 'approved' && (
                                    <button
                                        type="button"
                                        className={solid}
                                        onClick={() => router.post(`/admin/designers/${d.id}`, { status: 'approved' }, { preserveScroll: true })}
                                    >
                                        Approve <span className="sr-only">{d.business_name}</span>
                                    </button>
                                )}
                                {d.status === 'applied' && (
                                    <button
                                        type="button"
                                        className={outline}
                                        onClick={() => {
                                            const reason = ask('Why is this application declined?');
                                            if (reason) {
                                                router.post(`/admin/designers/${d.id}`, { status: 'rejected', reason }, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Decline
                                    </button>
                                )}
                                {d.status === 'approved' && (
                                    <button
                                        type="button"
                                        className={outline}
                                        onClick={() => {
                                            const reason = ask('Why is this designer suspended? Their templates leave the library.');
                                            if (reason) {
                                                router.post(`/admin/designers/${d.id}`, { status: 'suspended', reason }, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Suspend
                                    </button>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            </SectionCard>

            <SectionCard title="In the library" className="mt-6">
                <ul className="divide-y">
                    {published.map((t) => (
                        <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <span>
                                <span className="font-medium">{t.name}</span>
                                <span className="text-brand-muted">
                                    {' '}
                                    · {t.kind} · {t.designer} · {price(t.price_cents)}
                                </span>
                            </span>
                            <button
                                type="button"
                                className={outline}
                                onClick={() => {
                                    const note = ask('Why is this template taken down? Agencies using it go back to their other templates.');
                                    if (note) {
                                        review(t, 'take_down', note);
                                    }
                                }}
                            >
                                Take down <span className="sr-only">{t.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </SectionCard>

            <SectionCard title="Template sales" className="mt-6">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="text-brand-muted">
                            <th className="py-1 font-medium">Date</th>
                            <th className="py-1 font-medium">Template</th>
                            <th className="py-1 font-medium">Agency</th>
                            <th className="py-1 font-medium">Price</th>
                            <th className="py-1 font-medium">Designer</th>
                            <th className="py-1 font-medium">Status</th>
                            <th className="py-1">
                                <span className="sr-only">Refund</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {sales.map((s) => (
                            <tr key={s.id} className="border-brand-line border-t">
                                <td className="py-1.5">{s.date}</td>
                                <td className="py-1.5">{s.template}</td>
                                <td className="py-1.5">{s.agency}</td>
                                <td className="py-1.5">{price(s.price_cents)}</td>
                                <td className="py-1.5">{price(s.designer_cents)}</td>
                                <td className="py-1.5">{s.status}</td>
                                <td className="py-1.5">
                                    {s.status === 'paid' && (
                                        <button
                                            type="button"
                                            className="text-tone-red-fg underline"
                                            onClick={() =>
                                                window.confirm('Refund this purchase in full?') &&
                                                router.post(`/admin/template-purchases/${s.id}/refund`, {}, { preserveScroll: true })
                                            }
                                        >
                                            Refund <span className="sr-only">{s.invoice}</span>
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </SectionCard>
        </BackOfficeShell>
    );
}
