import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

type Kind = 'buyer' | 'seller' | 'landlord';

type Settings = {
    referral_fees: Record<Kind, number>;
    network_share_percent: number;
    recruitment_enabled: boolean;
    recruitment_levels: number[];
    recruitment_months: number;
    recruitment_cap: number | null;
    payout_mode: 'approve' | 'auto';
    payout_frequency: 'weekly' | 'monthly';
    payout_min: number;
    payout_add_gst: boolean;
    legal_review_confirmed_at: string | null;
    max_levels: number;
    aba: { user_id: string; bank: string; user_name: string; bsb: string; account: string; account_name: string } | null;
};

export type EarningRow = {
    id: number;
    kind: string;
    level: number;
    payee: string;
    from: string | null;
    base_cents: number;
    percent: number;
    amount_cents: number;
    gst_cents: number;
    status: string;
    earned_at: string;
    paid_at: string | null;
    in_run?: number | null;
};

type ReferralRow = {
    id: number;
    kind: Kind;
    client: string;
    referrer: string;
    receiver: string | null;
    status: string;
    fee_percent: number;
    declined_by: number[];
    at: string | null;
    address: string | null;
};

type Run = {
    id: number;
    status: string;
    method: string;
    total_cents: number;
    count: number;
    error: string | null;
    created_at: string;
    paid_at: string | null;
};

type SettingsForm = {
    referral_fees: Record<Kind, string>;
    network_share_percent: string;
    recruitment_enabled: boolean;
    recruitment_levels: string[];
    recruitment_months: string;
    recruitment_cap: string;
    payout_mode: string;
    payout_frequency: string;
    payout_min: string;
    payout_add_gst: boolean;
    legal_review: boolean;
    aba: { user_id: string; bank: string; user_name: string; bsb: string; account: string; account_name: string } | null;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const primary = 'bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white';
const button = 'border-brand-ink min-h-11 rounded-full border px-4 text-sm font-semibold';
const kinds: Kind[] = ['buyer', 'seller', 'landlord'];

export function earningLabel(e: { kind: string; level: number }): string {
    return e.kind === 'referral' ? 'Referral fee' : `Revenue share, level ${e.level}`;
}

function AssignReferral({ referral, agents }: { referral: ReferralRow; agents: { id: number; name: string }[] }) {
    const [to, setTo] = useState('');

    return (
        <span className="flex flex-wrap items-center gap-2">
            <select
                aria-label={`Agent for ${referral.client}`}
                className="border-brand-line rounded-xl border bg-white px-3 py-2"
                value={to}
                onChange={(e) => setTo(e.target.value)}
            >
                <option value="">Choose an agent…</option>
                {agents
                    .filter((a) => !referral.declined_by.includes(a.id))
                    .map((a) => (
                        <option key={a.id} value={a.id}>
                            {a.name}
                        </option>
                    ))}
            </select>
            <button
                type="button"
                className={button}
                disabled={to === ''}
                onClick={() => router.post(`/agency/network/referrals/${referral.id}/assign`, { receiver_user_id: to }, { preserveScroll: true })}
            >
                Offer it
            </button>
        </span>
    );
}

/** Referrals, revenue share and payouts for the network (Sprint 18.3). */
export default function NetworkEarnings({
    settings,
    referrals,
    agents,
    earnings,
    runs,
    disclosure,
}: {
    settings: Settings;
    referrals: ReferralRow[];
    agents: { id: number; name: string }[];
    earnings: EarningRow[];
    runs: Run[];
    disclosure: { members: number; median_cents: number; earning_any: number };
}) {
    const form = useForm<SettingsForm>({
        referral_fees: {
            buyer: String(settings.referral_fees.buyer),
            seller: String(settings.referral_fees.seller),
            landlord: String(settings.referral_fees.landlord),
        },
        network_share_percent: String(settings.network_share_percent),
        recruitment_enabled: settings.recruitment_enabled,
        recruitment_levels: settings.recruitment_levels.map(String),
        recruitment_months: String(settings.recruitment_months),
        recruitment_cap: settings.recruitment_cap === null ? '' : String(settings.recruitment_cap),
        payout_mode: settings.payout_mode,
        payout_frequency: settings.payout_frequency,
        payout_min: String(settings.payout_min),
        payout_add_gst: settings.payout_add_gst,
        legal_review: settings.legal_review_confirmed_at !== null,
        aba: settings.aba,
    });
    const errors = form.errors as Record<string, string>;
    const levels = form.data.recruitment_levels;
    const unassigned = referrals.filter((r) => r.status === 'offered' && r.receiver === null);
    const pending = earnings.reduce((sum, e) => sum + e.amount_cents + e.gst_cents, 0);
    const save = () => {
        form.transform((d) => ({ ...d, recruitment_cap: d.recruitment_cap === '' ? null : d.recruitment_cap }));
        form.put('/agency/network/earnings/settings', { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Referrals and payouts">
            <PageHeader
                title="Referrals and payouts"
                description="Referral fees and revenue share come only from commission on settled sales. Commission stays in your trust account; SoldSolo works out what you owe and pays it out."
                actions={
                    <a href="/agency/network" className={`${button} inline-flex items-center`}>
                        Network agents
                    </a>
                }
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title={`Referrals needing an agent (${unassigned.length})`}>
                    {unassigned.length === 0 ? (
                        <p className="text-brand-muted text-sm">None waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {unassigned.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                    <span>
                                        <span className="font-semibold">{r.client}</span> · {r.kind}
                                        {r.address ? ` · ${r.address}` : ''} · from {r.referrer}
                                    </span>
                                    <AssignReferral referral={r} agents={agents} />
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title={`Payout runs`}>
                    <p className="text-sm">
                        Owed and not yet paid: <span className="font-semibold">{formatCentsExact(pending)}</span>
                    </p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post('/agency/network/payouts', { method: 'stripe' }, { preserveScroll: true })}
                        >
                            Make a run now (Stripe)
                        </button>
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post('/agency/network/payouts', { method: 'aba' }, { preserveScroll: true })}
                        >
                            Make a run now (bank file)
                        </button>
                    </div>
                    <ul className="divide-brand-line mt-3 divide-y text-sm">
                        {runs.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                <span>
                                    Run {r.id} · {r.count} payments · {formatCentsExact(r.total_cents)} ·{' '}
                                    {r.method === 'aba' ? 'bank file' : 'Stripe'} · <span className="font-semibold">{r.status}</span>
                                    {r.error && <span className="text-tone-red-fg block">{r.error}</span>}
                                </span>
                                <span className="flex flex-wrap gap-2">
                                    {r.status === 'draft' && (
                                        <button
                                            type="button"
                                            className={primary}
                                            onClick={() => router.post(`/agency/network/payouts/${r.id}/approve`, {}, { preserveScroll: true })}
                                        >
                                            Approve
                                        </button>
                                    )}
                                    {r.status === 'approved' && r.method === 'stripe' && (
                                        <button type="button" className={primary} onClick={() => router.post(`/agency/network/payouts/${r.id}/pay`)}>
                                            Pay {formatCentsExact(r.total_cents)}
                                        </button>
                                    )}
                                    {r.status === 'approved' && r.method === 'aba' && (
                                        <>
                                            <a href={`/agency/network/payouts/${r.id}/aba`} className={`${button} inline-flex items-center`}>
                                                Download bank file
                                            </a>
                                            <button
                                                type="button"
                                                className={primary}
                                                onClick={() => router.post(`/agency/network/payouts/${r.id}/paid`, {}, { preserveScroll: true })}
                                            >
                                                Mark as paid
                                            </button>
                                        </>
                                    )}
                                    {(r.status === 'draft' || r.status === 'approved') && (
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => router.post(`/agency/network/payouts/${r.id}/cancel`, {}, { preserveScroll: true })}
                                        >
                                            Cancel
                                        </button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>

                <SectionCard title="Owed, not yet paid">
                    {earnings.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing owed.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th scope="col">Payee</th>
                                    <th scope="col">What</th>
                                    <th scope="col">From</th>
                                    <th scope="col">Amount</th>
                                    <th scope="col">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {earnings.map((e) => (
                                    <tr key={e.id} className="border-brand-line border-t">
                                        <td className="py-2">{e.payee}</td>
                                        <td>
                                            {earningLabel(e)} ({e.percent}% of {formatCentsExact(e.base_cents)})
                                        </td>
                                        <td>{e.from ?? ''}</td>
                                        <td>
                                            {formatCentsExact(e.amount_cents)}
                                            {e.gst_cents > 0 ? ` + ${formatCentsExact(e.gst_cents)} GST` : ''}
                                        </td>
                                        <td>
                                            {e.in_run ? (
                                                `In run ${e.in_run}`
                                            ) : (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        router.post(`/agency/network/earnings/${e.id}/cancel`, {}, { preserveScroll: true })
                                                    }
                                                >
                                                    Cancel
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </SectionCard>

                <SectionCard title="Rules">
                    <div className="grid gap-4 text-sm">
                        <fieldset className="grid gap-2 sm:grid-cols-3">
                            <legend className="font-medium">Referral fee, as a percent of the receiving agent’s commission</legend>
                            {kinds.map((k) => (
                                <label key={k} className="capitalize">
                                    {k} (%)
                                    <input
                                        className={field}
                                        inputMode="decimal"
                                        value={form.data.referral_fees[k]}
                                        onChange={(e) => form.setData('referral_fees', { ...form.data.referral_fees, [k]: e.target.value })}
                                    />
                                    <InputError message={errors[`referral_fees.${k}`]} />
                                </label>
                            ))}
                        </fieldset>
                        <label className="font-medium">
                            The network’s cut of each agent’s commission (%)
                            <input
                                className={field}
                                inputMode="decimal"
                                value={form.data.network_share_percent}
                                onChange={(e) => form.setData('network_share_percent', e.target.value)}
                            />
                            <InputError message={form.errors.network_share_percent} />
                        </label>

                        <fieldset className="border-brand-line grid gap-2 rounded-xl border p-3">
                            <legend className="px-1 font-medium">Revenue share for bringing in agents</legend>
                            <label className="flex min-h-11 items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.recruitment_enabled}
                                    onChange={(e) => form.setData('recruitment_enabled', e.target.checked)}
                                />{' '}
                                Switch revenue share on
                            </label>
                            <p className="text-brand-muted">
                                Each level is a percent of the network’s cut from each settled sale by an agent below. Nothing is ever paid for
                                signing someone up or out of membership fees.
                            </p>
                            <ol className="grid gap-2">
                                {levels.map((l, i) => (
                                    <li key={i} className="flex items-end gap-2">
                                        <label className="grow">
                                            Level {i + 1} (%)
                                            <input
                                                className={field}
                                                inputMode="decimal"
                                                value={l}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'recruitment_levels',
                                                        levels.map((x, j) => (j === i ? e.target.value : x)),
                                                    )
                                                }
                                            />
                                        </label>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() =>
                                                form.setData(
                                                    'recruitment_levels',
                                                    levels.filter((_, j) => j !== i),
                                                )
                                            }
                                        >
                                            Remove
                                        </button>
                                    </li>
                                ))}
                            </ol>
                            <InputError message={form.errors.recruitment_levels} />
                            {levels.length < settings.max_levels && (
                                <button
                                    type="button"
                                    className={`${button} w-fit`}
                                    onClick={() => form.setData('recruitment_levels', [...levels, ''])}
                                >
                                    Add a level
                                </button>
                            )}
                            <div className="grid gap-2 sm:grid-cols-2">
                                <label>
                                    For how many months after an agent joins
                                    <input
                                        className={field}
                                        inputMode="numeric"
                                        value={form.data.recruitment_months}
                                        onChange={(e) => form.setData('recruitment_months', e.target.value)}
                                    />
                                </label>
                                <label>
                                    Most one agent can earn a financial year ($, optional)
                                    <input
                                        className={field}
                                        inputMode="decimal"
                                        value={form.data.recruitment_cap}
                                        onChange={(e) => form.setData('recruitment_cap', e.target.value)}
                                    />
                                </label>
                            </div>
                            <label className="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.legal_review}
                                    disabled={settings.legal_review_confirmed_at !== null}
                                    onChange={(e) => form.setData('legal_review', e.target.checked)}
                                />
                                <span>
                                    Our revenue share plan has had legal advice, including on the pyramid scheme rules in the Australian Consumer Law.
                                    {settings.legal_review_confirmed_at ? ` Confirmed ${settings.legal_review_confirmed_at.slice(0, 10)}.` : ''}
                                </span>
                            </label>
                            <InputError message={errors.legal_review} />
                            <p className="text-brand-muted">
                                What members show: {disclosure.earning_any} of {disclosure.members} members here a year or more earned any revenue
                                share in the last 12 months; the typical member earned {formatCentsExact(disclosure.median_cents)}.
                            </p>
                        </fieldset>

                        <fieldset className="grid gap-2 sm:grid-cols-2">
                            <legend className="font-medium">Payouts</legend>
                            <label>
                                Payout runs
                                <select className={field} value={form.data.payout_mode} onChange={(e) => form.setData('payout_mode', e.target.value)}>
                                    <option value="approve">We approve each run first</option>
                                    <option value="auto">Approve automatically</option>
                                </select>
                            </label>
                            <label>
                                How often
                                <select
                                    className={field}
                                    value={form.data.payout_frequency}
                                    onChange={(e) => form.setData('payout_frequency', e.target.value)}
                                >
                                    <option value="weekly">Weekly (Mondays)</option>
                                    <option value="monthly">Monthly (the 1st)</option>
                                </select>
                            </label>
                            <label>
                                Smallest payout ($)
                                <input
                                    className={field}
                                    inputMode="decimal"
                                    value={form.data.payout_min}
                                    onChange={(e) => form.setData('payout_min', e.target.value)}
                                />
                            </label>
                            <label className="flex min-h-11 items-center gap-2 self-end">
                                <input
                                    type="checkbox"
                                    checked={form.data.payout_add_gst}
                                    onChange={(e) => form.setData('payout_add_gst', e.target.checked)}
                                />{' '}
                                Add GST for GST-registered agents
                            </label>
                        </fieldset>

                        <fieldset className="grid gap-2 sm:grid-cols-3">
                            <legend className="font-medium">Bank file details (for paying from your own bank)</legend>
                            {(
                                [
                                    ['user_id', 'APCA user ID (6 digits)'],
                                    ['bank', 'Bank code (3 letters, like CBA)'],
                                    ['user_name', 'Name your bank knows you by'],
                                    ['bsb', 'Your BSB'],
                                    ['account', 'Your account number'],
                                    ['account_name', 'Name on payees’ statements'],
                                ] as const
                            ).map(([key, label]) => (
                                <label key={key}>
                                    {label}
                                    <input
                                        className={field}
                                        value={form.data.aba?.[key] ?? ''}
                                        onChange={(e) =>
                                            form.setData('aba', {
                                                user_id: '',
                                                bank: '',
                                                user_name: '',
                                                bsb: '',
                                                account: '',
                                                account_name: '',
                                                ...form.data.aba,
                                                [key]: e.target.value,
                                            })
                                        }
                                    />
                                    <InputError message={errors[`aba.${key}`]} />
                                </label>
                            ))}
                        </fieldset>
                        <button type="button" className={`${primary} w-fit`} disabled={form.processing} onClick={save}>
                            Save rules
                        </button>
                    </div>
                </SectionCard>

                <SectionCard title="All referrals">
                    <ul className="divide-brand-line divide-y text-sm">
                        {referrals.map((r) => (
                            <li key={r.id} className="py-2">
                                {r.client} · {r.kind} · from {r.referrer} · {r.receiver ? `to ${r.receiver}` : 'no agent yet'} · {r.status} · fee{' '}
                                {r.fee_percent}%
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
