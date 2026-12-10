import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Row = {
    id: number;
    name: string;
    status: string;
    status_label: string;
    state: string;
    licence: string;
    licence_expires_at: string;
    licence_days: number;
    licence_checked: boolean;
    pi_insurer: string | null;
    pi_expires_at: string | null;
    pi_days: number | null;
    cpd_points: number;
    cpd_target: number;
    basis: string;
    supervisor: string | null;
    onboarding: { key: string; label: string; done: boolean; by: string }[];
    onboarding_done: number;
    issues: string[];
};

function CpdForm({ row }: { row: Row }) {
    const [points, setPoints] = useState(String(row.cpd_points));

    return (
        <span className="flex items-center gap-2">
            <label>
                <span className="sr-only">CPD points for {row.name}</span>
                <input
                    className="border-brand-line w-20 rounded-xl border bg-white px-2 py-1"
                    inputMode="decimal"
                    value={points}
                    onChange={(e) => setPoints(e.target.value)}
                />
            </label>
            <button
                type="button"
                className="underline"
                onClick={() => router.post(`/agency/network/members/${row.id}/cpd`, { points }, { preserveScroll: true })}
            >
                Save CPD
            </button>
        </span>
    );
}

/** Licences, insurance, CPD, supervision and onboarding for every agent (Sprint 18.6). */
export default function NetworkCompliance({ rows, cpd_target }: { rows: Row[]; cpd_target: number }) {
    const withIssues = rows.filter((r) => r.issues.length > 0).length;

    return (
        <BackOfficeShell area="agency" title="Compliance">
            <PageHeader
                title="Compliance"
                description={`${withIssues} of ${rows.length} agents need attention. CPD target: ${cpd_target} points a financial year.`}
                actions={
                    <a
                        href="/agency/network/compliance.csv"
                        className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                    >
                        Download the report (CSV)
                    </a>
                }
            />
            <FlashStatus />
            <SectionCard title="Agents">
                <ul className="divide-brand-line divide-y text-sm">
                    {rows.map((r) => (
                        <li key={r.id} className="grid gap-2 py-3">
                            <p className="flex flex-wrap justify-between gap-2">
                                <span>
                                    <span className="font-semibold">{r.name}</span> · {r.state} · {r.licence} · expires {r.licence_expires_at}
                                    {r.basis === 'registered' ? ` · supervised by ${r.supervisor ?? 'nobody yet'}` : ''}
                                </span>
                                <span>{r.status_label}</span>
                            </p>
                            {r.issues.length > 0 ? (
                                <ul className="text-tone-red-fg bg-tone-red-bg list-disc rounded-xl py-2 pr-3 pl-7">
                                    {r.issues.map((i) => (
                                        <li key={i}>{i}</li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-tone-green-fg">All in order.</p>
                            )}
                            <p>
                                Onboarding {r.onboarding_done} of {r.onboarding.length}:{' '}
                                {r.onboarding.map((o) => (
                                    <span key={o.key} className={`mr-2 inline-block ${o.done ? '' : 'font-semibold'}`}>
                                        {o.done ? '✓' : '○'} {o.label}
                                    </span>
                                ))}
                            </p>
                            <span className="flex flex-wrap items-center gap-4">
                                <CpdForm row={r} />
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() =>
                                        router.post(
                                            `/agency/network/members/${r.id}/training`,
                                            { done: !r.onboarding.find((o) => o.key === 'training')?.done },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {r.onboarding.find((o) => o.key === 'training')?.done ? 'Mark training not done' : 'Mark training done'}
                                </button>
                            </span>
                        </li>
                    ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
