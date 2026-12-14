import { plural } from '@/lib/plural';
import { Link, router, useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { type Tone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface AgencyRow {
    id: number;
    name: string;
    legal_name: string | null;
    abn: string | null;
    abn_checked: boolean;
    gst_registered: boolean;
    email: string | null;
    phone: string | null;
    licence_number: string | null;
    licence_state: string | null;
    licence_verified_at: string | null;
    plan: string | null;
    interval: string | null;
    subscription_status: string | null;
    subscription_label: string | null;
    trial_days_left: number | null;
    trial_ends_at?: string | null;
    trial_extensions?: { days: number; reason: string; by: string; at: string }[];
    has_card: boolean;
    storefront_url: string | null;
    created_at: string | null;
}

interface AgenciesProps {
    agencies: { data: AgencyRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filter: string | null;
    counts: { licence: number };
}

const statusTone: Record<string, Tone> = { trialing: 'blue', active: 'green', past_due: 'orange', paused: 'red', cancelled: 'gray' };
const filterClass = (on: boolean) =>
    `inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${on ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`;

/** Super admin: agencies, their plans, and licence checks against the state registers. */
export default function Agencies({ agencies, filter, counts }: AgenciesProps) {
    return (
        <BackOfficeShell area="admin" title="Agencies">
            <PageHeader title="Agencies" description={`${agencies.total} shown · ${plural(counts.licence, 'licence')} to check`} />
            <nav aria-label="Filter agencies" className="mb-5 flex flex-wrap gap-2">
                {[
                    [null, 'All'],
                    ['licence', `Licence to check (${counts.licence})`],
                    ['trial', 'On trial'],
                    ['overdue', 'Overdue or paused'],
                ].map(([key, label]) => (
                    <Link key={label} href={key ? `/admin/agencies?filter=${key}` : '/admin/agencies'} className={filterClass(filter === key)}>
                        {label}
                    </Link>
                ))}
            </nav>
            {agencies.data.length === 0 ? (
                <EmptyState icon={Building2} title="No agencies here">
                    Agencies that sign up appear here.
                </EmptyState>
            ) : (
                <ul className="space-y-3">
                    {agencies.data.map((a) => (
                        <li key={a.id} className="border-brand-line rounded-2xl border bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-4">
                                <div className="space-y-1">
                                    <p className="font-semibold">
                                        {a.name}
                                        {a.subscription_status && (
                                            <span className="ml-2">
                                                <StatusBadge tone={statusTone[a.subscription_status]}>
                                                    {a.plan} · {a.subscription_label}
                                                    {a.trial_days_left !== null ? ` (${a.trial_days_left} days)` : ''}
                                                </StatusBadge>
                                            </span>
                                        )}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {a.legal_name ?? 'No legal name'} · ABN {a.abn ?? 'none'}
                                        {a.abn_checked ? ' (checked with ABR)' : ' (not checked)'} · {a.gst_registered ? 'GST' : 'no GST'}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {a.email && (
                                            <a href={`mailto:${a.email}`} className="underline">
                                                {a.email}
                                            </a>
                                        )}
                                        {a.phone && <> · {a.phone}</>}
                                        {a.storefront_url && (
                                            <>
                                                {' '}
                                                ·{' '}
                                                <a href={a.storefront_url} className="underline" target="_blank" rel="noreferrer">
                                                    storefront
                                                </a>
                                            </>
                                        )}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="text-sm">
                                        Licence <span className="font-semibold">{a.licence_number ?? 'none'}</span> ({a.licence_state ?? '?'})
                                    </p>
                                    {a.licence_verified_at ? (
                                        <div className="mt-2 flex items-center justify-end gap-3">
                                            <StatusBadge tone="green">Verified</StatusBadge>
                                            <button
                                                aria-label={`Undo licence check for ${a.name}`}
                                                type="button"
                                                className="text-brand-muted min-h-10 text-sm underline"
                                                onClick={() => router.delete(`/admin/agencies/${a.id}/licence`, { preserveScroll: true })}
                                            >
                                                Undo
                                            </button>
                                        </div>
                                    ) : (
                                        <button
                                            aria-label={`Mark licence verified for ${a.name}`}
                                            type="button"
                                            className="bg-brand-ink mt-2 inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        `Have you checked licence ${a.licence_number} (${a.licence_state}) on the state register?`,
                                                    )
                                                ) {
                                                    router.post(`/admin/agencies/${a.id}/licence`, {}, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Mark licence verified
                                        </button>
                                    )}
                                    {a.subscription_status === 'trialing' && <ExtendTrial agency={a} />}
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {agencies.links.length > 3 && (
                <nav aria-label="Pages" className="mt-5 flex flex-wrap gap-2">
                    {agencies.links.map((l, i) =>
                        l.url ? <Link key={i} href={l.url} className={filterClass(l.active)} dangerouslySetInnerHTML={{ __html: l.label }} /> : null,
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}

/** HQ extends one agency's trial, with the reason the agency will see (Sprint 34.4). */
function ExtendTrial({ agency }: { agency: AgencyRow }) {
    const form = useForm({ days: 14, reason: '' });

    return (
        <details className="mt-3 text-sm">
            <summary className="cursor-pointer font-medium">Extend the trial</summary>
            {(agency.trial_extensions ?? []).map((e) => (
                <p key={e.at} className="text-brand-muted mt-1">
                    +{e.days} days by {e.by}: {e.reason}
                </p>
            ))}
            <form
                className="mt-2 space-y-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/admin/agencies/${agency.id}/trial`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
                }}
            >
                <label className="block">
                    <span className="font-medium">Days</span>
                    <input
                        type="number"
                        min={1}
                        max={60}
                        className="border-brand-line mt-1 block w-24 rounded-lg border bg-white px-2 py-1.5"
                        value={form.data.days}
                        onChange={(e) => form.setData('days', Number(e.target.value))}
                    />
                    <InputError message={form.errors.days} />
                </label>
                <label className="block">
                    <span className="font-medium">Reason (the agency sees this)</span>
                    <input
                        type="text"
                        className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5"
                        placeholder="Waiting on the export from their old provider"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                    <InputError message={form.errors.reason} />
                </label>
                <button
                    type="submit"
                    className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                    disabled={form.processing}
                >
                    Extend by {form.data.days} days
                </button>
            </form>
        </details>
    );
}
