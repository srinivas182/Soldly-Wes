import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Link {
    agency_id: number;
    agency: string;
    licence: string;
    licence_verified: boolean;
    portal: string;
    portal_name: string;
    state: 'requested' | 'approved' | 'declined' | 'suspended';
    note: string | null;
    requested_at: string | null;
    in_use: boolean;
    agents: { user_id: number; name: string; id: string | null }[];
    missing_ids: number;
}

const stateLabel: Record<Link['state'], string> = { requested: 'Asking', approved: 'Approved', declined: 'Declined', suspended: 'Paused' };

function LinkCard({ link }: { link: Link }) {
    const [ids, setIds] = useState<Record<string, string>>(Object.fromEntries(link.agents.map((a) => [String(a.user_id), a.id ?? ''])));
    const [reason, setReason] = useState('');
    const base = `/admin/portal-links/${link.agency_id}/${link.portal}`;
    const button = 'inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold disabled:opacity-60';

    return (
        <li className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">
                        {link.agency} · {link.portal_name}
                    </h3>
                    <p className="text-brand-muted text-sm">
                        Licence {link.licence || 'not given'} · {link.licence_verified ? 'checked' : 'not checked yet'}
                        {link.in_use && ' · listings going through Soldly'}
                    </p>
                    {link.note && <p className="text-sm">Note: {link.note}</p>}
                </div>
                <span className="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold">{stateLabel[link.state]}</span>
            </div>
            {link.agents.length > 0 && (
                <fieldset className="mt-3">
                    <legend className="text-sm font-medium">
                        Agent IDs on {link.portal_name} under Soldly's account{' '}
                        {link.missing_ids > 0 && <span className="text-tone-orange-fg">({link.missing_ids} missing)</span>}
                    </legend>
                    <div className="mt-1 grid gap-2 sm:grid-cols-2">
                        {link.agents.map((a) => (
                            <label key={a.user_id} className="text-sm">
                                {a.name}
                                <input
                                    className="border-brand-line mt-1 block w-full rounded-lg border px-2 py-1"
                                    value={ids[String(a.user_id)] ?? ''}
                                    onChange={(e) => setIds({ ...ids, [String(a.user_id)]: e.target.value })}
                                />
                            </label>
                        ))}
                    </div>
                    {link.state === 'approved' && (
                        <button
                            type="button"
                            className={`${button} border-brand-line mt-2 border bg-white`}
                            onClick={() => router.put(`${base}/agents`, { agents: ids }, { preserveScroll: true })}
                        >
                            Save agent IDs
                        </button>
                    )}
                </fieldset>
            )}
            <div className="mt-3 flex flex-wrap items-end gap-2">
                {link.state !== 'approved' && (
                    <button
                        type="button"
                        disabled={!link.licence_verified}
                        className={`${button} bg-brand-ink text-white`}
                        onClick={() => router.post(`${base}/approve`, { agents: ids }, { preserveScroll: true })}
                    >
                        Approve
                    </button>
                )}
                <label className="text-sm">
                    <span className="sr-only">Reason</span>
                    <input
                        className="border-brand-line rounded-lg border px-2 py-1.5"
                        placeholder="Reason (the agency sees it)"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                </label>
                {link.state === 'requested' && (
                    <button
                        type="button"
                        disabled={reason.trim() === ''}
                        className={`${button} border-brand-line border bg-white`}
                        onClick={() => router.post(`${base}/decline`, { reason }, { preserveScroll: true })}
                    >
                        Decline
                    </button>
                )}
                {link.state === 'approved' && (
                    <button
                        type="button"
                        disabled={reason.trim() === ''}
                        className={`${button} border-brand-line border bg-white`}
                        onClick={() => router.post(`${base}/suspend`, { reason }, { preserveScroll: true })}
                    >
                        Pause
                    </button>
                )}
            </div>
            {!link.licence_verified && link.state !== 'approved' && (
                <p className="text-tone-orange-fg mt-2 text-xs">Check the agency's licence first.</p>
            )}
        </li>
    );
}

/** Agencies listing through Soldly's realestate.com.au and Domain accounts (Sprint 32.2). */
export default function PortalLinks({ links }: { links: Link[] }) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <BackOfficeShell area="admin" title="Portal links">
            <PageHeader
                title="Listing through Soldly's portal accounts"
                description="Approve agencies before their listings go to realestate.com.au or Domain under Soldly's account, and add each agent's ID there."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <InputError message={errors?.agency ?? errors?.via ?? errors?.reason} />
            <SectionCard title={`${links.filter((l) => l.state === 'requested').length} waiting`}>
                {links.length === 0 ? (
                    <p className="text-brand-muted text-sm">No agency has asked yet.</p>
                ) : (
                    <ul className="grid gap-4 lg:grid-cols-2">
                        {links.map((l) => (
                            <LinkCard key={`${l.agency_id}-${l.portal}`} link={l} />
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
