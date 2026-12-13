import { Link } from '@inertiajs/react';

import { LogTouch } from '@/components/soldly/log-touch';

export interface CallListPerson {
    contact: { id: number; name: string; mobile: string | null; mobile_e164: string | null; email: string | null };
    score: number;
    reasons: string[];
}

/** One person on "who to call today": why, and a one-tap call (Sprint 33.1). */
export function CallListItem({ person, outcomes }: { person: CallListPerson; outcomes?: Record<string, string> }) {
    const c = person.contact;

    return (
        <li className="py-3 text-sm">
            <Link href={`/agent/contacts/${c.id}`} className="font-semibold underline">
                {c.name}
            </Link>
            <ul className="text-brand-muted mt-0.5 text-xs">
                {person.reasons.map((r) => (
                    <li key={r}>{r}</li>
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
        </li>
    );
}
