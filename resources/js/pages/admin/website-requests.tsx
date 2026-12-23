import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';
import { requestTone } from '@/pages/areas/agency/website-requests';
import { type SharedData } from '@/types';

interface AdminRequest {
    id: string;
    agency: string;
    requester: string | null;
    title: string;
    details: string;
    page: string | null;
    urgent: boolean;
    status: string;
    status_label: string;
    quote_cents: number | null;
    quote_days: number | null;
    quote_note: string | null;
    screenshot: string | null;
    addon: string | null;
    created_at: string;
}

interface AddonRow {
    id: number;
    name: string;
    summary: string;
    price_cents: number;
    active: boolean;
    sold: number;
}

const input = 'border-brand-line mt-1 block min-h-10 w-full rounded-xl border bg-white px-3 text-sm';
const small = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-semibold';
const dark = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const statusText: Record<string, string> = {
    'request-quoted': 'Quote sent to the agency.',
    'request-started': 'Marked as in progress.',
    'request-done': "Done. We've emailed the agency.",
    'request-declined': "Declined. We've told the agency why.",
    'addon-created': 'Add-on created. Every agency can now buy it.',
    'addon-saved': 'Add-on saved.',
};

function QuoteForm({ r }: { r: AdminRequest }) {
    const form = useForm({
        price: r.quote_cents !== null ? String(r.quote_cents / 100) : '',
        days: r.quote_days ? String(r.quote_days) : '',
        note: r.quote_note ?? '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`/admin/website-requests/${r.id}/quote`, { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="mt-3 grid gap-3 sm:grid-cols-[8rem_8rem_1fr_auto] sm:items-end" aria-label={`Quote ${r.title}`}>
            <label className="text-sm font-medium">
                Price ($, before GST)
                <input className={input} inputMode="decimal" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />
                <InputError message={form.errors.price} />
            </label>
            <label className="text-sm font-medium">
                Working days
                <input className={input} inputMode="numeric" value={form.data.days} onChange={(e) => form.setData('days', e.target.value)} />
            </label>
            <label className="text-sm font-medium">
                Note to the agency
                <input className={input} value={form.data.note} maxLength={500} onChange={(e) => form.setData('note', e.target.value)} />
            </label>
            <button type="submit" className={dark} disabled={form.processing}>
                {r.status === 'quoted' ? 'Update quote' : 'Send quote'}
            </button>
        </form>
    );
}

function AddonForm({ r, onDone }: { r: AdminRequest; onDone: () => void }) {
    const form = useForm({ name: r.title, summary: r.details.slice(0, 300), price: r.quote_cents !== null ? String(r.quote_cents / 100) : '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/admin/website-requests/${r.id}/addon`, { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <form onSubmit={submit} className="bg-brand-cream mt-3 space-y-3 rounded-xl p-4" aria-label={`Offer ${r.title} to other agencies`}>
            <label className="block text-sm font-medium">
                Add-on name
                <input className={input} value={form.data.name} maxLength={80} onChange={(e) => form.setData('name', e.target.value)} />
                <InputError message={form.errors.name} />
            </label>
            <label className="block text-sm font-medium">
                What agencies get
                <textarea
                    className={input}
                    rows={3}
                    value={form.data.summary}
                    maxLength={300}
                    onChange={(e) => form.setData('summary', e.target.value)}
                />
                <InputError message={form.errors.summary} />
            </label>
            <label className="block max-w-40 text-sm font-medium">
                Price ($, before GST)
                <input className={input} inputMode="decimal" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />
                <InputError message={form.errors.price} />
            </label>
            <button type="submit" className={dark} disabled={form.processing}>
                Offer to every agency
            </button>
        </form>
    );
}

function AddonEditor({ a }: { a: AddonRow }) {
    const form = useForm({ name: a.name, summary: a.summary, price: String(a.price_cents / 100), active: a.active });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`/admin/website-addons/${a.id}`, { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="border-brand-line space-y-2 rounded-xl border p-4" aria-label={`${a.name} add-on`}>
            <p className="text-brand-muted text-sm">
                Bought by {a.sold} other agenc{a.sold === 1 ? 'y' : 'ies'}
            </p>
            <input aria-label="Name" className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            <textarea
                aria-label="Summary"
                className={input}
                rows={2}
                value={form.data.summary}
                onChange={(e) => form.setData('summary', e.target.value)}
            />
            <div className="flex flex-wrap items-center gap-3">
                <input
                    aria-label="Price ($)"
                    className={`${input} max-w-32`}
                    value={form.data.price}
                    onChange={(e) => form.setData('price', e.target.value)}
                />
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" className="size-4" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />
                    Offered
                </label>
                <button type="submit" className={small} disabled={form.processing}>
                    Save
                </button>
            </div>
        </form>
    );
}

/** HQ's queue of agencies' website change requests (Sprint 30.4). */
export default function AdminWebsiteRequests({ show, requests, addons }: { show: string; requests: AdminRequest[]; addons: AddonRow[] }) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [offering, setOffering] = useState<string | null>(null);
    const post = (url: string, data: Record<string, string> = {}) => router.post(url, data, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Website requests">
            <PageHeader title="Website requests" description="Agencies' paid website changes. Quote, then start work once it's paid." />
            <StatStrip
                stats={[
                    {
                        label: 'To quote',
                        value: requests.filter((r) => r.status === 'requested').length,
                        tone: requests.some((r) => r.status === 'requested') ? 'alert' : 'normal',
                    },
                    { label: 'Waiting on the agency', value: requests.filter((r) => r.status === 'quoted').length },
                    { label: 'Paid, to start', value: requests.filter((r) => r.status === 'paid').length },
                    { label: 'In progress', value: requests.filter((r) => r.status === 'in_progress').length },
                ]}
            />
            {flash.status && statusText[flash.status] && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl px-4 py-3 text-sm font-medium">
                    {statusText[flash.status]}
                </p>
            )}
            <InputError message={errors.request ?? errors.reason} className="mb-3" />
            <nav aria-label="Show" className="mb-4 flex gap-2">
                <Link href="/admin/website-requests" className={show === 'open' ? dark : small}>
                    Open
                </Link>
                <Link href="/admin/website-requests?show=all" className={show === 'all' ? dark : small}>
                    All
                </Link>
            </nav>
            <div className="grid gap-5 xl:grid-cols-[1.6fr_1fr]">
                <SectionCard title="Requests">
                    {requests.length === 0 ? (
                        <EmptyState icon={Wrench} title="Nothing waiting">
                            New requests from agencies appear here.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {requests.map((r) => (
                                <li key={r.id} className="py-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">
                                                {r.agency}: {r.title}
                                                {r.urgent && <span className="text-tone-red-fg text-sm font-normal"> · urgent</span>}
                                            </p>
                                            <p className="text-brand-muted text-sm">
                                                {r.requester ?? 'Someone'} · {new Date(r.created_at).toLocaleDateString('en-AU')}
                                                {r.page ? ` · ${r.page}` : ''}
                                                {r.addon ? ` · add-on: ${r.addon}` : ''}
                                                {r.quote_cents !== null ? ` · ${formatCentsExact(r.quote_cents)}` : ''}
                                            </p>
                                        </div>
                                        <StatusBadge tone={requestTone[r.status] ?? 'gray'}>{r.status_label}</StatusBadge>
                                    </div>
                                    <p className="mt-2 text-sm whitespace-pre-line">{r.details}</p>
                                    {r.screenshot && (
                                        <a
                                            href={r.screenshot}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-brand-green mt-1 inline-block text-sm underline"
                                        >
                                            Screenshot
                                        </a>
                                    )}
                                    {(r.status === 'requested' || r.status === 'quoted') && (
                                        <>
                                            <QuoteForm r={r} />
                                            <button
                                                type="button"
                                                className="text-tone-red-fg mt-2 min-h-10 text-sm underline"
                                                onClick={() => {
                                                    const reason = window.prompt('Why can’t we do this? The agency will see this.');
                                                    if (reason) post(`/admin/website-requests/${r.id}/decline`, { reason });
                                                }}
                                            >
                                                Decline
                                            </button>
                                        </>
                                    )}
                                    {r.status === 'paid' && (
                                        <button
                                            type="button"
                                            className={`${dark} mt-3`}
                                            onClick={() => post(`/admin/website-requests/${r.id}/start`)}
                                        >
                                            Start work
                                        </button>
                                    )}
                                    {(r.status === 'paid' || r.status === 'in_progress') && (
                                        <button
                                            type="button"
                                            className={`${small} mt-3 ml-2`}
                                            onClick={() => {
                                                const note = window.prompt('A note for the agency (optional):') ?? '';
                                                post(`/admin/website-requests/${r.id}/done`, { note });
                                            }}
                                        >
                                            Mark done
                                        </button>
                                    )}
                                    {r.status === 'done' && !r.addon && offering !== r.id && (
                                        <button type="button" className={`${small} mt-3`} onClick={() => setOffering(r.id)}>
                                            Offer to other agencies
                                        </button>
                                    )}
                                    {offering === r.id && <AddonForm r={r} onDone={() => setOffering(null)} />}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="Add-ons for every agency">
                    {addons.length === 0 ? (
                        <p className="text-brand-muted text-sm">None yet. Finish a request, then offer it to other agencies.</p>
                    ) : (
                        <div className="space-y-3">
                            {addons.map((a) => (
                                <AddonEditor key={a.id} a={a} />
                            ))}
                        </div>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
