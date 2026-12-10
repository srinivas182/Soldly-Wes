import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

type Agent = {
    id: number;
    name: string;
    office: string | null;
    status: string;
    live: number;
    sold: number;
    median_days: number | null;
    response_minutes: number | null;
    reviews: number;
    rating: number | null;
    referrals_given: number;
    referrals_received: number;
};

export function responseTime(minutes: number | null): string {
    if (minutes === null) return 'not enough yet';
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)} h`;

    return `${Math.round(minutes / (60 * 24))} days`;
}

function Offboard({ agent, team }: { agent: Agent; team: { id: number; name: string }[] }) {
    const form = useForm<{ to_user_id: string; note: string; confirm: boolean }>({ to_user_id: '', note: '', confirm: false });

    return (
        <form
            className="grid gap-2 text-sm sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/agency/network/members/${agent.id}/offboard`, { preserveScroll: true });
            }}
        >
            <label className="font-medium">
                Move {agent.name}’s listings, deals, contacts and referrals to
                <select
                    className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2"
                    value={form.data.to_user_id}
                    onChange={(e) => form.setData('to_user_id', e.target.value)}
                >
                    <option value="">Choose…</option>
                    {team
                        .filter((t) => t.name !== agent.name)
                        .map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.name}
                            </option>
                        ))}
                </select>
                <InputError message={form.errors.to_user_id} />
            </label>
            <label className="font-medium">
                Note to them (optional)
                <input
                    className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </label>
            <span className="grid gap-1">
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.checked)} /> End their
                    membership
                </label>
                <InputError message={form.errors.confirm} />
                <button type="submit" className="border-brand-ink min-h-11 rounded-full border px-4 font-semibold" disabled={form.processing}>
                    Offboard
                </button>
            </span>
        </form>
    );
}

/** Performance across the network, fees, and offboarding (Sprint 18.6). */
export default function NetworkPerformance({
    agents,
    offices,
    fees,
    team,
}: {
    agents: Agent[];
    offices: { office: string; agents: number; live: number; sold: number; reviews: number }[];
    fees: { monthly_cents: number; members_paying: number; overdue: { id: number; name: string; status: string; fee_cents: number }[] };
    team: { id: number; name: string }[];
}) {
    const [leaving, setLeaving] = useState<number | null>(null);

    return (
        <BackOfficeShell area="agency" title="Network performance">
            <PageHeader title="Network performance" description="The last 12 months; response times over the last 90 days." />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title="Fees">
                    <p className="text-sm">
                        {fees.members_paying} agents paying, {formatCentsExact(fees.monthly_cents)} a month.
                    </p>
                    {fees.overdue.length > 0 && (
                        <ul className="mt-2 text-sm">
                            {fees.overdue.map((o) => (
                                <li key={o.id} className="text-tone-red-fg">
                                    {o.name}: fee {o.status.replace('_', ' ') || 'overdue'} ({formatCentsExact(o.fee_cents)} a month)
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="By office">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th scope="col">Office</th>
                                <th scope="col">Agents</th>
                                <th scope="col">On the market</th>
                                <th scope="col">Sold</th>
                                <th scope="col">Reviews</th>
                            </tr>
                        </thead>
                        <tbody>
                            {offices.map((o) => (
                                <tr key={o.office} className="border-brand-line border-t">
                                    <td className="py-2">{o.office}</td>
                                    <td>{o.agents}</td>
                                    <td>{o.live}</td>
                                    <td>{o.sold}</td>
                                    <td>{o.reviews}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </SectionCard>
                <SectionCard title={`Agents (${agents.length})`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th scope="col">Agent</th>
                                    <th scope="col">On the market</th>
                                    <th scope="col">Sold</th>
                                    <th scope="col">Typical days to sell</th>
                                    <th scope="col">First reply</th>
                                    <th scope="col">Reviews</th>
                                    <th scope="col">Referrals given / received</th>
                                    <th scope="col">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {agents.map((a) => (
                                    <tr key={a.id} className="border-brand-line border-t align-top">
                                        <td className="py-2">
                                            {a.name}
                                            {a.office ? <span className="text-brand-muted block">{a.office}</span> : null}
                                            {leaving === a.id && (
                                                <div className="mt-2">
                                                    <Offboard agent={a} team={team} />
                                                </div>
                                            )}
                                        </td>
                                        <td>{a.live}</td>
                                        <td>{a.sold}</td>
                                        <td>{a.median_days ?? '–'}</td>
                                        <td>{responseTime(a.response_minutes)}</td>
                                        <td>
                                            {a.reviews}
                                            {a.rating !== null ? ` (${a.rating}★)` : ''}
                                        </td>
                                        <td>
                                            {a.referrals_given} / {a.referrals_received}
                                        </td>
                                        <td>
                                            <button type="button" className="underline" onClick={() => setLeaving(leaving === a.id ? null : a.id)}>
                                                {leaving === a.id ? 'Close' : 'Offboard'}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
