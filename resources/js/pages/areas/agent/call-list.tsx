import { usePage } from '@inertiajs/react';

import { type CallListPerson, CallListItem } from '@/components/soldly/call-list';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

/** Who to call today, ranked, with the reason for each person (Sprint 33.1). */
export default function CallList({ people, outcomes }: { people: CallListPerson[]; outcomes: Record<string, string> }) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="agent" title="Who to call today">
            <PageHeader
                title="Who to call today"
                description="People who enquired, came to an open home, clicked your emails, or are due a call, most important first. Say what happened after each call and they move off the list for three days."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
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
        </BackOfficeShell>
    );
}
