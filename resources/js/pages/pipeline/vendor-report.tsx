import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type ReportFigures, ReportFiguresList } from '@/components/soldly/report-figures';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Recipient = { name: string; email: string };

interface VendorReportProps {
    area: 'agency' | 'agent';
    listing: { id: string; address: string };
    included: boolean;
    settings: { frequency: string; recipients: Recipient[]; held: boolean; note: string | null; last_sent_at: string | null };
    preview: ReportFigures;
    sent: (ReportFigures & { sent_to: string[] })[];
    vendor_url: string;
    ai: boolean;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

/** The vendor report for one listing: who, how often, this week's note, hold or send now. */
export default function VendorReport({ area, listing, included, settings, preview, sent, vendor_url, ai }: VendorReportProps) {
    const form = useForm({
        frequency: settings.frequency,
        recipients: settings.recipients as Recipient[],
        held: settings.held,
        note: settings.note ?? '',
    });
    const [drafting, setDrafting] = useState(false);
    const [draftError, setDraftError] = useState<string | null>(null);
    const errors = form.errors as Record<string, string>;
    const setRecipient = (i: number, key: keyof Recipient, v: string) =>
        form.setData(
            'recipients',
            form.data.recipients.map((r, n) => (n === i ? { ...r, [key]: v } : r)),
        );
    const draft = async () => {
        setDrafting(true);
        setDraftError(null);
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const response = await fetch(`/${area}/listings/${listing.id}/vendor-report/draft`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        });
        setDrafting(false);
        if (response.ok) {
            form.setData('note', ((await response.json()) as { note: string }).note);
        } else {
            setDraftError('The draft isn’t available right now. Write your note yourself.');
        }
    };

    return (
        <BackOfficeShell area={area} title="Vendor report">
            <PageHeader title="Vendor report" description={listing.address} />
            <FlashStatus />
            <p className="mb-4 flex flex-wrap gap-4">
                <Link href={`/${area}/listings`} className="underline">
                    Back to listings
                </Link>
                <a href={vendor_url} target="_blank" rel="noreferrer" className="underline">
                    The vendors' page
                </a>
            </p>
            {!included && (
                <p className="bg-brand-mint mb-4 rounded-xl p-3 text-sm">
                    Automatic vendor reports come with the Pro and Network plans. The vendors' page works on every plan.{' '}
                    {area === 'agency' && (
                        <Link href="/agency/billing" className="underline">
                            Change plan
                        </Link>
                    )}
                </p>
            )}
            <SectionCard title={`This week so far (${preview.week})`}>
                <ReportFiguresList report={preview} soldlyLabel="Views on your website and SoldSolo" />
            </SectionCard>
            <SectionCard title="Settings and this week's note">
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/${area}/listings/${listing.id}/vendor-report`, { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        How often
                        <select className={input} value={form.data.frequency} onChange={(e) => form.setData('frequency', e.target.value)}>
                            <option value="weekly">Every Monday</option>
                            <option value="fortnightly">Every second Monday</option>
                            <option value="off">Don't send</option>
                        </select>
                    </label>
                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Who gets it</legend>
                        {form.data.recipients.map((r, i) => (
                            <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-center">
                                <input
                                    className={input}
                                    aria-label={`Recipient ${i + 1} name`}
                                    value={r.name}
                                    onChange={(e) => setRecipient(i, 'name', e.target.value)}
                                />
                                <input
                                    type="email"
                                    className={input}
                                    aria-label={`Recipient ${i + 1} email`}
                                    value={r.email}
                                    onChange={(e) => setRecipient(i, 'email', e.target.value)}
                                />
                                <button
                                    type="button"
                                    className="text-sm underline"
                                    onClick={() =>
                                        form.setData(
                                            'recipients',
                                            form.data.recipients.filter((_, n) => n !== i),
                                        )
                                    }
                                >
                                    Remove
                                </button>
                            </div>
                        ))}
                        <InputError message={errors['recipients.0.email']} />
                        <button
                            type="button"
                            className="justify-self-start text-sm underline"
                            onClick={() => form.setData('recipients', [...form.data.recipients, { name: '', email: '' }])}
                        >
                            Add someone
                        </button>
                    </fieldset>
                    <label className="text-sm font-medium">
                        Your note for the next report (optional)
                        <textarea
                            className={input}
                            rows={5}
                            maxLength={2000}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                        />
                    </label>
                    {ai && (
                        <div>
                            <button type="button" disabled={drafting} className="text-sm underline" onClick={draft}>
                                {drafting ? 'Drafting…' : 'Draft a note from the figures (you edit it before it goes)'}
                            </button>
                            {draftError && <p className="text-sm text-red-700">{draftError}</p>}
                        </div>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.held} onChange={(e) => form.setData('held', e.target.checked)} />
                        Hold next Monday's report
                    </label>
                    <div className="flex flex-wrap gap-3">
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                            Save
                        </button>
                        {included && (
                            <button
                                type="button"
                                disabled={form.isDirty}
                                className="border-brand-line rounded-xl border px-4 py-2 disabled:opacity-60"
                                onClick={() => router.post(`/${area}/listings/${listing.id}/vendor-report/send`, {}, { preserveScroll: true })}
                            >
                                Send now
                            </button>
                        )}
                    </div>
                    <InputError message={errors.recipients} />
                    {settings.last_sent_at && <p className="text-brand-muted text-xs">Last sent {settings.last_sent_at}.</p>}
                </form>
            </SectionCard>
            <SectionCard title={`Sent (${sent.length})`}>
                {sent.length === 0 ? (
                    <p className="text-brand-muted text-sm">None sent yet.</p>
                ) : (
                    <ul className="grid gap-4">
                        {sent.map((r) => (
                            <li key={r.week}>
                                <p className="font-medium">
                                    {r.week} · to {r.sent_to.join(', ')}
                                </p>
                                {r.note && <p className="my-1 text-sm whitespace-pre-line">{r.note}</p>}
                                <ReportFiguresList report={r} soldlyLabel="Views on your website and SoldSolo" />
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
