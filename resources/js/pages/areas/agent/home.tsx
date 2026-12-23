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
import { buttonPrimary, button as outline, StatStrip } from '@/components/soldly/workspace';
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

    const tasksDue = myDay ? myDay.tasks.overdue.length + myDay.tasks.today.length : 0;
    const today_ = new Date().toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long' });

    // Sprint 57.1 (owner, 23 Dec 2026): numbers first, then the work in one column and the helpers beside it.
    return (
        <BackOfficeShell area="agent" title="My day">
            <PageHeader
                title={`Good day, ${auth.user.name.split(' ')[0]}`}
                description={today_}
                actions={
                    <>
                        <a href="/agent/call-list" className={outline}>
                            Who to call
                        </a>
                        <a href="/agent/inbox" className={buttonPrimary}>
                            Open the inbox
                        </a>
                    </>
                }
            />
            <StatStrip
                stats={[
                    { label: 'Buyers waiting for a reply', value: waiting.length, tone: waiting.length > 0 ? 'alert' : 'normal' },
                    { label: 'People to call', value: myDay?.call_list?.length ?? 0 },
                    { label: 'Tasks due today', value: tasksDue, tone: myDay && myDay.tasks.overdue.length > 0 ? 'alert' : 'normal' },
                    { label: 'Inspections coming up', value: inspections.length },
                ]}
            />
            {network && (
                <p className={`mb-5 rounded-xl p-3 text-sm ${network.status === 'paused' ? 'bg-tone-amber-bg' : 'bg-brand-cream'}`}>
                    {network.name} membership: {network.label}.{' '}
                    <a href="/agent/network" className="font-semibold underline">
                        Your membership
                    </a>
                </p>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
                <div className="grid min-w-0 content-start gap-5">
                    {myDay?.next_inspection && <NextUp next={myDay.next_inspection} />}
                    <TodayActions actions={actions} />
                    <WaitingList waiting={waiting} area="agent" />
                    {myDay?.call_list && myDay.call_list.length > 0 && (
                        <SectionCard title="Who to call today">
                            <ul className="divide-brand-line divide-y">
                                {myDay.call_list.slice(0, 5).map((p) => (
                                    <CallListItem key={p.contact.id} person={p} />
                                ))}
                            </ul>
                            <a href="/agent/call-list" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                                See everyone to call
                            </a>
                        </SectionCard>
                    )}
                    {myDay && <MyDayTasks tasks={myDay.tasks} repeats={myDay.repeats} />}
                    {myDay && <Timeline items={myDay.timeline} />}
                </div>
                <div className="grid min-w-0 content-start gap-5">
                    <MorningBriefCard area="agent" />
                    <NotesCapture area="agent" voice={copilotVoice} />
                    <TodayInspections groups={today} />
                    <SectionCard title="Upcoming inspections">
                        {inspections.length === 0 ? (
                            <EmptyState icon={Calendar} title="No inspections booked">
                                Add open homes from Inspections.
                            </EmptyState>
                        ) : (
                            <ul>
                                {inspections.slice(0, 6).map((inspection) => (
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
                    {availability && <AvailabilityCard availability={availability} url="/agent/availability" />}
                </div>
            </div>
            {week && (
                <div className="mt-5">
                    <WeekTiles week={week} />
                </div>
            )}
            {myDay && (
                <div className="mt-5 space-y-5">
                    <PipelineAndListings pipeline={myDay.pipeline} listings={myDay.listings} />
                    <div className="grid gap-5 xl:grid-cols-2">
                        <Earnings earnings={myDay.earnings} />
                        <Calendars calendars={myDay.calendars} />
                        {myDay.mailbox && <MailboxAndNumber mailbox={myDay.mailbox} number={myDay.number ?? null} />}
                    </div>
                </div>
            )}
        </BackOfficeShell>
    );
}
