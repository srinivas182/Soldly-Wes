import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Row = {
    id: number;
    name: string;
    forecast: number;
    under_contract: number;
    unconditional: number;
    settled: number;
    split: number | null;
    take_home: { forecast: number; under_contract: number; unconditional: number; settled: number } | null;
    deals: number;
};

const money = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-AU')}`;
const field = 'border-brand-line block w-24 rounded-xl border bg-white px-3 py-2 text-sm';

function SplitInput({ row }: { row: Row }) {
    const [value, setValue] = useState(row.split?.toString() ?? '');

    return (
        <span className="flex items-center gap-2">
            <label className="sr-only" htmlFor={`split-${row.id}`}>
                {row.name}’s split (%)
            </label>
            <input
                id={`split-${row.id}`}
                className={field}
                inputMode="decimal"
                value={value}
                onChange={(e) => setValue(e.target.value)}
                placeholder="Not set"
            />
            <button
                type="button"
                className="text-brand-green text-sm underline"
                onClick={() => router.put(`/agency/earnings/${row.id}/split`, { percent: Number(value) }, { preserveScroll: true })}
                disabled={value === '' || value === row.split?.toString()}
            >
                Save
            </button>
        </span>
    );
}

export default function EarningsPage({ agents, financial_year_from }: { agents: Row[]; financial_year_from: string }) {
    const total = (key: 'forecast' | 'under_contract' | 'unconditional' | 'settled') => agents.reduce((sum, r) => sum + r[key], 0);

    return (
        <BackOfficeShell area="agency" title="Earnings">
            <PageHeader
                title="Earnings"
                description={`Agency commission by stage, and each agent’s take-home at the split you set. Settled counts from ${new Date(financial_year_from).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}. Tracking only: invoices and trust accounting stay in your trust software.`}
                actions={
                    <a
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                        href="/agency/earnings/export"
                    >
                        Download CSV
                    </a>
                }
            />
            <FlashStatus />
            <SectionCard title="By agent">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted">
                                <th className="py-2 pr-3 font-medium">Agent</th>
                                <th className="py-2 pr-3 font-medium">Split</th>
                                <th className="py-2 pr-3 font-medium">Forecast</th>
                                <th className="py-2 pr-3 font-medium">Under contract</th>
                                <th className="py-2 pr-3 font-medium">Unconditional</th>
                                <th className="py-2 pr-3 font-medium">Settled</th>
                                <th className="py-2 font-medium">Their take-home (settled)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-brand-line divide-y">
                            {agents.map((r) => (
                                <tr key={r.id}>
                                    <td className="py-2 pr-3 font-medium">{r.name}</td>
                                    <td className="py-2 pr-3">
                                        <SplitInput row={r} />
                                    </td>
                                    <td className="py-2 pr-3">{money(r.forecast)}</td>
                                    <td className="py-2 pr-3">{money(r.under_contract)}</td>
                                    <td className="py-2 pr-3">{money(r.unconditional)}</td>
                                    <td className="py-2 pr-3">{money(r.settled)}</td>
                                    <td className="py-2">{r.take_home ? money(r.take_home.settled) : '—'}</td>
                                </tr>
                            ))}
                            <tr className="font-semibold">
                                <td className="py-2 pr-3">Agency</td>
                                <td />
                                <td className="py-2 pr-3">{money(total('forecast'))}</td>
                                <td className="py-2 pr-3">{money(total('under_contract'))}</td>
                                <td className="py-2 pr-3">{money(total('unconditional'))}</td>
                                <td className="py-2 pr-3">{money(total('settled'))}</td>
                                <td />
                            </tr>
                        </tbody>
                    </table>
                </div>
            </SectionCard>
        </BackOfficeShell>
    );
}
