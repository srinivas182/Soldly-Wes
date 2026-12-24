import { Link, router } from '@inertiajs/react';
import { Clock, Mail, MessageSquare, Phone } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import {
    button,
    buttonDanger,
    buttonPrimary,
    DetailCard,
    Fact,
    FilterTabs,
    Initials,
    MasterDetail,
    Pill,
    StatStrip,
    Toolbar,
    type PillTone,
} from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { cn } from '@/lib/utils';

interface LeadItem {
    key: string;
    type: 'seller' | 'buyer' | 'message';
    label: string;
    name: string;
    about: string;
    source: string;
    agent: string | null;
    phone: string | null;
    email: string | null;
    message: string | null;
    received: string;
    received_at: string;
    due_at: string | null;
    overdue: boolean;
    open: string;
    deal_id: number | null;
    conversation_id: number | null;
    contact_id: number | null;
    estimate?: string | null;
    history?: { at: string; text: string }[];
    /** Sprint 61.1: buying or selling, read from what they wrote. */
    intent?: 'buyer' | 'seller' | null;
    /** Sprint 61.1: already on the pipeline. */
    prospect_deal_id?: number | null;
    is_buyer?: boolean;
}

interface NewLeadsProps {
    area: 'agency' | 'agent';
    items: LeadItem[];
    agents: { id: number; name: string; role?: string }[];
    agent: number | null;
    replyTimes: { agent: string; minutes: number | null; leads: number }[];
    stats?: { waiting: number; due_soon: number; overdue: number; typical_reply: number | null };
}

const tone: Record<LeadItem['type'], PillTone> = { seller: 'seller', buyer: 'buyer', message: 'message' };
const short: Record<LeadItem['type'], string> = { seller: 'Seller', buyer: 'Buyer', message: 'Message' };

/** "Reply in 12 min", "Reply in 3 h" or "Overdue by 5 min", from the routing rules' due time. */
export function countdown(dueAt: string | null, now: number): { text: string; late: boolean } | null {
    if (!dueAt) return null;
    const diff = Math.round((new Date(dueAt).getTime() - now) / 60000);
    const span = (m: number) => (m < 60 ? `${m} min` : m < 48 * 60 ? `${Math.round(m / 60)} h` : `${Math.round(m / 1440)} days`);

    return diff >= 0 ? { text: `Reply in ${span(Math.max(1, diff))}`, late: false } : { text: `Overdue by ${span(-diff)}`, late: true };
}

const tel = (phone: string) => phone.replace(/\s/g, '');

const minutes = (m: number | null) => (m === null ? 'No replies yet' : m < 60 ? `${m} min` : `${Math.round(m / 60)} h`);

const time = (iso: string | null) => (iso ? new Date(iso).getTime() : Number.POSITIVE_INFINITY);

/**
 * Sprint 61.1 (QA): both orders are worked out here, so changing the sort always reorders the list.
 * Due first: overdue, then the nearest reply time, then the newest. Newest first: by when it came in.
 */
export function sortLeads<T extends Pick<LeadItem, 'overdue' | 'due_at' | 'received_at'>>(list: T[], sort: 'due' | 'newest'): T[] {
    const newest = (a: T, b: T) => time(b.received_at) - time(a.received_at);
    if (sort === 'newest') return [...list].sort(newest);
    return [...list].sort((a, b) => Number(b.overdue) - Number(a.overdue) || time(a.due_at) - time(b.due_at) || newest(a, b));
}

/** "Priya Shah (principal)": the person, with their role when it isn't agent (Sprint 61.1, QA). */
export const personLabel = (a: { name: string; role?: string }) => (a.role && a.role !== 'agent' ? `${a.name} (${a.role})` : a.name);

/** What to do next, by kind of lead (Sprint 55.1). */
export function nextStep(i: LeadItem): string {
    if (i.type === 'seller') return i.phone ? 'Call them today, then book the appraisal.' : 'Email them today and offer a time for the appraisal.';
    if (i.type === 'buyer' || i.intent === 'buyer') return 'Answer their question, then offer an inspection time.';
    if (i.intent === 'seller') return 'Reply today and offer a time for the appraisal.';
    return 'Reply, and ask whether they are buying or selling.';
}

type Filter = 'all' | 'seller' | 'buyer' | 'message' | 'overdue';

/**
 * Every new lead in one queue (Sprint 50.4), redesigned (Sprint 55.1, owner, 23 Dec 2026): numbers at the top,
 * filter tabs, a short list on the left and the chosen lead in full on the right, with its next step and history.
 */
export default function NewLeads({ area, items, agents, agent, replyTimes, stats }: NewLeadsProps) {
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        const t = window.setInterval(() => setNow(Date.now()), 30_000);
        return () => window.clearInterval(t);
    }, []);
    const [filter, setFilter] = useState<Filter>('all');
    const [sort, setSort] = useState<'due' | 'newest'>('due');
    const shown = useMemo(() => {
        const list = items.filter((i) => (filter === 'all' ? true : filter === 'overdue' ? i.overdue : i.type === filter));
        return sortLeads(list, sort);
    }, [items, filter, sort]);
    const [chosen, setChosen] = useState<string | null>(null);
    const detailRef = useRef<HTMLDivElement>(null);
    // Sprint 56.1: on a phone the lead opens below the list, so bring it into view.
    const choose = (key: string) => {
        setChosen(key);
        if (window.innerWidth < 1024) window.setTimeout(() => detailRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 0);
    };
    const current = shown.find((i) => i.key === chosen) ?? shown[0] ?? null;
    const count = (t: Filter) => items.filter((i) => (t === 'overdue' ? i.overdue : i.type === t)).length;

    return (
        <BackOfficeShell area={area} title="New leads">
            <PageHeader title="New leads" description="Reply before the timer runs out, or the lead moves to the next agent." />
            <FlashStatus />
            {stats && (
                <StatStrip
                    stats={[
                        { label: 'Waiting for a reply', value: stats.waiting },
                        { label: 'Due within an hour', value: stats.due_soon, tone: stats.due_soon > 0 ? 'alert' : 'normal' },
                        { label: 'Overdue', value: stats.overdue, tone: stats.overdue > 0 ? 'alert' : 'normal' },
                        { label: area === 'agency' ? 'Team’s typical first reply' : 'Your typical first reply', value: minutes(stats.typical_reply) },
                    ]}
                />
            )}

            {items.length === 0 && agent === null ? (
                <EmptyState icon={Clock} title="You’re all caught up">
                    New enquiries, appraisal requests and website messages appear here the moment they arrive.
                </EmptyState>
            ) : (
                <>
                    <Toolbar
                        end={
                            <>
                                {area === 'agency' && agents.length > 0 && (
                                    <label className="text-sm font-medium">
                                        <span className="sr-only">Whose leads</span>
                                        <select
                                            className="border-brand-line min-h-9 rounded-xl border bg-white px-2.5 text-sm"
                                            value={agent ?? ''}
                                            onChange={(e) =>
                                                router.get(`/${area}/new-leads`, { agent: e.target.value || undefined }, { preserveScroll: true })
                                            }
                                        >
                                            <option value="">Everyone</option>
                                            {agents.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {personLabel(a)}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <label className="text-sm font-medium">
                                    <span className="sr-only">Sort</span>
                                    <select
                                        className="border-brand-line min-h-9 rounded-xl border bg-white px-2.5 text-sm"
                                        value={sort}
                                        onChange={(e) => setSort(e.target.value as 'due' | 'newest')}
                                    >
                                        <option value="due">Sort: due first</option>
                                        <option value="newest">Sort: newest first</option>
                                    </select>
                                </label>
                            </>
                        }
                    >
                        <FilterTabs<Filter>
                            label="Show"
                            value={filter}
                            onChange={setFilter}
                            tabs={[
                                { key: 'all', label: 'All', count: items.length },
                                { key: 'seller', label: 'Sellers', count: count('seller') },
                                { key: 'buyer', label: 'Buyers', count: count('buyer') },
                                { key: 'message', label: 'Messages', count: count('message') },
                                { key: 'overdue', label: 'Overdue', count: count('overdue') },
                            ]}
                        />
                    </Toolbar>
                    <MasterDetail
                        list={
                            shown.length === 0 ? (
                                <p className="border-brand-line text-brand-muted rounded-2xl border bg-white p-6 text-center text-sm">
                                    {items.length === 0 && agent !== null ? (
                                        <>
                                            No leads waiting for {personLabel(agents.find((a) => a.id === agent) ?? { name: 'this person' })}.{' '}
                                            <Link href={`/${area}/new-leads`} className="text-brand-green font-semibold underline">
                                                Show everyone
                                            </Link>
                                        </>
                                    ) : (
                                        'Nothing here. Try All.'
                                    )}
                                </p>
                            ) : (
                                <ul className="grid grid-cols-1 gap-2" aria-label={`${shown.length} new leads`}>
                                    {shown.map((i) => {
                                        const due = countdown(i.due_at, now);
                                        const on = current?.key === i.key;
                                        return (
                                            <li key={i.key}>
                                                <button
                                                    type="button"
                                                    aria-current={on ? 'true' : undefined}
                                                    onClick={() => choose(i.key)}
                                                    className={cn(
                                                        'hover:border-brand-green w-full rounded-2xl border bg-white p-3.5 text-left',
                                                        on
                                                            ? 'border-brand-green ring-brand-green ring-1'
                                                            : i.overdue || due?.late
                                                              ? 'border-red-300'
                                                              : 'border-brand-line',
                                                    )}
                                                >
                                                    <span className="flex items-start gap-3">
                                                        <Initials name={i.name} />
                                                        <span className="min-w-0 flex-1">
                                                            <span className="flex items-start justify-between gap-2">
                                                                <span className="min-w-0">
                                                                    <span className="font-semibold">{i.name}</span>{' '}
                                                                    <Pill tone={tone[i.type]}>{short[i.type]}</Pill>
                                                                </span>
                                                                {due && (
                                                                    <Pill tone={due.late ? 'red' : 'amber'} className="shrink-0">
                                                                        <Clock className="size-3" aria-hidden="true" /> {due.text}
                                                                    </Pill>
                                                                )}
                                                            </span>
                                                            <span className="text-brand-muted block truncate text-xs">
                                                                {i.source}
                                                                {i.about ? ` · ${i.about}` : ''}
                                                            </span>
                                                            {i.message && <span className="mt-1 line-clamp-1 text-sm">“{i.message}”</span>}
                                                            <span className="text-brand-muted mt-1 flex justify-between text-xs">
                                                                <span>{area === 'agency' ? (i.agent ?? 'Not assigned') : ''}</span>
                                                                <span>{i.received}</span>
                                                            </span>
                                                        </span>
                                                    </span>
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )
                        }
                        detail={
                            current && (
                                <div ref={detailRef} className="scroll-mt-4">
                                    <LeadDetail lead={current} area={area} now={now} />
                                </div>
                            )
                        }
                    />
                </>
            )}

            {replyTimes.length > 0 && (
                <SectionCard title="How fast each agent replies" className="mt-8">
                    <p className="text-brand-muted mb-2 text-sm">Typical time to the first reply over the last 30 days.</p>
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted">
                                <th className="py-1 font-medium">Agent</th>
                                <th className="font-medium">Leads</th>
                                <th className="font-medium">Typical first reply</th>
                            </tr>
                        </thead>
                        <tbody>
                            {replyTimes.map((r) => (
                                <tr key={r.agent} className="border-brand-line border-t">
                                    <td className="py-2">{r.agent}</td>
                                    <td>{r.leads}</td>
                                    <td>{minutes(r.minutes)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}

function LeadDetail({ lead: i, area, now }: { lead: LeadItem; area: 'agency' | 'agent'; now: number }) {
    const keep = { preserveScroll: true };
    const due = countdown(i.due_at, now);
    return (
        <DetailCard label={`Lead: ${i.name}`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    <Initials name={i.name} size="lg" />
                    <div className="min-w-0">
                        <h2 className="text-xl font-bold">
                            <Link href={i.open} className="hover:underline">
                                {i.name}
                            </Link>{' '}
                            <Pill tone={tone[i.type]}>{i.label}</Pill>
                        </h2>
                        <p className="text-brand-muted text-sm [overflow-wrap:anywhere]">
                            {[i.phone, i.email].filter(Boolean).join(' · ') || 'No phone or email given'}
                        </p>
                    </div>
                </div>
                {due && (
                    <Pill tone={due.late ? 'red' : 'amber'} className="px-3 py-1 text-sm">
                        <Clock className="size-4" aria-hidden="true" /> {due.text}
                    </Pill>
                )}
            </div>

            <div className="mt-5 grid gap-2.5 sm:grid-cols-3">
                <Fact label="Where from">{i.source}</Fact>
                <Fact label={i.type === 'buyer' ? 'Home they asked about' : i.type === 'seller' ? 'Their home' : 'About'}>
                    {i.about || 'Not given'}
                </Fact>
                {i.estimate ? <Fact label="Expected price">{i.estimate}</Fact> : <Fact label="Looked after by">{i.agent ?? 'Not assigned'}</Fact>}
            </div>

            <div className="mt-5">
                <h3 className="text-brand-muted text-xs font-semibold">What they said</h3>
                <p className="mt-1 [overflow-wrap:anywhere] whitespace-pre-line">{i.message ?? 'No message.'}</p>
            </div>

            <div className="bg-brand-mint mt-5 rounded-xl px-4 py-3">
                <p className="font-semibold">Suggested next step</p>
                <p className="text-brand-green-dark text-sm">{nextStep(i)}</p>
            </div>

            <div className="mt-5 flex flex-wrap gap-2">
                {i.phone && (
                    <a href={`tel:${tel(i.phone)}`} className={buttonPrimary}>
                        <Phone className="size-4" aria-hidden="true" /> Call {i.phone}
                    </a>
                )}
                {i.phone && (
                    <a href={`sms:${tel(i.phone)}`} className={button}>
                        <MessageSquare className="size-4" aria-hidden="true" /> Text
                    </a>
                )}
                {i.conversation_id ? (
                    <Link href={i.open} className={i.phone ? button : buttonPrimary}>
                        <Mail className="size-4" aria-hidden="true" /> Reply
                    </Link>
                ) : (
                    i.email && (
                        <a href={`mailto:${i.email}`} className={button}>
                            <Mail className="size-4" aria-hidden="true" /> Email
                        </a>
                    )
                )}
                {i.deal_id !== null && (
                    <>
                        <Link href={i.open} className={button}>
                            Open and book an appraisal
                        </Link>
                        <button type="button" className={button} onClick={() => router.post(`/${area}/pipeline/${i.deal_id}/contacted`, {}, keep)}>
                            I&rsquo;ve been in touch
                        </button>
                        <button
                            type="button"
                            className={buttonDanger}
                            onClick={() => router.post(`/${area}/new-leads/deals/${i.deal_id}/not-a-lead`, {}, keep)}
                        >
                            Not a lead
                        </button>
                    </>
                )}
                {i.conversation_id !== null && (
                    <>
                        {/* Sprint 61.1 (QA): the right next action for a buyer or a seller, and no "make" once they're already on the pipeline. */}
                        {i.prospect_deal_id ? (
                            <Link href={`/${area}/pipeline?deal=${i.prospect_deal_id}`} className={button}>
                                Open seller prospect
                            </Link>
                        ) : (
                            i.contact_id !== null &&
                            i.intent !== 'buyer' &&
                            i.type !== 'buyer' && (
                                <Link href={`/${area}/pipeline?contact=${i.contact_id}&conversation=${i.conversation_id}`} className={button}>
                                    Make a seller prospect
                                </Link>
                            )
                        )}
                        {i.contact_id !== null &&
                            i.intent !== 'seller' &&
                            !i.prospect_deal_id &&
                            (i.is_buyer ? (
                                <Link href={`/${area}/contacts/${i.contact_id}`} className={button}>
                                    Open buyer
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    className={button}
                                    onClick={() => router.post(`/${area}/new-leads/conversations/${i.conversation_id}/buyer`, {}, keep)}
                                >
                                    Save as a buyer
                                </button>
                            ))}
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post(`/${area}/new-leads/conversations/${i.conversation_id}/not-a-lead`, {}, keep)}
                        >
                            Not a lead
                        </button>
                        <button
                            type="button"
                            className={buttonDanger}
                            onClick={() => router.post(`/${area}/new-leads/conversations/${i.conversation_id}/not-a-lead`, { spam: true }, keep)}
                        >
                            Spam
                        </button>
                    </>
                )}
            </div>

            {i.history && i.history.length > 0 && (
                <div className="mt-6">
                    <h3 className="text-brand-muted text-xs font-semibold">History</h3>
                    <ol className="mt-1.5 space-y-1 text-sm">
                        {i.history.map((h, n) => (
                            <li key={n}>
                                <span className="text-brand-muted">{h.at}</span> · {h.text}
                            </li>
                        ))}
                    </ol>
                </div>
            )}
        </DetailCard>
    );
}
