import { router, useForm, usePage } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Tone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';
import { gstOn } from '@/lib/plan-pricing';
import { type SharedData } from '@/types';

export interface RequestRow {
    id: string;
    title: string;
    details: string;
    page: string | null;
    urgent: boolean;
    status: string;
    status_label: string;
    quote_cents: number | null;
    quote_days: number | null;
    quote_note: string | null;
    done_note?: string | null;
    screenshot: string | null;
    created_at: string;
}

interface AddonRow {
    id: number;
    name: string;
    summary: string;
    price_cents: number;
    owned: boolean;
}

interface Props {
    requests: RequestRow[];
    addons: AddonRow[];
    returned: string | null;
}

export const requestTone: Record<string, Tone> = {
    requested: 'gray',
    quoted: 'orange',
    paid: 'blue',
    in_progress: 'purple',
    done: 'green',
    declined: 'red',
    cancelled: 'gray',
};
const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const primary = 'bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const secondary = 'border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-5 text-sm font-semibold';
const statusText: Record<string, string> = {
    'request-sent': "Sent. We'll reply with a price, usually within one working day.",
    'request-cancelled': 'Request cancelled.',
};

function NewRequest() {
    const form = useForm<{ title: string; details: string; page: string; urgent: boolean; screenshot: File | null }>({
        title: '',
        details: '',
        page: '',
        urgent: false,
        screenshot: null,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/agency/website/requests', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <label className="block font-medium">
                What do you want changed?
                <input className={field} value={form.data.title} maxLength={120} onChange={(e) => form.setData('title', e.target.value)} />
                <InputError message={form.errors.title} className="mt-1" />
            </label>
            <label className="block font-medium">
                Details
                <textarea
                    className={field}
                    rows={5}
                    value={form.data.details}
                    maxLength={5000}
                    placeholder="What should it look like or do? Add links to examples you like."
                    onChange={(e) => form.setData('details', e.target.value)}
                />
                <InputError message={form.errors.details} className="mt-1" />
            </label>
            <label className="block font-medium">
                Which page? <span className="text-brand-muted font-normal">(optional)</span>
                <input
                    className={field}
                    value={form.data.page}
                    maxLength={160}
                    placeholder="For example, /about"
                    onChange={(e) => form.setData('page', e.target.value)}
                />
            </label>
            <label className="block font-medium">
                Screenshot <span className="text-brand-muted font-normal">(optional)</span>
                <input
                    type="file"
                    accept="image/*"
                    className="mt-1.5 block text-sm"
                    onChange={(e) => form.setData('screenshot', e.target.files?.[0] ?? null)}
                />
                <InputError message={form.errors.screenshot} className="mt-1" />
            </label>
            <label className="flex min-h-10 items-center gap-2">
                <input type="checkbox" className="size-4" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} />
                It's urgent
            </label>
            <button type="submit" className={primary} disabled={form.processing}>
                Ask for a quote
            </button>
            <p className="text-brand-muted text-sm">Asking is free. You see the price before anything is done, and pay only if you approve it.</p>
        </form>
    );
}

/** Website changes (Sprint 30.4): ask, see the quote, approve and pay; buy ready-made add-ons. */
export default function WebsiteRequests({ requests, addons, returned }: Props) {
    const { flash, errors, gstPercent = 0 } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState(false);
    const post = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <BackOfficeShell area="agency" title="Website changes">
            <PageHeader
                title="Website changes"
                description="Ask us for a change to your website. You approve the price first. Prices are before GST; GST is added when you pay."
            />
            {returned === 'done' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Thanks, payment received. Your change is in our queue; we'll email you when it's done.
                </p>
            )}
            {flash.status && statusText[flash.status] && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    {statusText[flash.status]}
                </p>
            )}
            <InputError message={errors.request ?? errors.addon} className="mb-4" />

            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="Your requests">
                    {requests.length === 0 ? (
                        <EmptyState icon={Wrench} title="No requests yet">
                            Ask for a change with the form, and we'll send you a price.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {requests.map((r) => (
                                <li key={r.id} className="py-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">
                                                {r.title}
                                                {r.urgent && <span className="text-tone-red-fg text-sm font-normal"> · urgent</span>}
                                            </p>
                                            <p className="text-brand-muted text-sm">
                                                Asked {new Date(r.created_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}
                                                {r.page ? ` · ${r.page}` : ''}
                                            </p>
                                        </div>
                                        <StatusBadge tone={requestTone[r.status] ?? 'gray'}>{r.status_label}</StatusBadge>
                                    </div>
                                    {r.status === 'quoted' && r.quote_cents !== null && (
                                        <div className="bg-brand-cream mt-3 rounded-xl p-4">
                                            <p className="font-semibold">
                                                Quote: {formatCentsExact(r.quote_cents)}
                                                {gstPercent > 0 ? ' + GST' : ''}
                                                {r.quote_days ? `, about ${r.quote_days} working days after you pay` : ''}
                                            </p>
                                            {r.quote_note && <p className="mt-1 text-sm">{r.quote_note}</p>}
                                            <div className="mt-3 flex flex-wrap gap-3">
                                                <button
                                                    type="button"
                                                    className={primary}
                                                    disabled={busy}
                                                    onClick={() => post(`/agency/website/requests/${r.id}/pay`)}
                                                >
                                                    Approve and pay {formatCentsExact(r.quote_cents + gstOn(r.quote_cents, gstPercent))}
                                                </button>
                                                <button
                                                    type="button"
                                                    className={secondary}
                                                    disabled={busy}
                                                    onClick={() => post(`/agency/website/requests/${r.id}/cancel`)}
                                                >
                                                    No thanks
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                    {r.status === 'requested' && (
                                        <button
                                            type="button"
                                            className="text-brand-muted mt-2 min-h-10 text-sm underline"
                                            disabled={busy}
                                            onClick={() => post(`/agency/website/requests/${r.id}/cancel`)}
                                        >
                                            Cancel request
                                        </button>
                                    )}
                                    {r.status === 'declined' && r.quote_note && <p className="mt-2 text-sm">{r.quote_note}</p>}
                                    {r.status === 'done' && r.done_note && <p className="mt-2 text-sm">{r.done_note}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <div className="space-y-5">
                    <SectionCard title="Ask for a change">
                        <NewRequest />
                    </SectionCard>
                    {addons.length > 0 && (
                        <SectionCard title="Ready-made add-ons">
                            <ul className="space-y-3">
                                {addons.map((a) => (
                                    <li key={a.id} className="border-brand-line rounded-xl border p-4">
                                        <p className="font-semibold">
                                            {a.name} · {formatCentsExact(a.price_cents)}
                                        </p>
                                        <p className="text-brand-muted text-sm">{a.summary}</p>
                                        {a.owned ? (
                                            <p className="text-brand-green mt-2 text-sm font-semibold">You have this</p>
                                        ) : (
                                            <button
                                                type="button"
                                                className={`${secondary} mt-3`}
                                                disabled={busy}
                                                onClick={() => post(`/agency/website/addons/${a.id}/buy`)}
                                            >
                                                Buy {a.name}
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                </div>
            </div>
        </BackOfficeShell>
    );
}
