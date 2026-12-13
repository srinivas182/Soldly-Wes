import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';

export interface ContactPlans {
    active: { id: number; plan: string; step: number; steps: number; next_at: string | null }[];
    available: { id: number; name: string }[];
}

/** The follow-up plans a person is on, with Stop, and Add to plan (Sprint 33.4). */
export function ContactPlansCard({ area, contactId, plans }: { area: 'agent' | 'agency'; contactId: number; plans: ContactPlans }) {
    const [planId, setPlanId] = useState(plans.available[0]?.id ?? 0);
    const when = (iso: string | null) =>
        iso ? new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : null;

    return (
        <SectionCard title="Follow-up plans">
            {plans.active.length === 0 ? (
                <p className="text-brand-muted text-sm">Not on any plan.</p>
            ) : (
                <ul className="grid gap-2 text-sm">
                    {plans.active.map((e) => (
                        <li key={e.id} className="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                <span className="font-medium">{e.plan}</span>{' '}
                                <span className="text-brand-muted">
                                    step {Math.min(e.step + 1, e.steps)} of {e.steps}
                                    {e.next_at ? `, next ${when(e.next_at)}` : ''}
                                </span>
                            </span>
                            <button
                                type="button"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                                onClick={() => router.post(`/${area}/plan-enrolments/${e.id}/stop`, {}, { preserveScroll: true })}
                            >
                                Stop
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {plans.available.length > 0 ? (
                <div className="mt-3 flex flex-wrap items-end gap-2">
                    <label className="text-sm font-medium">
                        Add to a plan
                        <select
                            className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-2 text-sm"
                            value={planId}
                            onChange={(e) => setPlanId(Number(e.target.value))}
                        >
                            {plans.available.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button
                        type="button"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                        onClick={() => router.post(`/${area}/contacts/${contactId}/plans`, { plan_id: planId }, { preserveScroll: true })}
                    >
                        Add
                    </button>
                </div>
            ) : (
                <p className="text-brand-muted mt-3 text-sm">
                    No plans are switched on yet.{' '}
                    <Link href={`/${area}/plans`} className="underline">
                        See plans
                    </Link>
                </p>
            )}
        </SectionCard>
    );
}
