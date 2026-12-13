import { Link, router } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AgentNumbersProps {
    team: { id: number; name: string; number: string | null }[];
    available: boolean;
    usage: { period: string; allowance: number; used: number; sms: number; whatsapp: number; over: number };
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium disabled:opacity-50';

/** Give agents their own Australian mobile number for two-way texts (Sprint 33.6). */
export default function AgentNumbers({ team, available, usage }: AgentNumbersProps) {
    return (
        <BackOfficeShell area="agency" title="Text numbers">
            <PageHeader
                title="Text numbers"
                description="An agent with their own number texts from it, and replies land in their inbox. Their texts count against your agency’s allowance like any other."
                actions={
                    <Link href="/agency/team" className={ghost}>
                        Team
                    </Link>
                }
            />
            <FlashStatus />
            {!available && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    Own numbers start once Soldly’s Australian number registration is approved. Until then, texts go from Soldly’s number.
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="Your team">
                    <ul className="divide-brand-line divide-y">
                        {team.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                <span>
                                    <span className="font-medium">{m.name}</span>
                                    {m.number && <span className="text-brand-muted"> · {m.number}</span>}
                                </span>
                                {m.number ? (
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() => router.delete(`/agency/agent-numbers/${m.id}`, { preserveScroll: true })}
                                    >
                                        Give the number back
                                    </button>
                                ) : (
                                    <button
                                        type="button"
                                        className={ghost}
                                        disabled={!available}
                                        onClick={() => router.post(`/agency/agent-numbers/${m.id}`, {}, { preserveScroll: true })}
                                    >
                                        Get a number
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
                <SectionCard title="Texts this month">
                    <p className="text-sm">
                        {usage.used} of {usage.allowance} included message parts used ({usage.sms} texts, {usage.whatsapp} WhatsApp).
                        {usage.over > 0 ? ` ${usage.over} over the allowance, added to next month’s bill.` : ''}
                    </p>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
