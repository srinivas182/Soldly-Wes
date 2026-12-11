import { router, usePage } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Props {
    available: boolean;
    voice: boolean;
    allowance: number;
    topupLeft: number;
    topup: { requests: number; price: string };
    topups: { id: number; requests: number; price: string; period: string; at: string }[];
    people: { name: string; used: number; features: Record<string, number> }[];
    outcomes: { used: number; edited: number; discarded: number };
    canBuy: boolean;
}

/** Copilot use this month (Sprint 14.5): each agent's requests, how useful drafts were, and top-ups. */
export default function CopilotUsage({ available, voice, allowance, topupLeft, topup, topups, people, outcomes, canBuy }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const drafts = outcomes.used + outcomes.edited + outcomes.discarded;
    const useful = drafts === 0 ? null : Math.round(((outcomes.used + outcomes.edited) / drafts) * 100);

    return (
        <BackOfficeShell area="agency" title="Copilot use">
            <PageHeader
                title="Copilot use"
                description={`Each agent has ${allowance} copilot requests a month on your plan. Searches and the morning brief don’t count.`}
            />
            <FlashStatus />
            {!available && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">The copilot isn’t switched on yet for SoldSolo. Searches still work.</p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="This month">
                    {people.length === 0 ? (
                        <p className="text-sm">Nobody has used the copilot this month.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Copilot requests by agent this month</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th scope="col" className="py-2">
                                        Agent
                                    </th>
                                    <th scope="col" className="py-2">
                                        Counted requests
                                    </th>
                                    <th scope="col" className="py-2">
                                        Used for
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-brand-line divide-y">
                                {people.map((p) => (
                                    <tr key={p.name}>
                                        <th scope="row" className="py-2 font-semibold">
                                            {p.name}
                                        </th>
                                        <td className="py-2">
                                            {p.used} of {allowance}
                                        </td>
                                        <td className="text-brand-muted py-2">
                                            {Object.entries(p.features)
                                                .map(([k, n]) => `${k} ${n}`)
                                                .join(' · ')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    <p className="text-brand-muted mt-4 text-sm">
                        {useful === null
                            ? 'Once agents use drafts, you’ll see how often they were useful.'
                            : `${useful}% of drafts were used or edited (${outcomes.used} used as written, ${outcomes.edited} edited, ${outcomes.discarded} thrown away).`}
                    </p>
                    <p className="text-brand-muted mt-2 text-sm">
                        Voice notes are {voice ? 'on' : 'not switched on yet'}. Prompts and answers are deleted after 30 days; only the counts are
                        kept.
                    </p>
                </SectionCard>
                <SectionCard title="Top-ups">
                    <p className="text-sm">
                        {topupLeft > 0
                            ? `${topupLeft} top-up requests left this month, shared by everyone at the agency.`
                            : `When agents run out, a top-up adds ${topup.requests} requests for the agency this month.`}
                    </p>
                    {canBuy ? (
                        <button
                            type="button"
                            className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                            onClick={() => router.post('/agency/copilot-usage/top-up', {}, { preserveScroll: true })}
                        >
                            Add {topup.requests} requests for {topup.price}
                        </button>
                    ) : (
                        <p className="text-brand-muted mt-3 text-sm">Your principal can add a top-up.</p>
                    )}
                    {errors.topup && (
                        <p role="alert" className="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">
                            {errors.topup}
                        </p>
                    )}
                    <p className="text-brand-muted mt-2 text-xs">
                        The top-up goes on your next SoldSolo invoice. Unused requests end with the month.
                    </p>
                    {topups.length > 0 && (
                        <ul className="mt-4 space-y-1 text-sm">
                            {topups.map((t) => (
                                <li key={t.id}>
                                    {t.period}: {t.requests} requests, {t.price}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
