import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface TeamProps {
    members: { id: number; name: string; email: string; role: string; role_label: string }[];
    invitations: { id: number; email: string; role_label: string; expires_at: string }[];
    roles: { value: string; label: string }[];
    limit: number | null;
    used: number;
    canManage: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

/** The agency team, pending invitations and the plan's member limit. */
export default function Team({ members, invitations, roles, limit, used, canManage }: TeamProps) {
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
                            href="/agency/copilot-usage"
                        >
                            Copilot use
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
