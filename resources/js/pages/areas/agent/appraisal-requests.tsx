import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { button as outline, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface AppraisalRequest {
    id: number;
    status: 'open' | 'accepted' | 'declined' | 'taken' | 'credited';
    suburb: string;
    property_type: string | null;
    timing: string | null;
    places_left: number;
    agency: string;
    received: string | null;
    owner: { name: string; email: string; phone: string | null; address: string; message: string | null } | null;
    deal_url: string | null;
    /** Sprint 70.1: the lead fee charged, and asking for it back. */
    fee_cents?: number | null;
    credit?: 'requested' | 'credited' | 'refused' | null;
    can_ask_for_credit?: boolean;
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
    /** The lead fee, as "$108.90 including GST", when HQ charges one (Sprint 70.1). */
    fee?: string | null;
    /** The same fee as a short price for the button: "$108.90". */
    feePrice?: string | null;
    creditDays?: number;
    /** Sent to the agency, first to claim (Sprint 29.6). */
    toClaim: ToClaim[];
}

const messages: Record<string, string> = {
    'appraisal-accepted': 'Accepted. The owner’s details are below and the lead is in your Pipeline. The owner has been told you’ll be in touch.',
    'appraisal-taken': 'Sorry, another agent accepted first, or the request has closed.',
    'credit-requested': 'Thanks. We’ll check and tell you within two business days. If we agree, the fee comes off your next invoice.',
    'credit-not-possible': 'This lead can’t be credited now. Ask us through Help if you think it should be.',
    'appraisal-declined': 'Declined. You won’t hear about this request again.',
    'appraisal-claimed': 'It’s yours. The owner’s details are in your Pipeline.',
};

function received(iso: string | null): string {
    return iso ? new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Australia/Sydney' }) : '';
}

function AskForCredit({ id, days }: { id: number; days: number }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [error, setError] = useState('');
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (reason.trim().length < 10) {
            setError('Tell us how you tried to reach the owner, for example: called three times and emailed, no answer.');
            return;
        }
        router.post(`/agent/appraisal-requests/${id}/credit`, { reason }, { preserveScroll: true, onError: (e) => setError(e.reason ?? '') });
    };

    if (!open) {
        return (
            <button type="button" onClick={() => setOpen(true)} className="text-brand-muted mt-1 inline-flex min-h-11 items-center text-sm underline">
                Couldn&rsquo;t reach the owner? Ask for the fee back
            </button>
        );
    }

    return (
        <form onSubmit={submit} className="border-brand-line mt-2 space-y-2 rounded-xl border p-3" noValidate>
            <label htmlFor={`credit-${id}`} className="block font-medium">
                How did you try to reach them?
            </label>
            <textarea
                id={`credit-${id}`}
                rows={3}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                aria-invalid={error !== ''}
                aria-describedby={`credit-${id}-help`}
                className="border-brand-line w-full rounded-xl border px-3 py-2"
            />
            <p id={`credit-${id}-help`} className={error ? 'text-sm text-red-800' : 'text-brand-muted text-sm'}>
                {error ||
                    `You can ask within ${days} days of accepting. If we agree, the fee comes off your next invoice and the owner is offered to other agents.`}
            </p>
            <div className="flex gap-2">
                <button type="submit" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white">
                    Ask for the fee back
                </button>
                <button type="button" onClick={() => setOpen(false)} className="inline-flex min-h-11 items-center px-3 text-sm underline">
                    Cancel
                </button>
            </div>
        </form>
    );
}

const CREDIT_STATE: Record<string, string> = {
    requested: 'You asked for the fee back. We’ll reply within two business days.',
    refused: 'We looked into it and the fee stands.',
};

/** "Match me with agents" requests near this agent (Sprint 29.5). */
export default function AppraisalRequests({ requests, places, fee = null, feePrice = null, creditDays = 14, toClaim }: Props) {
    const { flash } = usePage<SharedData>().props;
    const open = requests.filter((r) => r.status === 'open');
    const accepted = requests.filter((r) => r.status === 'accepted');
    const past = requests.filter((r) => r.status === 'declined' || r.status === 'taken' || r.status === 'credited');
    const post = (id: number, action: 'accept' | 'decline') => router.post(`/agent/appraisal-requests/${id}/${action}`, {}, { preserveScroll: true });
    const status = typeof flash?.status === 'string' ? messages[flash.status] : undefined;

    return (
        <BackOfficeShell area="agent" title="Appraisal requests">
            <PageHeader
                title="Appraisal requests"
                description={
                    fee
                        ? `Owners near you asking for a free appraisal. The first agent to accept gets the owner to themselves, with their details and the lead in their Pipeline. The lead fee is ${fee}, on your agency's next invoice.`
                        : `Owners near you asking for a free appraisal. The first ${places} agents to accept get the owner's details and the lead in their Pipeline.`
                }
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
                                            {received(r.received)}
                                            {fee ? '' : ` · ${r.places_left} of ${places} places left`} · for {r.agency}
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            onClick={() => post(r.id, 'accept')}
                                            aria-label={feePrice ? `Accept ${r.suburb} and pay ${fee}` : undefined}
                                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                        >
                                            {feePrice ? `Accept and pay ${feePrice}` : `Accept ${r.suburb}`}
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
                                        {r.credit && CREDIT_STATE[r.credit] && <p className="text-brand-muted mt-1">{CREDIT_STATE[r.credit]}</p>}
                                        {r.can_ask_for_credit && <AskForCredit id={r.id} days={creditDays} />}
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
                                    {r.suburb}:{' '}
                                    {r.status === 'declined'
                                        ? 'you declined'
                                        : r.status === 'credited'
                                          ? 'fee credited; offered to other agents'
                                          : 'taken by another agent or closed'}
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
