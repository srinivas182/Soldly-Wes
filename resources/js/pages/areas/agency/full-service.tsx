import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface RequestRow {
    id: number;
    address: string;
    seller: string;
    note: string | null;
    status: string;
    commission: string | null;
    marketing: string | null;
    agent: string | null;
    referral_due: string | null;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';
const statusText: Record<string, string> = {
    requested: 'Waiting for your reply',
    agreement_sent: 'Waiting for the seller to sign',
    moved: 'Moved to you',
    declined: 'You said no',
    cancelled: 'Cancelled',
};

function Reply({ r, agents }: { r: RequestRow; agents: { id: number; name: string }[] }) {
    const [commission, setCommission] = useState('');
    const [marketing, setMarketing] = useState('');
    const [note, setNote] = useState('');
    const [agent, setAgent] = useState(String(agents[0]?.id ?? ''));
    const [reason, setReason] = useState('');

    return (
        <div className="grid gap-3">
            <form
                className="grid gap-2 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post(
                        `/agency/help/full-service/${r.id}/accept`,
                        { commission_percent: commission, marketing, note, agent_user_id: agent || null },
                        { preserveScroll: true },
                    );
                }}
            >
                <label className="text-sm font-medium">
                    Commission (% of the sale price, including GST)
                    <input className={input} inputMode="decimal" value={commission} onChange={(e) => setCommission(e.target.value)} required />
                </label>
                <label className="text-sm font-medium">
                    Marketing costs ($)
                    <input className={input} inputMode="decimal" value={marketing} onChange={(e) => setMarketing(e.target.value)} required />
                </label>
                <label className="text-sm font-medium">
                    Agent
                    <select className={input} value={agent} onChange={(e) => setAgent(e.target.value)}>
                        {agents.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    A note to the seller (optional)
                    <input className={input} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} />
                </label>
                <div className="sm:col-span-2">
                    <button type="submit" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                        Send for the seller to sign
                    </button>
                </div>
            </form>
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post(`/agency/help/full-service/${r.id}/decline`, { reason }, { preserveScroll: true });
                }}
            >
                <label className="grow text-sm font-medium">
                    Or say no, and why
                    <input className={input} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} required />
                </label>
                <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                    Decline
                </button>
            </form>
        </div>
    );
}

/** Private sellers asking the agency to take over their sale. */
export default function AgencyFullService({
    requests,
    agents,
    referral_percent,
}: {
    requests: RequestRow[];
    agents: { id: number; name: string }[];
    referral_percent: number;
}) {
    return (
        <BackOfficeShell area="agency" title="Full service requests">
            <PageHeader
                title="Full service requests"
                description={`Private sellers who want you to take over. When the property sells you pay SoldSolo ${referral_percent}% of your commission; the seller sees this before signing.`}
            />
            <FlashStatus />
            <p>
                <Link href="/agency/help" className="underline">
                    Get Help settings
                </Link>
            </p>
            <SectionCard title={`Requests (${requests.length})`}>
                {requests.length === 0 ? (
                    <p className="text-brand-muted text-sm">No requests yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {requests.map((r) => (
                            <li key={r.id} className="grid gap-2 py-3">
                                <p className="font-medium">
                                    {r.address} · {r.seller} · {statusText[r.status] ?? r.status}
                                </p>
                                {r.note && <p>The seller says: {r.note}</p>}
                                {r.commission && (
                                    <p>
                                        {r.commission}% commission · {r.marketing} marketing{r.agent ? ` · ${r.agent}` : ''}
                                    </p>
                                )}
                                {r.referral_due && <p>Referral fee due to SoldSolo: {r.referral_due}</p>}
                                {r.status === 'requested' && <Reply r={r} agents={agents} />}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
