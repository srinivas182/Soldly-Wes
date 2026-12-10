import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { monthlyFee } from '@/pages/storefront/network-join';

type Membership = {
    network: string;
    type: string;
    can_list: boolean;
    fee_cents: number;
    status: string;
    status_label: string;
    state: string;
    regulator: string | null;
    licence_basis: 'own' | 'registered';
    licence_kind: string;
    licence_number: string;
    licence_expires_at: string;
    licence_checked: boolean;
    supervisor: string | null;
    joined_at: string | null;
    agreement_signed_at: string | null;
    agreement_version: number | null;
    subscription_status: string | null;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';

/** An agent's own network membership (Sprint 18.1). */
export default function AgentNetwork({ member }: { member: Membership | null }) {
    const licence = useForm({ licence_number: member?.licence_number ?? '', licence_expires_at: '' });
    const leave = useForm<{ confirm: boolean }>({ confirm: false });

    return (
        <BackOfficeShell area="agent" title="My network membership">
            <PageHeader
                title="My network membership"
                description={member ? `${member.type} of ${member.network}` : undefined}
                actions={
                    member ? (
                        <span className="flex flex-wrap gap-2">
                            <a
                                href="/agent/projects"
                                className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                            >
                                Projects
                            </a>
                            <a
                                href="/agent/referrals"
                                className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                            >
                                Referrals and earnings
                            </a>
                            <a
                                href="/agent/website"
                                className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                            >
                                My website
                            </a>
                        </span>
                    ) : undefined
                }
            />
            <FlashStatus />
            {member === null ? (
                <p className="text-brand-muted">You’re not a member of a network in this agency.</p>
            ) : (
                <div className="grid gap-5">
                    <SectionCard title="Membership">
                        <dl className="grid gap-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-brand-muted">Status</dt>
                                <dd className="font-semibold">{member.status_label}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Monthly fee</dt>
                                <dd className="font-semibold">{monthlyFee(member.fee_cents)}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">What you can do</dt>
                                <dd>{member.can_list ? 'List homes and refer clients' : 'Refer buyers, sellers and agents'}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Agreement</dt>
                                <dd>
                                    {member.agreement_signed_at
                                        ? `Version ${member.agreement_version}, signed ${member.agreement_signed_at.slice(0, 10)} (copy in your email)`
                                        : 'Not signed'}
                                </dd>
                            </div>
                            {member.supervisor && (
                                <div>
                                    <dt className="text-brand-muted">Supervised by</dt>
                                    <dd>{member.supervisor}</dd>
                                </div>
                            )}
                        </dl>
                        {member.status === 'paused' && (
                            <p className="bg-tone-amber-bg mt-3 rounded-xl p-3 text-sm">
                                While your membership is paused you can’t put listings on the market. Listings already on the market stay there.
                            </p>
                        )}
                    </SectionCard>

                    <SectionCard title="Your licence">
                        <p className="text-sm">
                            {member.state} {member.licence_kind} {member.licence_number}, expires {member.licence_expires_at}.{' '}
                            {member.licence_checked ? 'Checked by the network.' : 'Waiting for the network to check it on the register.'}
                        </p>
                        <p className="text-brand-muted mt-2 text-sm">
                            Renewed it? Send the new details and the network will check them{member.regulator ? ` with ${member.regulator}` : ''}.
                        </p>
                        <form
                            className="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                            onSubmit={(e) => {
                                e.preventDefault();
                                licence.post('/agent/network/licence', { preserveScroll: true });
                            }}
                        >
                            <label className="text-sm font-medium">
                                Licence or registration number
                                <input
                                    className={field}
                                    value={licence.data.licence_number}
                                    onChange={(e) => licence.setData('licence_number', e.target.value)}
                                />
                                <InputError message={licence.errors.licence_number} />
                            </label>
                            <label className="text-sm font-medium">
                                New expiry date
                                <input
                                    type="date"
                                    className={field}
                                    value={licence.data.licence_expires_at}
                                    onChange={(e) => licence.setData('licence_expires_at', e.target.value)}
                                />
                                <InputError message={licence.errors.licence_expires_at} />
                            </label>
                            <button
                                type="submit"
                                disabled={licence.processing}
                                className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Send renewed licence
                            </button>
                        </form>
                    </SectionCard>

                    <SectionCard title="Leave the network">
                        <p className="text-sm">
                            Your monthly fee stops straight away, and you leave the network’s team. Listings you’re working on stay with the network’s
                            clients.
                        </p>
                        <label className="mt-2 flex min-h-11 items-center gap-2 text-sm">
                            <input type="checkbox" checked={leave.data.confirm} onChange={(e) => leave.setData('confirm', e.target.checked)} /> I want
                            to leave {member.network}
                        </label>
                        <InputError message={leave.errors.confirm} />
                        <button
                            type="button"
                            disabled={leave.processing}
                            className="border-brand-ink mt-2 min-h-11 rounded-full border px-5 text-sm font-semibold"
                            onClick={() => leave.post('/agent/network/leave')}
                        >
                            Leave the network
                        </button>
                    </SectionCard>
                </div>
            )}
        </BackOfficeShell>
    );
}
