import { Link, usePage } from '@inertiajs/react';

import { type CallListPerson, CallListItem } from '@/components/soldly/call-list';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

/** Who to call today, ranked, with the reason for each person (Sprint 33.1). */
interface Upcoming {
    contact_id: number;
    name: string;
    when: string;
    what: string;
}

export default function CallList({
    people,
    outcomes,
    upcoming = [],
}: {
    people: CallListPerson[];
    outcomes: Record<string, string>;
    upcoming?: Upcoming[];
}) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="agent" title="Who to call today">
            <PageHeader
                title="Who to call today"
                description="Most important first. Say what happened after each call and they move off the list for three days."
            />
            <StatStrip
                stats={[
                    { label: 'To call today', value: people.length, tone: people.length > 0 ? 'alert' : 'normal' },
                    { label: 'Planned for this week', value: upcoming.length },
                    { label: 'With a mobile', value: people.filter((p) => p.contact.mobile_e164).length },
                    { label: 'Email only', value: people.filter((p) => !p.contact.mobile_e164 && p.contact.email).length },
                ]}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
                <SectionCard title={people.length === 0 ? 'All done' : `${people.length} people`}>
                    {people.length === 0 ? (
                        <p className="text-sm">Nobody needs a call right now. New enquiries and open home visitors appear here as they come in.</p>
                    ) : (
                        <ol className="divide-brand-line divide-y">
                            {people.map((p) => (
                                <CallListItem key={p.contact.id} person={p} outcomes={outcomes} />
                            ))}
                        </ol>
                    )}
                </SectionCard>
                {/* Sprint 54.1 (QA, 22 Dec 2026): calls planned for later this week, so a call-back set for Friday is visible now. */}
                <div>
                    <SectionCard title="Coming up this week">
                        {upcoming.length === 0 ? (
                            <p className="text-sm">
                                No calls planned for the next 7 days. Add one with <strong>Add</strong> at the top, or from a contact.
                            </p>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {upcoming.map((u) => (
                                    <li
                                        key={`${u.contact_id}-${u.when}-${u.what}`}
                                        className="flex flex-wrap items-center justify-between gap-2 py-3"
                                    >
                                        <span>
                                            <Link
                                                href={`/agent/contacts/${u.contact_id}`}
                                                className="font-semibold underline-offset-4 hover:underline"
                                            >
                                                {u.name}
                                            </Link>
                                            <span className="text-brand-muted"> · {u.what}</span>
                                        </span>
                                        <span className="text-sm font-medium">{u.when}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}
