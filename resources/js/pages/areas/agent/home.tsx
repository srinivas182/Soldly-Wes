import { type Availability, AvailabilityCard } from '@/components/soldly/availability-card';
import { Calendar } from 'lucide-react';

import {
    type DashboardAction,
    TodayActions,
    type TodayGroup,
    TodayInspections,
    type WaitingBuyer,
    WaitingList,
    type WeekNumbers,
    WeekTiles,
} from '@/components/soldly/action-dashboard';
import { ActionItem } from '@/components/soldly/action-item';
import { CallListItem } from '@/components/soldly/call-list';
import { MorningBriefCard, NotesCapture } from '@/components/soldly/copilot';
import { EmptyState } from '@/components/soldly/empty-state';
import {
    Calendars,
    Earnings,
    MailboxAndNumber,
    type MyDayData,
    MyDayTasks,
    NextUp,
    PipelineAndListings,
    Timeline,
    useOfflineMyDay,
} from '@/components/soldly/my-day';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';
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
    /** The property's time zone (Sprint 24.1). */
    tz?: string | null;
}

const time = (iso: string, tz?: string | null) =>
    new Date(iso).toLocaleString('en-AU', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        ...(tz ? { timeZone: tz } : {}),
    });

interface AgentHomeProps {
    /** Legacy enquiry list; buyers waiting now come from the inbox. */
    enquiries?: AgentEnquiry[];
    inspections: AgentInspection[];
    actions?: DashboardAction[];
    waiting?: WaitingBuyer[];
    today?: TodayGroup[];
    week?: WeekNumbers;
    availability?: Availability | null;
    myDay?: MyDayData | null;
    /** Whether voice notes are switched on for the copilot (Sprint 14.5). */
    copilotVoice?: boolean;
}

export default function AgentHome({
    inspections,
    actions = [],
    waiting = [],
    today = [],
    week,
    availability = null,
    myDay = null,
    copilotVoice = false,
    network = null,
}: AgentHomeProps & { network?: { status: string; label: string; name: string } | null }) {
    const { auth } = usePage<SharedData>().props;
    useOfflineMyDay();

    return (
        <BackOfficeShell area="agent" title="My day">
            <PageHeader
                title={`Your day, ${auth.user.name.split(' ')[0]}`}
                description={`${plural(inspections.length, 'upcoming inspection')} · ${plural(waiting.length, 'buyer')} waiting`}
            />
            {network && (
                <p className={`mb-5 rounded-xl p-3 text-sm ${network.status === 'paused' ? 'bg-tone-amber-bg' : 'bg-brand-cream'}`}>
                    {network.name} membership: {network.label}.{' '}
                    <a href="/agent/network" className="font-semibold underline">
                        Your membership
                    </a>
                </p>
            )}
            {availability && (
                <div className="mb-5">
                    <AvailabilityCard availability={availability} url="/agent/availability" />
                </div>
            )}
            {myDay?.next_inspection && (
                <div className="mb-5">
                    <NextUp next={myDay.next_inspection} />
                </div>
            )}
            <div className="mb-5 grid gap-5 xl:grid-cols-2">
                <MorningBriefCard area="agent" />
                <NotesCapture area="agent" voice={copilotVoice} />
            </div>
            {myDay?.call_list && myDay.call_list.length > 0 && (
                <div className="mb-5">
                    <SectionCard title="Who to call today">
                        <ul className="divide-brand-line divide-y">
                            {myDay.call_list.map((p) => (
                                <CallListItem key={p.contact.id} person={p} />
                            ))}
                        </ul>
                        <a href="/agent/call-list" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                            See everyone to call
                        </a>
                    </SectionCard>
                </div>
            )}
            <TodayActions actions={actions} />
            {myDay && (
                <div className="mb-5 grid gap-5 xl:grid-cols-2">
                    <Timeline items={myDay.timeline} />
                    <MyDayTasks tasks={myDay.tasks} repeats={myDay.repeats} />
                </div>
            )}
            <div className="mb-5 grid gap-5 xl:grid-cols-2">
                <WaitingList waiting={waiting} area="agent" />
                <TodayInspections groups={today} />
            </div>
            {week && <WeekTiles week={week} />}
            {myDay && (
                <div className="mb-5 space-y-5">
                    <PipelineAndListings pipeline={myDay.pipeline} listings={myDay.listings} />
                    <div className="grid gap-5 xl:grid-cols-2">
                        <Earnings earnings={myDay.earnings} />
                        <Calendars calendars={myDay.calendars} />
                        {myDay.mailbox && <MailboxAndNumber mailbox={myDay.mailbox} number={myDay.number ?? null} />}
                    </div>
                </div>
            )}

            <SectionCard title="Upcoming inspections">
                {inspections.length === 0 ? (
                    <EmptyState icon={Calendar} title="No inspections booked" />
                ) : (
                    <ul>
                        {inspections.map((inspection) => (
                            <ActionItem
                                key={inspection.id}
                                icon={Calendar}
                                title={<b>{time(inspection.startsAt, inspection.tz)}</b>}
                                description={`${inspection.type === 'open_home' ? 'Open home' : 'Private inspection'} · ${inspection.listing ?? ''}`}
                            />
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
