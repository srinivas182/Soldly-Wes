import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TeamTabs } from '@/components/soldly/team-tabs';
import { button, buttonDanger, buttonPrimary, Initials, PageNote, Pill, StatStrip } from '@/components/soldly/workspace';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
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
            <div className="relative mt-4 overflow-x-auto">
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

/**
 * The agency team, pending invitations and the plan's member limit. Redesigned (Sprint 55.6, owner, 23 Dec 2026):
 * the Team pages as tabs, numbers at the top, one table of people with their role and plan, invitations in the
 * same table, the invite form on demand, and the new-agent setting at the foot of the page.
 */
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
    const [inviting, setInviting] = useState(Object.keys(form.errors).length > 0);
    const seatFor = (id: number) => seats.find((s) => s.membership_id === id);
    const agents = members.filter((m) => m.role === 'agent').length;

    const invite: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/agency/team/invitations', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('email');
                setInviting(false);
            },
        });
    };

    return (
        <BackOfficeShell area="agency" title="Team">
            <PageHeader
                title="Team"
                description="Who is in your agency, who gets leads and who pays."
                actions={
                    canManage && (
                        <button type="button" className={buttonPrimary} aria-expanded={inviting} onClick={() => setInviting(!inviting)}>
                            + Invite people
                        </button>
                    )
                }
            />
            <TeamTabs current="People" />
            <StatStrip
                stats={[
                    { label: 'People', value: limit === null ? used : `${used} of ${limit}` },
                    { label: 'Agents', value: agents },
                    { label: 'Waiting to accept', value: invitations.length },
                    { label: 'Places left on your plan', value: limit === null ? 'No limit' : Math.max(0, limit - used) },
                ]}
            />

            {flash.status === 'invitation-sent' && !inviting && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-xl px-4 py-3 text-sm">
                    Invitation sent. The link works for 7 days.
                </p>
            )}

            {/* Sprint 61.1 (QA v13): inviting happens in a focused dialog, not inline above the list. */}
            {canManage && (
                <Dialog open={inviting} onOpenChange={setInviting}>
                    <DialogContent className="sm:max-w-md">
                        <DialogTitle>Invite someone</DialogTitle>
                        <DialogDescription>They get an email with a link to join your agency. The link works for 7 days.</DialogDescription>
                        {full ? (
                            <p>
                                Your plan includes {limit} team members.{' '}
                                <a href="/agency/billing" className="text-brand-green font-medium underline">
                                    Change plan
                                </a>{' '}
                                to add more.
                            </p>
                        ) : (
                            <form onSubmit={invite} className="grid gap-4" noValidate>
                                <div>
                                    <label htmlFor="invite-email" className="font-medium">
                                        Email
                                    </label>
                                    <input
                                        id="invite-email"
                                        type="email"
                                        autoFocus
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
                                <div className="flex flex-wrap justify-end gap-2">
                                    <button type="button" className={button} onClick={() => setInviting(false)}>
                                        Cancel
                                    </button>
                                    <button type="submit" disabled={form.processing} className={buttonPrimary}>
                                        Send invitation
                                    </button>
                                </div>
                            </form>
                        )}
                    </DialogContent>
                </Dialog>
            )}

            <div className="border-brand-line relative overflow-x-auto rounded-2xl border bg-white">
                <table className="w-full text-left text-sm">
                    <caption className="sr-only">Members</caption>
                    <thead>
                        <tr className="text-brand-muted text-xs">
                            <th scope="col" className="px-4 py-2.5 font-medium">
                                Person
                            </th>
                            <th scope="col" className="font-medium">
                                Role
                            </th>
                            <th scope="col" className="font-medium">
                                Plan
                            </th>
                            <th scope="col" className="font-medium">
                                Who pays
                            </th>
                            <th scope="col" className="px-4 font-medium">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {members.map((m) => {
                            const seat = seatFor(m.id);
                            const status = seat ? payStatus(seat, trial) : null;
                            return (
                                <tr key={m.id} className="border-brand-line border-t">
                                    <td className="px-4 py-3">
                                        <span className="flex items-center gap-3">
                                            <Initials name={m.name} />
                                            <span className="min-w-0">
                                                <span className="block font-semibold">{m.name}</span>
                                                <span className="text-brand-muted block truncate text-xs">{m.email}</span>
                                            </span>
                                        </span>
                                    </td>
                                    <td>
                                        <Pill tone={m.role === 'principal' ? 'green' : 'grey'}>{m.role_label}</Pill>
                                    </td>
                                    <td>{seat ? seat.plan_name : <span className="text-brand-muted">No seat needed</span>}</td>
                                    <td>
                                        {seat ? (seat.paid_by === 'agency' ? 'The agency' : seat.name.split(' ')[0]) : ''}
                                        {status && (
                                            <span className={`ml-2 rounded-full px-2 py-0.5 text-xs font-medium ${status.tone}`}>{status.text}</span>
                                        )}
                                    </td>
                                    <td className="px-4 text-right">
                                        {seat && canManage && (
                                            <a href="#plans" className="text-brand-green text-sm font-semibold hover:underline">
                                                Change plan
                                            </a>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                        {invitations.map((i) => (
                            <tr key={`i-${i.id}`} className="border-brand-line border-t bg-amber-50/60">
                                <td className="px-4 py-3">
                                    <span className="flex items-center gap-3">
                                        <Initials name="?" />
                                        <span className="min-w-0">
                                            <span className="block font-semibold [overflow-wrap:anywhere]">{i.email}</span>
                                            <span className="text-brand-muted block text-xs">
                                                Invited · link works until{' '}
                                                {new Date(i.expires_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}
                                            </span>
                                        </span>
                                    </span>
                                </td>
                                <td>
                                    <Pill tone="amber">{i.role_label}: waiting to accept</Pill>
                                </td>
                                <td />
                                <td />
                                <td className="px-4 text-right">
                                    {canManage && (
                                        <button
                                            aria-label={`Cancel invitation for ${i.email}`}
                                            type="button"
                                            className={buttonDanger}
                                            onClick={() => router.delete(`/agency/team/invitations/${i.id}`, { preserveScroll: true })}
                                        >
                                            Cancel invitation
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {agentPlans.length > 0 && seats.length > 0 && (
                <div id="plans" className="mt-6 scroll-mt-4">
                    <AgentPlans seats={seats} plans={agentPlans} interval={interval} trial={trial} canManage={canManage} />
                </div>
            )}

            {canManage && agentPlans.length > 0 && (
                <PageNote>
                    <NewAgentsPay value={agentsPay} />
                </PageNote>
            )}
        </BackOfficeShell>
    );
}
