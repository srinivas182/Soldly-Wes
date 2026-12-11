import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { monthlyFee } from '@/pages/storefront/network-join';

export type TypeRow = {
    id: number;
    name: string;
    description: string | null;
    monthly_fee_cents: number;
    trial_days: number;
    can_list: boolean;
    active: boolean;
};

export type MemberRow = {
    id: number;
    name: string;
    email: string;
    mobile: string | null;
    status: 'applied' | 'approved' | 'active' | 'paused';
    status_label: string;
    type: string;
    fee_cents: number;
    state: string;
    licence_basis: 'own' | 'registered';
    licence_kind: string;
    licence_number: string;
    licence_expires_at: string;
    licence_checked_at: string | null;
    licence_check_note: string | null;
    other_agency: string | null;
    abn: string | null;
    pi_insurer: string | null;
    pi_expires_at: string | null;
    supervisor: string | null;
    subscription_status: string | null;
    applied_at: string | null;
    joined_at: string | null;
    problems: string[];
};

type Props = {
    available: boolean;
    network: {
        enabled: boolean;
        join_open: boolean;
        countries?: string[];
        intro: string | null;
        agreement_title: string;
        agreement_body: string | null;
        default_agreement: string;
        agreement_version: number;
        join_url: string | null;
        payments_ready: boolean;
        platform_fee_percent: number;
    };
    types: TypeRow[];
    licensees: { state: string; user_id: number; name: string; licence_number: string }[];
    team: { id: number; name: string }[];
    states: { code: string; name: string; regulator: string }[];
    members: MemberRow[];
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const button = 'min-h-11 rounded-full border border-brand-ink px-4 text-sm font-semibold';
const primary = 'bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white';

type SettingsForm = { enabled: boolean; join_open: boolean; intro: string; agreement_title: string; agreement_body: string; countries: string[] };
type TypeForm = { name: string; description: string; monthly_fee: string; trial_days: string; can_list: boolean; active: boolean };
type LicenseeRow = { state: string; user_id: string; licence_number: string };

function TypeEditor({ type, onDone }: { type?: TypeRow; onDone?: () => void }) {
    const form = useForm<TypeForm>({
        name: type?.name ?? '',
        description: type?.description ?? '',
        monthly_fee: type ? String(type.monthly_fee_cents / 100) : '',
        trial_days: type ? String(type.trial_days) : '0',
        can_list: type?.can_list ?? true,
        active: type?.active ?? true,
    });
    const save = () => {
        const options = { preserveScroll: true, onSuccess: () => (type ? onDone?.() : form.reset()) };
        if (type) {
            form.put(`/agency/network/types/${type.id}`, options);
        } else {
            form.post('/agency/network/types', options);
        }
    };

    return (
        <div className="grid gap-2 sm:grid-cols-2">
            <label className="text-sm font-medium">
                Name
                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Member" />
                <InputError message={form.errors.name} />
            </label>
            <label className="text-sm font-medium">
                Monthly fee, including GST ($)
                <input
                    className={field}
                    inputMode="decimal"
                    value={form.data.monthly_fee}
                    onChange={(e) => form.setData('monthly_fee', e.target.value)}
                />
                <InputError message={form.errors.monthly_fee} />
            </label>
            <label className="text-sm font-medium sm:col-span-2">
                What it includes
                <input className={field} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </label>
            <label className="text-sm font-medium">
                Free days at the start
                <input
                    className={field}
                    inputMode="numeric"
                    value={form.data.trial_days}
                    onChange={(e) => form.setData('trial_days', e.target.value)}
                />
                <InputError message={form.errors.trial_days} />
            </label>
            <div className="grid gap-1 text-sm">
                <label className="flex min-h-11 items-center gap-2">
                    <input type="checkbox" checked={form.data.can_list} onChange={(e) => form.setData('can_list', e.target.checked)} /> Can list homes
                    (untick for referrals only)
                </label>
                <label className="flex min-h-11 items-center gap-2">
                    <input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Open to new
                    members
                </label>
            </div>
            <button type="button" className={`${primary} w-fit`} disabled={form.processing} onClick={save}>
                {type ? 'Save' : 'Add membership type'}
            </button>
        </div>
    );
}

function Licensees({ licensees, team, states }: Pick<Props, 'licensees' | 'team' | 'states'>) {
    const form = useForm<{ licensees: LicenseeRow[] }>({
        licensees: licensees.map((l) => ({ state: l.state, user_id: String(l.user_id), licence_number: l.licence_number })),
    });
    const rows = form.data.licensees;
    const update = (i: number, key: keyof LicenseeRow, value: string) =>
        form.setData(
            'licensees',
            rows.map((r, j) => (j === i ? { ...r, [key]: value } : r)),
        );
    const errors = form.errors as Record<string, string>;

    return (
        <SectionCard title="Licensees in charge">
            <p className="text-brand-muted text-sm">
                Agents registered under the network (rather than holding their own licence) are supervised by your licensee in charge in their state.
                Add one for each state where you take registered agents.
            </p>
            <ul className="mt-3 grid gap-3">
                {rows.map((r, i) => (
                    <li key={i} className="grid gap-2 sm:grid-cols-[8rem_1fr_1fr_auto] sm:items-end">
                        <label className="text-sm font-medium">
                            State
                            <select className={field} value={r.state} onChange={(e) => update(i, 'state', e.target.value)}>
                                <option value="">Choose…</option>
                                {states.map((s) => (
                                    <option key={s.code} value={s.code}>
                                        {s.code}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors[`licensees.${i}.state`]} />
                        </label>
                        <label className="text-sm font-medium">
                            Licensee in charge
                            <select className={field} value={r.user_id} onChange={(e) => update(i, 'user_id', e.target.value)}>
                                <option value="">Choose…</option>
                                {team.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors[`licensees.${i}.user_id`]} />
                        </label>
                        <label className="text-sm font-medium">
                            Their licence number
                            <input className={field} value={r.licence_number} onChange={(e) => update(i, 'licence_number', e.target.value)} />
                            <InputError message={errors[`licensees.${i}.licence_number`]} />
                        </label>
                        <button
                            type="button"
                            className={button}
                            onClick={() =>
                                form.setData(
                                    'licensees',
                                    rows.filter((_, j) => j !== i),
                                )
                            }
                        >
                            Remove
                        </button>
                    </li>
                ))}
            </ul>
            <div className="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    className={button}
                    onClick={() => form.setData('licensees', [...rows, { state: '', user_id: '', licence_number: '' }])}
                >
                    Add a state
                </button>
                <button
                    type="button"
                    className={primary}
                    disabled={form.processing}
                    onClick={() => form.put('/agency/network/licensees', { preserveScroll: true })}
                >
                    Save licensees
                </button>
            </div>
        </SectionCard>
    );
}

/** One application or member, with the licence details and what the network can do next. */
export function MemberCard({ member, regulator }: { member: MemberRow; regulator: string | undefined }) {
    const [note, setNote] = useState('');
    const [confirm, setConfirm] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const post = (path: string, data: Record<string, unknown> = {}) =>
        router.post(`/agency/network/members/${member.id}/${path}`, { note, ...data }, { preserveScroll: true });
    const deciding = member.status === 'applied';

    return (
        <li className="grid gap-2 py-4 text-sm">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p>
                    <span className="text-base font-semibold">{member.name}</span> · {member.type} · {monthlyFee(member.fee_cents).toLowerCase()}
                </p>
                <span className="bg-brand-cream rounded-full px-3 py-1 text-xs font-semibold">{member.status_label}</span>
            </div>
            <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                <div>
                    <dt className="text-brand-muted inline">Contact: </dt>
                    <dd className="inline">
                        {member.email}
                        {member.mobile ? `, ${member.mobile}` : ''}
                    </dd>
                </div>
                <div>
                    <dt className="text-brand-muted inline">Licence: </dt>
                    <dd className="inline">
                        {member.state} {member.licence_kind} {member.licence_number}, expires {member.licence_expires_at}
                    </dd>
                </div>
                <div>
                    <dt className="text-brand-muted inline">Works as: </dt>
                    <dd className="inline">
                        {member.licence_basis === 'own'
                            ? 'Own licence (contractor)'
                            : `Registered under the network (employee)${member.supervisor ? `, supervised by ${member.supervisor}` : ''}`}
                    </dd>
                </div>
                {member.other_agency && (
                    <div>
                        <dt className="text-brand-muted inline">Also works with: </dt>
                        <dd className="inline">{member.other_agency}</dd>
                    </div>
                )}
                {member.pi_insurer && (
                    <div>
                        <dt className="text-brand-muted inline">PI insurance: </dt>
                        <dd className="inline">
                            {member.pi_insurer}
                            {member.pi_expires_at ? `, expires ${member.pi_expires_at}` : ''}
                        </dd>
                    </div>
                )}
                {member.abn && (
                    <div>
                        <dt className="text-brand-muted inline">ABN: </dt>
                        <dd className="inline">{member.abn}</dd>
                    </div>
                )}
                <div>
                    <dt className="text-brand-muted inline">Licence check: </dt>
                    <dd className="inline">
                        {member.licence_checked_at
                            ? `checked ${member.licence_checked_at.slice(0, 10)}${member.licence_check_note ? ` (${member.licence_check_note})` : ''}`
                            : 'not checked yet'}
                    </dd>
                </div>
            </dl>
            {member.problems.length > 0 && (
                <ul className="text-tone-red-fg bg-tone-red-bg list-disc rounded-xl py-2 pr-3 pl-7">
                    {member.problems.map((p) => (
                        <li key={p}>{p}</li>
                    ))}
                </ul>
            )}
            {(deciding || member.licence_checked_at === null) && member.status !== 'approved' && (
                <div className="border-brand-line grid gap-2 rounded-xl border p-3">
                    <p className="font-medium">
                        Check the licence on the {regulator ?? 'state regulator'}’s public register: the name, number, type and expiry should match.
                    </p>
                    <label className="flex min-h-11 items-center gap-2">
                        <input type="checkbox" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} /> I found it on the register and it
                        matches
                    </label>
                    <InputError message={errors.confirm} />
                    <button type="button" className={`${button} w-fit`} onClick={() => post('check', { confirm })}>
                        Record the check
                    </button>
                </div>
            )}
            <label className="font-medium">
                Note (optional; sent to them when you decline or end a membership)
                <input className={field} value={note} onChange={(e) => setNote(e.target.value)} />
            </label>
            <InputError message={errors.licence ?? errors.member} />
            <div className="flex flex-wrap gap-2">
                {deciding && (
                    <button
                        type="button"
                        className={primary}
                        disabled={member.licence_checked_at === null || member.problems.length > 0}
                        onClick={() => post('approve')}
                    >
                        Approve
                    </button>
                )}
                {(deciding || member.status === 'approved') && (
                    <button type="button" className={button} onClick={() => post('decline')}>
                        Decline
                    </button>
                )}
                {member.status === 'active' && (
                    <button type="button" className={button} onClick={() => post('pause')}>
                        Pause
                    </button>
                )}
                {member.status === 'paused' && (
                    <button type="button" className={button} onClick={() => post('resume')}>
                        Resume
                    </button>
                )}
                {(member.status === 'active' || member.status === 'paused') && (
                    <button type="button" className={button} onClick={() => post('end')}>
                        End membership
                    </button>
                )}
            </div>
        </li>
    );
}

/** The network: settings, membership types, licensees in charge, and agents (Sprint 18.1). */
export default function Network({ available, network, types, licensees, team, states, members }: Props) {
    const settings = useForm<SettingsForm>({
        enabled: network.enabled,
        join_open: network.join_open,
        intro: network.intro ?? '',
        agreement_title: network.agreement_title,
        agreement_body: network.agreement_body ?? '',
        countries: network.countries ?? ['AU'],
    });
    const [editing, setEditing] = useState<number | null>(null);
    const regulators = Object.fromEntries(states.map((s) => [s.code, s.regulator]));
    const waiting = members.filter((m) => m.status === 'applied').length;

    return (
        <BackOfficeShell area="agency" title="Network">
            <PageHeader
                title="Network"
                description="Independent agents who join your network, pay their own fee and work under your brand."
                actions={
                    <span className="flex flex-wrap gap-2">
                        <a
                            href="/agency/network/earnings"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Referrals and payouts
                        </a>
                        <a
                            href="/agency/projects"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Projects
                        </a>
                        <a
                            href="/agency/network/recruiting"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Recruiting
                        </a>
                        <a
                            href="/agency/network/compliance"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Compliance
                        </a>
                        <a
                            href="/agency/network/performance"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Performance and fees
                        </a>
                    </span>
                }
            />
            <FlashStatus />
            <div className="grid gap-5">
                {!available && (
                    <p className="bg-brand-cream rounded-xl p-4">
                        Running a network is part of the Network plan.{' '}
                        <a href="/agency/billing" className="font-semibold underline">
                            Change your plan
                        </a>
                        .
                    </p>
                )}
                <SectionCard title={`Agents and applications (${members.length}${waiting > 0 ? `, ${waiting} to review` : ''})`}>
                    {members.length === 0 ? (
                        <p className="text-brand-muted text-sm">No applications yet. Share your join page to start.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {members.map((m) => (
                                <MemberCard key={m.id} member={m} regulator={regulators[m.state]} />
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Settings">
                    <div className="grid gap-3">
                        <label className="flex min-h-11 items-center gap-2">
                            <input type="checkbox" checked={settings.data.enabled} onChange={(e) => settings.setData('enabled', e.target.checked)} />{' '}
                            Run this agency as a network of independent agents
                        </label>
                        <InputError message={settings.errors.enabled} />
                        <label className="flex min-h-11 items-center gap-2">
                            <input
                                type="checkbox"
                                checked={settings.data.countries.includes('US')}
                                onChange={(e) => settings.setData('countries', e.target.checked ? ['AU', 'US'] : ['AU'])}
                            />{' '}
                            Also take agents in the United States (US states, broker and salesperson licences, US dollars and square feet)
                        </label>
                        <label className="flex min-h-11 items-center gap-2">
                            <input
                                type="checkbox"
                                checked={settings.data.join_open}
                                onChange={(e) => settings.setData('join_open', e.target.checked)}
                            />{' '}
                            Take applications on the “Join our network” page
                        </label>
                        {network.join_url && (
                            <p className="text-sm">
                                Join page:{' '}
                                <a href={network.join_url} className="underline">
                                    {network.join_url}
                                </a>
                            </p>
                        )}
                        {!network.payments_ready && (
                            <p className="bg-tone-amber-bg rounded-xl p-3 text-sm">
                                To charge monthly fees, connect your Stripe account in{' '}
                                <a href="/agency/payments" className="font-semibold underline">
                                    Payments
                                </a>
                                . Fees go straight to your account; SoldSolo’s platform fee is {network.platform_fee_percent}% of each fee.
                            </p>
                        )}
                        <label className="font-medium">
                            Introduction on the join page
                            <textarea
                                rows={3}
                                className={field}
                                value={settings.data.intro}
                                onChange={(e) => settings.setData('intro', e.target.value)}
                            />
                        </label>
                        <label className="font-medium">
                            Agreement title
                            <input
                                className={field}
                                value={settings.data.agreement_title}
                                onChange={(e) => settings.setData('agreement_title', e.target.value)}
                            />
                            <InputError message={settings.errors.agreement_title} />
                        </label>
                        <label className="font-medium">
                            Membership agreement (version {network.agreement_version}; leave empty to use SoldSolo’s plain starting draft, and have
                            your lawyer check it)
                            <textarea
                                rows={10}
                                className={field}
                                placeholder={network.default_agreement}
                                value={settings.data.agreement_body}
                                onChange={(e) => settings.setData('agreement_body', e.target.value)}
                            />
                        </label>
                        <button
                            type="button"
                            className={`${primary} w-fit`}
                            disabled={settings.processing}
                            onClick={() => settings.put('/agency/network', { preserveScroll: true })}
                        >
                            Save settings
                        </button>
                    </div>
                </SectionCard>

                <SectionCard title="Membership types">
                    <ul className="divide-brand-line divide-y">
                        {types.map((t) => (
                            <li key={t.id} className="py-3 text-sm">
                                {editing === t.id ? (
                                    <TypeEditor type={t} onDone={() => setEditing(null)} />
                                ) : (
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p>
                                            <span className="font-semibold">{t.name}</span> · {monthlyFee(t.monthly_fee_cents).toLowerCase()}
                                            {t.trial_days > 0 ? ` · ${t.trial_days} free days` : ''}
                                            {!t.can_list ? ' · referrals only' : ''}
                                            {!t.active ? ' · closed to new members' : ''}
                                        </p>
                                        <button type="button" className={button} onClick={() => setEditing(t.id)}>
                                            Edit
                                        </button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                    <div className="border-brand-line mt-3 border-t pt-3">
                        <TypeEditor />
                    </div>
                </SectionCard>

                <Licensees licensees={licensees} team={team} states={states} />
            </div>
        </BackOfficeShell>
    );
}
