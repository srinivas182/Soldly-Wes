import { router, usePage } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface LastRefresh {
    at: string;
    ok: boolean;
    source: string;
    result: { added: number; updated: number; skipped: number; total: number } | null;
    error: string | null;
}

interface SuburbsProps {
    status: { total: number; by_state: Record<string, number>; source: string; last: LastRefresh | null };
    full: number;
    filters: { q: string; state: string };
    states: string[];
    suburbs: {
        data: { id: number; name: string; state: string; postcode: string; mapped: boolean }[];
        total: number;
        current: number;
        last: number;
        prev: string | null;
        next: string | null;
    };
    canRefresh: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';

function when(iso: string): string {
    return new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Australia/Sydney' });
}

/** Admin, Platform, Suburbs (Sprint 29.9): the suburb list everyone searches, and its Refresh button. */
export default function Suburbs({ status, full, filters, states, suburbs, canRefresh }: SuburbsProps) {
    const { flash } = usePage<SharedData>().props;
    const [form, setForm] = useState(filters);
    const [busy, setBusy] = useState(false);
    const short = status.total < full;

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/admin/suburbs', Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '')), { preserveScroll: true });
    };
    const refresh = () => {
        setBusy(true);
        router.post('/admin/suburbs/refresh', {}, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <BackOfficeShell area="admin" title="Suburbs">
            <PageHeader
                title="Suburbs"
                description="Every Australian suburb and postcode that search, suggestions, Find an agent and alerts use."
                actions={
                    canRefresh ? (
                        <button
                            type="button"
                            onClick={refresh}
                            disabled={busy}
                            className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            <RefreshCw className={`size-4 ${busy ? 'animate-spin' : ''}`} aria-hidden="true" />
                            Refresh the list
                        </button>
                    ) : undefined
                }
            />

            {flash?.status === 'suburbs-refreshing' && (
                <p role="status" className="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    Refreshing in the background. It takes a minute or two; reload this page to see the result.
                </p>
            )}

            <div className="grid gap-6 lg:grid-cols-[20rem_1fr]">
                <SectionCard title="The list">
                    <p className="text-3xl font-bold">{status.total.toLocaleString('en-AU')}</p>
                    <p className="text-brand-muted text-sm">suburbs loaded</p>
                    {short && (
                        <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                            Only part of the list is loaded, so some suburbs won't be found.{' '}
                            {canRefresh ? 'Press Refresh the list.' : 'Ask a super admin to refresh it.'}
                        </p>
                    )}
                    <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        {Object.entries(status.by_state).map(([state, n]) => (
                            <div key={state} className="contents">
                                <dt>{state}</dt>
                                <dd className="text-right font-medium">{n.toLocaleString('en-AU')}</dd>
                            </div>
                        ))}
                    </dl>
                    <h3 className="mt-5 text-sm font-semibold">Last refresh</h3>
                    {status.last ? (
                        <div className="mt-1 text-sm">
                            <p>
                                {when(status.last.at)}: {status.last.ok ? 'worked' : 'failed'}
                            </p>
                            {status.last.ok && status.last.result && (
                                <p className="text-brand-muted">
                                    {status.last.result.added.toLocaleString('en-AU')} new, {status.last.result.updated.toLocaleString('en-AU')}{' '}
                                    updated
                                </p>
                            )}
                            {!status.last.ok && status.last.error && <p className="text-red-700">{status.last.error}</p>}
                        </div>
                    ) : (
                        <p className="text-brand-muted mt-1 text-sm">Not refreshed yet.</p>
                    )}
                    <h3 className="mt-5 text-sm font-semibold">Where it comes from</h3>
                    <p className="text-brand-muted mt-1 text-sm break-all">{status.source}</p>
                    <p className="text-brand-muted mt-1 text-xs">
                        Australian Postcodes by Matthew Proctor, which its author describes as public domain. Refreshing adds and updates suburbs; it
                        never removes one, so homes, territories and alerts keep working.
                    </p>
                </SectionCard>

                <SectionCard title="Find a suburb">
                    <form onSubmit={search} role="search" className="grid gap-3 sm:grid-cols-[1fr_10rem_auto]">
                        <label className="text-sm font-medium">
                            Suburb or postcode
                            <input className={field} value={form.q} maxLength={60} onChange={(e) => setForm({ ...form, q: e.target.value })} />
                        </label>
                        <label className="text-sm font-medium">
                            State
                            <select className={field} value={form.state} onChange={(e) => setForm({ ...form, state: e.target.value })}>
                                <option value="">All</option>
                                {states.map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="flex items-end">
                            <button
                                type="submit"
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Search
                            </button>
                        </div>
                    </form>
                    <p role="status" className="text-brand-muted mt-4 text-sm">
                        {suburbs.total.toLocaleString('en-AU')} {suburbs.total === 1 ? 'suburb' : 'suburbs'}
                    </p>
                    <div className="mt-2 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-brand-line border-b">
                                    <th className="py-2 pr-4 font-semibold">Suburb</th>
                                    <th className="py-2 pr-4 font-semibold">State</th>
                                    <th className="py-2 pr-4 font-semibold">Postcode</th>
                                    <th className="py-2 font-semibold">On the map</th>
                                </tr>
                            </thead>
                            <tbody>
                                {suburbs.data.map((s) => (
                                    <tr key={s.id} className="border-brand-line border-b last:border-0">
                                        <td className="py-2 pr-4">{s.name}</td>
                                        <td className="py-2 pr-4">{s.state}</td>
                                        <td className="py-2 pr-4">{s.postcode}</td>
                                        <td className="py-2">{s.mapped ? 'Yes' : 'No'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {suburbs.last > 1 && (
                        <nav aria-label="Pages" className="mt-4 flex items-center justify-between text-sm">
                            {suburbs.prev ? (
                                <a href={suburbs.prev} rel="prev" className="font-medium underline">
                                    Previous
                                </a>
                            ) : (
                                <span />
                            )}
                            <span>
                                Page {suburbs.current} of {suburbs.last}
                            </span>
                            {suburbs.next ? (
                                <a href={suburbs.next} rel="next" className="font-medium underline">
                                    Next
                                </a>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
