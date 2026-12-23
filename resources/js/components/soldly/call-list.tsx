import { Link } from '@inertiajs/react';

import { LogTouch } from '@/components/soldly/log-touch';
import { Initials } from '@/components/soldly/workspace';

export interface CallListPerson {
    contact: { id: number; name: string; mobile: string | null; mobile_e164: string | null; email: string | null };
    score: number;
    reasons: string[];
}

/** One person on "who to call today": why, and a one-tap call (Sprint 33.1). */
export function CallListItem({ person, outcomes }: { person: CallListPerson; outcomes?: Record<string, string> }) {
    const c = person.contact;

    return (
        <li className="flex gap-3 py-3 text-sm">
            <Initials name={c.name} />
            <div className="min-w-0 flex-1">
                <Link href={`/agent/contacts/${c.id}`} className="font-semibold hover:underline">
                    {c.name}
                </Link>
                <ul className="text-brand-muted mt-0.5 text-xs">
                    {person.reasons.map((r, n) => (
                        <li key={r} className={n === 0 ? 'text-brand-ink font-medium' : undefined}>
                            {r}
                        </li>
                    ))}
                </ul>
                <div className="mt-2">
                    {outcomes ? (
                        <LogTouch base={`/agent/contacts/${c.id}`} name={c.name} mobile={c.mobile_e164} email={c.email} outcomes={outcomes} compact />
                    ) : (
                        c.mobile_e164 && (
                            <a
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                                href={`tel:${c.mobile_e164}`}
                                aria-label={`Call ${c.name}`}
                            >
                                Call {c.mobile}
                            </a>
                        )
                    )}
                </div>
            </div>
        </li>
    );
}
