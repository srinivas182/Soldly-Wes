import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

type AdminApp = {
    id: number;
    name: string;
    description: string;
    website: string | null;
    developer: string;
    email: string;
    country: string;
    abn: string | null;
    privacy_email: string | null;
    scopes: { scope: string; label: string; personal: boolean }[];
    review_status: string;
    review_note: string | null;
    suspended: boolean;
    suspended_reason: string | null;
    agencies: number;
    created_at: string | null;
};

function Row({ app }: { app: AdminApp }) {
    const [note, setNote] = useState('');

    return (
        <li className="py-4 text-sm">
            <p className="font-semibold">
                {app.name}{' '}
                <span className="text-brand-muted font-normal">
                    by {app.developer} ({app.country})
                </span>
            </p>
            <p className="mt-1">{app.description}</p>
            <p className="text-brand-muted mt-1">
                {app.email}
                {app.abn && ` · ABN ${app.abn}`}
                {app.privacy_email && ` · privacy ${app.privacy_email}`}
                {app.website && ` · ${app.website}`} · {app.agencies} agencies · made {app.created_at}
            </p>
            <p className="mt-1">{app.scopes.map((s) => s.label + (s.personal ? ' (personal)' : '')).join(' · ')}</p>
            {app.suspended && <p className="text-tone-red-fg mt-1">Suspended: {app.suspended_reason}</p>}
            <label className="mt-2 block">
                <span className="sr-only">Note for {app.name}</span>
                <input
                    className="border-brand-line w-full rounded-xl border px-3 py-2"
                    placeholder="Note or reason"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
            </label>
            <div className="mt-2 flex flex-wrap gap-2">
                {app.review_status === 'pending' && (
                    <>
                        <button
                            type="button"
                            className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                            onClick={() => router.post(`/admin/developer-apps/${app.id}/review`, { approve: true, note }, { preserveScroll: true })}
                        >
                            Approve
                        </button>
                        <button
                            type="button"
                            className="border-brand-line min-h-11 rounded-full border px-4"
                            onClick={() => router.post(`/admin/developer-apps/${app.id}/review`, { approve: false, note }, { preserveScroll: true })}
                        >
                            Decline
                        </button>
                    </>
                )}
                <button
                    type="button"
                    className="text-tone-red-fg min-h-11 px-2 underline"
                    onClick={() =>
                        router.post(`/admin/developer-apps/${app.id}/suspend`, { suspend: !app.suspended, reason: note }, { preserveScroll: true })
                    }
                >
                    {app.suspended ? 'Switch back on' : 'Suspend everywhere'}
                </button>
            </div>
        </li>
    );
}

/** Developers and apps (Sprint 13.1): reviews and suspensions. */
export default function AdminDevelopers({ apps }: { apps: AdminApp[] }) {
    const pending = apps.filter((a) => a.review_status === 'pending');

    return (
        <BackOfficeShell area="admin" title="Apps and developers">
            <PageHeader
                title="Apps and developers"
                description="Apps that ask for buyers' or contacts' details wait here for a check before agencies can connect them."
            />
            <StatStrip
                stats={[
                    { label: 'Waiting for review', value: pending.length, tone: pending.length > 0 ? 'alert' : 'normal' },
                    { label: 'Approved', value: apps.filter((a) => a.review_status === 'approved' && !a.suspended).length },
                    { label: 'Suspended', value: apps.filter((a) => a.suspended).length },
                    { label: 'All apps', value: apps.length },
                ]}
            />
            <FlashStatus />
            <SectionCard title={`Waiting for review (${pending.length})`}>
                {pending.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing waiting.</p>
                ) : (
                    <ul className="divide-y">
                        {pending.map((a) => (
                            <Row key={a.id} app={a} />
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title="All apps" className="mt-6">
                <ul className="divide-y">
                    {apps
                        .filter((a) => a.review_status !== 'pending')
                        .map((a) => (
                            <Row key={a.id} app={a} />
                        ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
