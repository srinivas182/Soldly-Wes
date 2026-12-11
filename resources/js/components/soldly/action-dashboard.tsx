import { Link } from '@inertiajs/react';
import {
    Bot,
    CalendarCheck,
    CalendarClock,
    CheckCircle2,
    CircleAlert,
    Clock,
    HandCoins,
    type LucideIcon,
    MessageSquare,
    UserCheck,
} from 'lucide-react';

import { ActionItem } from './action-item';
import { EmptyState } from './empty-state';
import { KpiTile } from './kpi-tile';
import { SectionCard } from './section-card';
import { type Tone } from './status-badge';

export interface DashboardAction {
    key: string;
    tone: string;
    title: string;
    detail: string | null;
    href: string | null;
    label: string | null;
}

export interface WaitingBuyer {
    id: number;
    name: string;
    listing: string | null;
    minutes: number;
    assistant: boolean;
    href: string;
}

export interface TodayGroup {
    host: string;
    inspections: { id: number; when: string; address: string; booked: number; href: string }[];
}

export interface WeekNumbers {
    views: number;
    views_before: number;
    portal_views: number;
    saves: number;
    enquiries: number;
    enquiries_before: number;
    attendees: number;
    feedback: number;
}

const icons: Record<string, LucideIcon> = {
    reply: MessageSquare,
    requests: UserCheck,
    'follow-up': CheckCircle2,
    approvals: CircleAlert,
    offers: HandCoins,
    'offers-expiring': Clock,
    counters: HandCoins,
};

function iconFor(key: string): LucideIcon {
    if (key.startsWith('inspection-')) return CalendarCheck;
    if (key.startsWith('portal-') || key.startsWith('review-') || key.startsWith('price-')) return CircleAlert;
    if (key.startsWith('round-')) return CalendarClock;
    return icons[key] ?? Clock;
}

export function waitedFor(minutes: number): string {
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 1440) return `${Math.floor(minutes / 60)} h`;
    return `${Math.floor(minutes / 1440)} d`;
}

/** Today's actions, most urgent first. Each opens the page where it gets done. */
export function TodayActions({ actions, title = 'To do today' }: { actions: DashboardAction[]; title?: string }) {
    return (
        <SectionCard title={title} className="mb-5">
            {actions.length === 0 ? (
                <EmptyState icon={CheckCircle2} title="All done for now">
                    New buyer messages, inspection requests and anything that needs fixing will show here.
                </EmptyState>
            ) : (
                <ul aria-label={title}>
                    {actions.map((action) => (
                        <ActionItem
                            key={action.key}
                            icon={iconFor(action.key)}
                            tone={action.tone as Tone}
                            title={<b>{action.title}</b>}
                            description={action.detail}
                            action={
                                action.href && action.label ? (
                                    <Link
                                        href={action.href}
                                        className="border-brand-line inline-flex min-h-10 shrink-0 items-center rounded-full border px-4 text-sm font-semibold"
                                        aria-label={`${action.label}: ${action.title}`}
                                    >
                                        {action.label}
                                    </Link>
                                ) : undefined
                            }
                        />
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}

function change(now: number, before: number): { note?: string; trend: 'up' | 'down' | 'neutral' } {
    if (before === 0) return { trend: 'neutral', note: now > 0 ? 'New this week' : undefined };
    const pct = Math.round(((now - before) / before) * 100);
    if (pct === 0) return { trend: 'neutral', note: 'Same as last week' };
    return { trend: pct > 0 ? 'up' : 'down', note: `${pct > 0 ? '+' : ''}${pct}% on last week` };
}

/** The last seven days against the week before. */
export function WeekTiles({ week }: { week: WeekNumbers }) {
    const views = change(week.views, week.views_before);
    const enquiries = change(week.enquiries, week.enquiries_before);

    return (
        <section aria-label="This week" className="mb-5">
            <h2 className="mb-3 text-base font-semibold">This week</h2>
            <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <KpiTile label="Views on SoldSolo" value={week.views} note={views.note} trend={views.trend} />
                <KpiTile label="Views and saves on portals" value={`${week.portal_views} · ${week.saves}`} note="From portals that report them" />
                <KpiTile label="Buyer enquiries" value={week.enquiries} note={enquiries.note} trend={enquiries.trend} />
                <KpiTile label="Inspected" value={week.attendees} note={week.feedback > 0 ? `${week.feedback} gave feedback` : undefined} />
            </div>
        </section>
    );
}

/** Buyers waiting for a reply, longest first. */
export function WaitingList({ waiting, area }: { waiting: WaitingBuyer[]; area: string }) {
    return (
        <SectionCard title="Waiting longest" action={{ label: 'Open the inbox', href: `/${area}/inbox` }}>
            {waiting.length === 0 ? (
                <EmptyState icon={MessageSquare} title="No one is waiting">
                    Buyers waiting for a reply show here, longest first.
                </EmptyState>
            ) : (
                <ul>
                    {waiting.map((w) => (
                        <ActionItem
                            key={w.id}
                            icon={w.assistant ? Bot : MessageSquare}
                            tone={w.minutes >= 60 ? 'red' : 'orange'}
                            title={
                                <Link href={w.href} className="font-semibold underline-offset-2 hover:underline">
                                    {w.name}
                                </Link>
                            }
                            description={[w.listing, w.assistant ? 'Handed over by the AI assistant' : null].filter(Boolean).join(' · ')}
                            action={<span className="text-sm font-semibold">{waitedFor(w.minutes)}</span>}
                        />
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}

/** Today's inspections, grouped by who is running them. */
export function TodayInspections({ groups }: { groups: TodayGroup[] }) {
    return (
        <SectionCard title="Today's inspections">
            {groups.length === 0 ? (
                <EmptyState icon={CalendarCheck} title="No inspections today" />
            ) : (
                <div className="grid gap-4">
                    {groups.map((group) => (
                        <div key={group.host}>
                            <h3 className="text-brand-muted text-xs font-semibold uppercase">{group.host}</h3>
                            <ul>
                                {group.inspections.map((i) => (
                                    <ActionItem
                                        key={i.id}
                                        icon={CalendarCheck}
                                        tone="blue"
                                        title={
                                            <Link href={i.href} className="font-semibold underline-offset-2 hover:underline">
                                                {i.when}
                                            </Link>
                                        }
                                        description={`${i.address} · ${i.booked === 1 ? '1 booked' : `${i.booked} booked`}`}
                                    />
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}
        </SectionCard>
    );
}
