import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';

export interface Seat {
    membership_id: number;
    user_id: number;
    name: string;
    role: string;
    plan: string | null;
    plan_name: string;
    paid_by: 'agency' | 'agent';
    status: 'unpaid' | 'active' | 'past_due' | 'cancelled' | null;
}

interface TeamProps {
    seats?: Seat[];
    agentPlans?: { slug: string; name: string; price_cents: number }[];
    interval?: 'month' | 'year';
    trial?: boolean;
    agentsPay?: 'agency' | 'agent';
    members: { id: number; name: string; email: string; role: string; role_label: string }[];
    invitations: { id: number; email: string; role_label: string; expires_at: string }[];
    roles: { value: string; label: string }[];
    limit: number | null;
    used: number;
    canManage: boolean;
}

const payStatus = (seat: Seat, trial: boolean): { text: string; tone: string } | null => {
    if (seat.paid_by === 'agency') return null;
    if (seat.status === 'active') return { text: 'Card added', tone: 'bg-tone-green-bg text-tone-green-fg' };
    if (seat.status === 'past_due') return { text: 'Payment failed', tone: 'bg-tone-red-bg text-tone-red-fg' };
    return trial
        ? { text: 'Free during your trial; card needed after', tone: 'bg-tone-amber-bg text-tone-amber-fg' }
        : { text: 'Waiting for their card', tone: 'bg-tone-red-bg text-tone-red-fg' };
};

/**
 * Each agent's plan and who pays for it (Sprint 51.5, owner 21 Dec 2026: "Agency chooses who pays"). The agency
 * pays the office fee; each agent is on the plan that suits them, paid by the agency or by the agent.
 */
export function AgentPlans({
    seats,
    plans,
    interval,
    trial,
    canManage,
}: {
    seats: Seat[];
    plans: { slug: string; name: string; price_cents: number }[];
    interval: 'month' | 'year';
    trial: boolean;
    canManage: boolean;
}) {
    const save = (seat: Seat, plan: string | null, paidBy: string) =>
        router.put(`/agency/team/members/${seat.membership_id}/plan`, { plan, paid_by: paidBy }, { preserveScroll: true });
    const per = interval === 'year' ? 'a year' : 'a month';
    return (
        <SectionCard title="Agents’ plans and who pays">
            <p className="text-brand-muted text-sm">
                Each agent is on the plan that suits them, and their tools follow it. Choose who pays for each agent: your agency, on your bill, or
                the agent, with their own card. Prices are before GST.
            </p>
            <div className="mt-4 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="text-brand-muted">
                        <tr>
                            <th scope="col" className="py-2 pr-3 font-medium">
                                Agent
                            </th>
                            <th scope="col" className="py-2 pr-3 font-medium">
                                Plan
                            </th>
                            <th scope="col" className="py-2 pr-3 font-medium">
                                Who pays
                            </th>
                            <th scope="col" className="py-2 font-medium">
                                <span className="sr-only">Payment</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-brand-line divide-y">
                        {seats.map((seat) => {
                            const status = payStatus(seat, trial);
                            return (
                                <tr key={seat.membership_id}>
                                    <th scope="row" className="py-3 pr-3 font-semibold">
                                        {seat.name}
                                        <span className="text-brand-muted block text-xs font-normal">{seat.role}</span>
                                    </th>
                                    <td className="py-3 pr-3">
                                        {canManage ? (
                                            <select
                                                aria-label={`Plan for ${seat.name}`}
                                                className="border-brand-line min-h-10 rounded-xl border bg-white px-3"
                                                value={seat.plan ?? ''}
                                                onChange={(e) => save(seat, e.target.value, seat.paid_by)}
                                            >
                                                {plans.map((p) => (
                                                    <option key={p.slug} value={p.slug}>
                                                        {p.name}, {formatCents(p.price_cents)} {per}
                                                    </option>
                                                ))}
                                            </select>
                                        ) : (
                                            seat.plan_name
                                        )}
                                    </td>
                                    <td className="py-3 pr-3">
                                        {canManage ? (
                                            <select
                                                aria-label={`Who pays for ${seat.name}`}
                                                className="border-brand-line min-h-10 rounded-xl border bg-white px-3"
                                                value={seat.paid_by}
                                                onChange={(e) => save(seat, seat.plan, e.target.value)}
                                            >
                                                <option value="agency">The agency</option>
                                                <option value="agent">{seat.name.split(' ')[0]}</option>
                                            </select>
                                        ) : seat.paid_by === 'agency' ? (
                                            'The agency'
                                        ) : (
                                            seat.name.split(' ')[0]
                                        )}
                                    </td>
                                    <td className="py-3">
                                        {status && (
                                            <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${status.tone}`}>{status.text}</span>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </SectionCard>
    );
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

/** Sprint 53.6: who pays for agents who join from now on, as chosen at sign-up. */
function NewAgentsPay({ value }: { value: 'agency' | 'agent' }) {
    const save = (next: 'agency' | 'agent') => router.put('/agency/team/agents-pay', { agents_pay: next }, { preserveScroll: true });

    return (
        <SectionCard title="Agents who join from now on">
            <fieldset>
                <legend className="text-brand-muted text-sm">
                    Who pays for each new agent’s plan? Agents already on your team keep their setting.
                </legend>
                <div className="mt-3 flex flex-wrap gap-3">
                    {(
                        [
                            ['agency', 'Our agency pays'],
                            ['agent', 'Each agent pays their own'],
                        ] as const
                    ).map(([option, label]) => (
                        <label
                            key={option}
                            className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 ${value === option ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                        >
                            <input type="radio" name="new-agents-pay" checked={value === option} onChange={() => save(option)} className="size-4" />
                            {label}
                        </label>
                    ))}
                </div>
            </fieldset>
        </SectionCard>
    );
}

/** The agency team, pending invitations and the plan's member limit. */
export default function Team({
    members,
    invitations,
    roles,
    limit,
    used,
    canManage,
    seats = [],
    agentPlans = [],
    interval = 'month',
    trial = false,
    agentsPay = 'agency',
}: TeamProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ email: '', role: 'agent' });
    const full = limit !== null && used >= limit;

    const invite: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/agency/team/invitations', { preserveScroll: true, onSuccess: () => form.reset('email') });
    };

    return (
        <BackOfficeShell area="agency" title="Team">
            <PageHeader
                title="Team"
                description={limit === null ? `${used} people` : `${used} of ${limit} places on your plan used`}
                actions={
                    <span className="flex flex-wrap gap-2">
                        <Link
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                            href="/agency/agent-numbers"
                        >
                            Text numbers
                        </Link>
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                            href="/agency/network"
                        >
                            Network agents
                        </a>
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                            href="/agency/earnings"
                        >
                            Earnings and splits
                        </a>
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                            href="/agency/ai-credits"
                        >
                            AI credits
                        </a>
                    </span>
                }
            />
            <p className="mb-4">
                <Link href="/agency/team/routing" className="underline">
                    Lead routing: who gets each enquiry and seller lead
                </Link>
            </p>
            <div className="grid gap-5 xl:grid-cols-[1.3fr_1fr]">
                <SectionCard title="Members">
                    <ul className="divide-brand-line divide-y">
                        {members.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                <span>
                                    <span className="block font-semibold">{m.name}</span>
                                    <span className="text-brand-muted text-sm">{m.email}</span>
                                </span>
                                <span className="bg-tone-gray-bg text-tone-gray-fg rounded-full px-2.5 py-0.5 text-xs font-medium">
                                    {m.role_label}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {invitations.length > 0 && (
                        <>
                            <h3 className="mt-5 mb-2 text-sm font-semibold">Waiting to accept</h3>
                            <ul className="divide-brand-line divide-y">
                                {invitations.map((i) => (
                                    <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                        <span>
                                            <span className="block">{i.email}</span>
                                            <span className="text-brand-muted text-sm">
                                                {i.role_label} · link works until{' '}
                                                {new Date(i.expires_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}
                                            </span>
                                        </span>
                                        {canManage && (
                                            <button
                                                aria-label={`Cancel invitation for ${i.email}`}
                                                type="button"
                                                className="text-tone-red-fg min-h-10 text-sm font-medium underline"
                                                onClick={() => router.delete(`/agency/team/invitations/${i.id}`, { preserveScroll: true })}
                                            >
                                                Cancel invitation
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </SectionCard>

                {canManage && agentPlans.length > 0 && (
                    <div className="xl:col-span-2">
                        <NewAgentsPay value={agentsPay} />
                    </div>
                )}

                {agentPlans.length > 0 && seats.length > 0 && (
                    <div className="xl:col-span-2">
                        <AgentPlans seats={seats} plans={agentPlans} interval={interval} trial={trial} canManage={canManage} />
                    </div>
                )}

                {canManage && (
                    <SectionCard title="Invite someone">
                        {full ? (
                            <p>
                                Your plan includes {limit} team members.{' '}
                                <a href="/agency/billing" className="text-brand-green font-medium underline">
                                    Change plan
                                </a>{' '}
                                to add more.
                            </p>
                        ) : (
                            <form onSubmit={invite} className="space-y-4" noValidate>
                                <div>
                                    <label htmlFor="invite-email" className="font-medium">
                                        Email
                                    </label>
                                    <input
                                        id="invite-email"
                                        type="email"
                                        className={field}
                                        value={form.data.email}
                                        onChange={(e) => form.setData('email', e.target.value)}
                                    />
                                    <InputError message={form.errors.email} className="mt-1" />
                                </div>
                                <div>
                                    <label htmlFor="invite-role" className="font-medium">
                                        Role
                                    </label>
                                    <select
                                        id="invite-role"
                                        className={field}
                                        value={form.data.role}
                                        onChange={(e) => form.setData('role', e.target.value)}
                                    >
                                        {roles.map((r) => (
                                            <option key={r.value} value={r.value}>
                                                {r.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.role} className="mt-1" />
                                </div>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    Send invitation
                                </button>
                                {flash.status === 'invitation-sent' && (
                                    <p role="status" className="text-tone-green-fg text-sm">
                                        Invitation sent. The link works for 7 days.
                                    </p>
                                )}
                            </form>
                        )}
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
