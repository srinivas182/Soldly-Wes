import { router, usePage } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { button as outline, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface AppraisalRequest {
    id: number;
    status: 'open' | 'accepted' | 'declined' | 'taken';
    suburb: string;
    property_type: string | null;
    timing: string | null;
    places_left: number;
    agency: string;
    received: string | null;
    owner: { name: string; email: string; phone: string | null; address: string; message: string | null } | null;
    deal_url: string | null;
}

interface ToClaim {
    id: number;
    suburb: string;
    property_type: string | null;
    agency: string;
    received: string;
}

interface Props {
    requests: AppraisalRequest[];
    places: number;
    /** Sent to the agency, first to claim (Sprint 29.6). */
    toClaim: ToClaim[];
}

const messages: Record<string, string> = {
    'appraisal-accepted': 'Accepted. The owner’s details are below and the lead is in your Pipeline. The owner has been told you’ll be in touch.',
    'appraisal-taken': 'Sorry, three other agents accepted first, or the request has closed.',
    'appraisal-declined': 'Declined. You won’t hear about this request again.',
    'appraisal-claimed': 'It’s yours. The owner’s details are in your Pipeline.',
};

function received(iso: string | null): string {
    return iso ? new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Australia/Sydney' }) : '';
}

/** "Match me with agents" requests near this agent (Sprint 29.5). */
export default function AppraisalRequests({ requests, places, toClaim }: Props) {
    const { flash } = usePage<SharedData>().props;
    const open = requests.filter((r) => r.status === 'open');
    const accepted = requests.filter((r) => r.status === 'accepted');
    const past = requests.filter((r) => r.status === 'declined' || r.status === 'taken');
    const post = (id: number, action: 'accept' | 'decline') => router.post(`/agent/appraisal-requests/${id}/${action}`, {}, { preserveScroll: true });
    const status = typeof flash?.status === 'string' ? messages[flash.status] : undefined;

    return (
        <BackOfficeShell area="agent" title="Appraisal requests">
            <PageHeader
                title="Appraisal requests"
                description={`Owners near you asking for a free appraisal. The first ${places} agents to accept get the owner's details and the lead in their Pipeline.`}
                actions={
                    <a href="/agent/appraisal-qr" className={outline}>
                        My Appraisal QR
                    </a>
                }
            />
            <StatStrip
                stats={[
                    { label: 'Waiting for an agent', value: open.length, tone: open.length > 0 ? 'alert' : 'normal' },
                    { label: 'For your agency to claim', value: toClaim.length },
                    { label: 'You accepted', value: accepted.length },
                    { label: 'Closed', value: past.length },
                ]}
            />
            {status && (
                <p role="status" className="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    {status}
                </p>
            )}

            <div className="space-y-6">
                {toClaim.length > 0 && (
                    <SectionCard title={`Sent to your agency: first to claim (${toClaim.length})`}>
                        <ul className="divide-brand-line divide-y">
                            {toClaim.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">{d.suburb}</p>
                                        <p className="text-brand-muted text-xs">
                                            {received(d.received)}
                                            {d.property_type ? ` · ${d.property_type.charAt(0).toUpperCase()}${d.property_type.slice(1)}` : ''} ·{' '}
                                            {d.agency}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/agent/appraisal-requests/claim/${d.id}`, {}, { preserveScroll: true })}
                                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                    >
                                        Claim {d.suburb}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
                <SectionCard title={`Waiting for an agent (${open.length})`}>
                    {open.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting right now. We email you when an owner near you asks.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {open.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">{r.suburb}</p>
                                        <p className="text-brand-muted text-sm">
                                            {[r.property_type && r.property_type.charAt(0).toUpperCase() + r.property_type.slice(1), r.timing]
                                                .filter(Boolean)
                                                .join(' · ') || 'No details given'}
                                        </p>
                                        <p className="text-brand-muted text-xs">
                                            {received(r.received)} · {r.places_left} of {places} places left · for {r.agency}
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            onClick={() => post(r.id, 'accept')}
                                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                        >
                                            Accept {r.suburb}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => post(r.id, 'decline')}
                                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-5 text-sm font-semibold"
                                        >
                                            Decline
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title={`Accepted (${accepted.length})`}>
                    {accepted.length === 0 ? (
                        <p className="text-brand-muted text-sm">Requests you accept show here with the owner's details.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {accepted.map((r) =>
                                r.owner ? (
                                    <li key={r.id} className="py-3 text-sm">
                                        <p className="font-semibold">
                                            {r.owner.name}, {r.owner.address}
                                        </p>
                                        <p>
                                            <a href={`mailto:${r.owner.email}`} className="underline">
                                                {r.owner.email}
                                            </a>
                                            {r.owner.phone && (
                                                <>
                                                    {' · '}
                                                    <a href={`tel:${r.owner.phone.replace(/\s/g, '')}`} className="underline">
                                                        {r.owner.phone}
                                                    </a>
                                                </>
                                            )}
                                        </p>
                                        {r.timing && <p className="text-brand-muted">{r.timing}</p>}
                                        {r.owner.message && <p className="mt-1">{r.owner.message}</p>}
                                        {r.deal_url && (
                                            <a
                                                href={r.deal_url}
                                                className="text-brand-green mt-1 inline-flex min-h-11 items-center font-semibold underline"
                                            >
                                                Open in my Pipeline
                                            </a>
                                        )}
                                    </li>
                                ) : null,
                            )}
                        </ul>
                    )}
                </SectionCard>

                {past.length > 0 && (
                    <SectionCard title="Earlier">
                        <ul className="text-brand-muted space-y-1 text-sm">
                            {past.map((r) => (
                                <li key={r.id}>
                                    {r.suburb}: {r.status === 'declined' ? 'you declined' : 'taken by other agents or closed'}
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
