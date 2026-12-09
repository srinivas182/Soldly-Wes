import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface JobsProps {
    area: AreaKey;
    requests: {
        id: number;
        label: string;
        suburb: string | null;
        when: string | null;
        price: string;
        urgent: boolean;
        notes: string | null;
        answer_by: string | null;
    }[];
    jobs: {
        id: number;
        label: string;
        address: string;
        when: string | null;
        status: string;
        status_label: string;
        price: string;
        seller: { name: string; mobile: string | null; email: string } | null;
    }[];
}

function DoneForm({ id }: { id: number }) {
    const [note, setNote] = useState('');

    return (
        <form
            className="mt-2 flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                router.post(`/agency/help/jobs/${id}/done`, { note }, { preserveScroll: true });
            }}
        >
            <label className="grow text-sm font-medium">
                What was done
                <input
                    className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                    value={note}
                    maxLength={2000}
                    onChange={(e) => setNote(e.target.value)}
                    required
                />
            </label>
            <button type="submit" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                Mark done
            </button>
        </form>
    );
}

/** Get Help job requests and booked jobs for the agency. */
export default function HelpJobs({ area, requests, jobs }: JobsProps) {
    return (
        <BackOfficeShell area={area} title="Get Help jobs">
            <PageHeader title="Get Help jobs" description="Accept or decline each request before its time runs out, or it goes to the next agency." />
            <FlashStatus />
            <p>
                <Link href="/agency/help" className="underline">
                    Your Get Help settings and prices
                </Link>
            </p>
            <SectionCard title={`Requests (${requests.length})`}>
                {requests.length === 0 ? (
                    <p className="text-brand-muted">No requests waiting.</p>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {requests.map((r) => (
                            <li key={r.id} className="grid gap-2 py-3">
                                <p className="font-medium">
                                    {r.urgent && <span className="mr-2 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold">Urgent</span>}
                                    {r.label} in {r.suburb ?? 'your area'} · {r.price}
                                </p>
                                <p className="text-brand-muted text-sm">
                                    {r.when ?? 'No set time'} · answer by {r.answer_by}
                                </p>
                                {r.notes && <p className="text-sm">Seller's note: {r.notes}</p>}
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                                        onClick={() => router.post(`/agency/help/jobs/${r.id}/accept`, {}, { preserveScroll: true })}
                                    >
                                        Accept
                                    </button>
                                    <button
                                        type="button"
                                        className="border-brand-line rounded-xl border px-4 py-2"
                                        onClick={() => router.post(`/agency/help/jobs/${r.id}/decline`, {}, { preserveScroll: true })}
                                    >
                                        Decline
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title="Your jobs">
                {jobs.length === 0 ? (
                    <p className="text-brand-muted">No jobs yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {jobs.map((j) => (
                            <li key={j.id} className="py-3">
                                <p className="font-medium">
                                    {j.label} · {j.address}
                                </p>
                                <p className="text-brand-muted text-sm">
                                    {j.when ?? 'No set time'} · {j.price} · {j.status_label}
                                </p>
                                {j.seller && (
                                    <p className="text-sm">
                                        Seller: {j.seller.name} ·{' '}
                                        <a href={`tel:${j.seller.mobile ?? ''}`} className="underline">
                                            {j.seller.mobile}
                                        </a>{' '}
                                        ·{' '}
                                        <a href={`mailto:${j.seller.email}`} className="underline">
                                            {j.seller.email}
                                        </a>
                                    </p>
                                )}
                                {j.status === 'booked' && <DoneForm id={j.id} />}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
