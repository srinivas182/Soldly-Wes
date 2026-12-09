import { type Availability, AvailabilityCard } from '@/components/soldly/availability-card';
import { Calendar } from 'lucide-react';

import {
    type DashboardAction,
    type TodayGroup,
    type WaitingBuyer,
    type WeekNumbers,
    TodayActions,
    TodayInspections,
    WaitingList,
    WeekTiles,
} from '@/components/soldly/action-dashboard';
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

interface AgentHomeProps {
    /** Legacy enquiry list; buyers waiting now come from the inbox. */
    enquiries?: AgentEnquiry[];
    inspections: AgentInspection[];
    actions?: DashboardAction[];
    waiting?: WaitingBuyer[];
    today?: TodayGroup[];
    week?: WeekNumbers;
    availability?: Availability | null;
}

export default function AgentHome({ inspections, actions = [], waiting = [], today = [], week, availability = null }: AgentHomeProps) {
    const { auth } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="agent" title="My day">
            <PageHeader
                title={`Your day, ${auth.user.name.split(' ')[0]}`}
                description={`${inspections.length} upcoming inspections · ${waiting.length} buyers waiting`}
            />
            {availability && <AvailabilityCard availability={availability} url="/agent/availability" />}
            <TodayActions actions={actions} />
            <div className="mb-5 grid gap-5 xl:grid-cols-2">
                <WaitingList waiting={waiting} area="agent" />
                <TodayInspections groups={today} />
            </div>
            {week && <WeekTiles week={week} />}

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
        </BackOfficeShell>
    );
}
