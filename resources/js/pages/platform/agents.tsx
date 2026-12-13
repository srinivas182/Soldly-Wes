import { router, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import { AgentCard, type AgentCardData } from '@/components/soldly/agent-card';
import { SuburbInput } from '@/components/soldly/suburb-input';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface AgentsProps {
    filters: { place: string; name: string };
    agents: AgentCardData[];
    maxPicks: number;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';

/** Find an agent (Sprint 29.3): search, compare, and pick up to three for appraisals. */
export default function Agents({ filters, agents, maxPicks }: AgentsProps) {
    const { brand } = usePage<SharedData>().props;
    const brandName = brand?.name ?? 'SoldSolo';
    const [form, setForm] = useState(filters);
    // Agents already picked on the appraisal form come back picked ("Add another agent").
    const [picked, setPicked] = useState<number[]>(() => {
        if (typeof window === 'undefined') return [];
        const ids = new URLSearchParams(window.location.search).get('picked') ?? '';
        return ids
            .split(',')
            .map(Number)
            .filter((n) => Number.isInteger(n) && n > 0)
            .slice(0, maxPicks);
    });

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(
            '/agents',
            {
                ...Object.fromEntries(Object.entries(form).filter(([, v]) => v.trim() !== '')),
                ...(picked.length ? { picked: picked.join(',') } : {}),
            },
            { preserveScroll: true },
        );
    };
    const toggle = (id: number) => setPicked((now) => (now.includes(id) ? now.filter((p) => p !== id) : now.length < maxPicks ? [...now, id] : now));
    const full = picked.length >= maxPicks;

    return (
        <PlatformLayout title="Find a real estate agent">
            <section className="mx-auto max-w-6xl px-4 py-8 pb-28 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Find a real estate agent</h1>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    Compare local agents by the suburbs they cover, their homes for sale and sold, and their sellers' reviews. Pick up to {maxPicks}{' '}
                    and ask them all for a free appraisal in one go. Only the agents you pick get your details.
                </p>

                <form onSubmit={search} role="search" className="border-brand-line mt-6 grid gap-3 rounded-2xl border bg-white p-4 sm:grid-cols-5">
                    <SuburbInput
                        label="Suburb or postcode"
                        labelClassName="text-sm font-medium sm:col-span-2"
                        className={field}
                        value={form.place}
                        suggestUrl="/suggest/suburbs"
                        onChange={(place) => setForm({ ...form, place })}
                    />
                    <label className="text-sm font-medium sm:col-span-2">
                        Agent's name (optional)
                        <input className={field} value={form.name} maxLength={80} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                    </label>
                    <div className="flex items-end">
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-11 w-full items-center justify-center rounded-full px-6 font-semibold text-white"
                        >
                            Search
                        </button>
                    </div>
                </form>

                <p role="status" className="text-brand-muted mt-6 text-sm">
                    {agents.length === 0
                        ? filters.place
                            ? `No agents cover ${filters.place} yet. Try a nearby suburb or postcode.`
                            : 'No agents match yet.'
                        : `${agents.length} ${agents.length === 1 ? 'agent' : 'agents'}${filters.place ? ` covering ${filters.place}` : ''}`}
                </p>
                <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {agents.map((agent) => {
                        const on = picked.includes(agent.id);
                        return (
                            <AgentCard
                                key={agent.id}
                                agent={agent}
                                brand={brandName}
                                action={
                                    <label className={`flex min-h-11 items-center gap-2 text-sm font-medium ${!on && full ? 'opacity-60' : ''}`}>
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={on}
                                            disabled={!on && full}
                                            onChange={() => toggle(agent.id)}
                                        />
                                        Ask {agent.name} for an appraisal
                                    </label>
                                }
                            />
                        );
                    })}
                </div>
            </section>

            {picked.length > 0 && (
                <div
                    role="region"
                    aria-label="Your appraisal request"
                    className="border-brand-line fixed inset-x-0 bottom-0 z-40 border-t bg-white shadow-lg"
                >
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                        <p className="text-sm font-medium">
                            {picked.length} of {maxPicks} agents picked
                            {full ? ' (the most you can ask)' : ''}
                        </p>
                        <a
                            href={`/appraisal?agents=${picked.join(',')}`}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 text-sm font-semibold text-white"
                        >
                            Ask for {picked.length === 1 ? 'an appraisal' : `${picked.length} appraisals`}
                        </a>
                    </div>
                </div>
            )}
        </PlatformLayout>
    );
}
