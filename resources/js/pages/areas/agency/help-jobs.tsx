import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface RequestRow {
    id: number;
    label: string;
    suburb: string | null;
    when: string | null;
    scheduled: boolean;
    price: string;
    urgent: boolean;
    notes: string | null;
    answer_by: string | null;
}

interface JobsProps {
    area: AreaKey;
    base: string;
    requests: RequestRow[];
    jobs: { id: number; label: string; address: string; when: string | null; status: string; status_label: string; price: string }[];
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function Request({ r, base }: { r: RequestRow; base: string }) {
    const [mode, setMode] = useState<'none' | 'decline' | 'suggest'>('none');
    const [reason, setReason] = useState('');
    const [when, setWhen] = useState('');
    const post = (path: string, data: Record<string, string> = {}) => router.post(`${base}/${r.id}/${path}`, data, { preserveScroll: true });

    return (
        <li className="grid gap-2 py-3">
            <p className="font-medium">
                {r.urgent && <span className="mr-2 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold">Urgent</span>}
                {r.label} in {r.suburb ?? 'your area'} · {r.price}
            </p>
            <p className="text-brand-muted text-sm">
                {r.when ?? 'No set time'} · answer by {r.answer_by}
            </p>
            {r.notes && <p className="text-sm">Seller's note: {r.notes}</p>}
            <div className="flex flex-wrap gap-2">
                <button type="button" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white" onClick={() => post('accept')}>
                    Accept
                </button>
                {r.scheduled && (
                    <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={() => setMode('suggest')}>
                        Suggest another time
                    </button>
                )}
                <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={() => setMode('decline')}>
                    Decline
                </button>
            </div>
            {mode === 'decline' && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        post('decline', { reason });
                    }}
                >
                    <label className="grow text-sm font-medium">
                        Why can't you do it? (optional)
                        <input className={input} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                    </label>
                    <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                        Decline the job
                    </button>
                </form>
            )}
            {mode === 'suggest' && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        post('suggest', { suggested_for: when });
                    }}
                >
                    <label className="text-sm font-medium">
                        A time you can do
                        <input type="datetime-local" className={input} value={when} onChange={(e) => setWhen(e.target.value)} required />
                    </label>
                    <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                        Send to the seller
                    </button>
                </form>
            )}
        </li>
    );
}

/** Get Help job requests and jobs, for the agency and for its agents. */
export default function HelpJobs({ area, base, requests, jobs }: JobsProps) {
    return (
        <BackOfficeShell area={area} title="Get Help jobs">
            <PageHeader
                title={area === 'agent' ? 'Job requests' : 'Get Help jobs'}
                description="Accept, decline or suggest another time before the time runs out, or the job goes to the next agency."
            />
            <FlashStatus />
            {area === 'agency' && (
                <p>
                    <Link href="/agency/help" className="underline">
                        Your Get Help settings and prices
                    </Link>
                </p>
            )}
            <SectionCard title={`Requests (${requests.length})`}>
                {requests.length === 0 ? (
                    <p className="text-brand-muted">No requests waiting.</p>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {requests.map((r) => (
                            <Request key={r.id} r={r} base={base} />
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title={area === 'agent' ? 'Your jobs' : 'Jobs'}>
                {jobs.length === 0 ? (
                    <p className="text-brand-muted">No jobs yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {jobs.map((j) => (
                            <li key={j.id} className="py-3">
                                <Link href={`${base}/${j.id}`} className="font-medium underline">
                                    {j.label} · {j.address}
                                </Link>
                                <p className="text-brand-muted text-sm">
                                    {j.when ?? 'No set time'} · {j.price} · {j.status_label}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
