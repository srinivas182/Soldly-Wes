import { Calendar, Inbox } from 'lucide-react';

import { ActionItem } from '@/components/soldly/action-item';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

interface AgentEnquiry {
    id: number;
    name: string | null;
    source: string;
    message: string | null;
    listing: string | null;
    receivedAt: string;
}

interface AgentInspection {
    id: number;
    startsAt: string;
    endsAt: string;
    listing: string | null;
    type: string;
}

const time = (iso: string) =>
    new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

export default function AgentHome({ enquiries, inspections }: { enquiries: AgentEnquiry[]; inspections: AgentInspection[] }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="agent" title="My day">
            <PageHeader
                title={`Your day, ${auth.user.name.split(' ')[0]}`}
                description={`${inspections.length} upcoming inspections · ${enquiries.length} enquiries waiting`}
            />

            <div className="grid gap-5 xl:grid-cols-[1fr_380px]">
                <SectionCard title="Enquiries waiting for a reply">
                    {enquiries.length === 0 ? (
                        <EmptyState icon={Inbox} title="All caught up">
                            New enquiries from every channel will appear here.
                        </EmptyState>
                    ) : (
                        <ul>
                            {enquiries.map((enquiry) => (
                                <ActionItem
                                    key={enquiry.id}
                                    icon={Inbox}
                                    tone="blue"
                                    title={
                                        <>
                                            <b>{enquiry.name ?? 'Unknown'}</b> · {enquiry.source}
                                            {enquiry.listing && <span className="text-brand-muted"> · {enquiry.listing}</span>}
                                        </>
                                    }
                                    description={enquiry.message}
                                />
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Upcoming inspections">
                    {inspections.length === 0 ? (
                        <EmptyState icon={Calendar} title="No inspections booked" />
                    ) : (
                        <ul>
                            {inspections.map((inspection) => (
                                <ActionItem
                                    key={inspection.id}
                                    icon={Calendar}
                                    title={<b>{time(inspection.startsAt)}</b>}
                                    description={`${inspection.type === 'open_home' ? 'Open home' : 'Private inspection'} · ${inspection.listing ?? ''}`}
                                />
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
