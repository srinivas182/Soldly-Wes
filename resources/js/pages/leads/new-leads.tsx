import { Link, router } from '@inertiajs/react';
import { Clock, Mail, MessageSquare, Phone } from 'lucide-react';
import { useEffect, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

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
}

interface NewLeadsProps {
    area: 'agency' | 'agent';
    items: LeadItem[];
    agents: { id: number; name: string }[];
    agent: number | null;
    replyTimes: { agent: string; minutes: number | null; leads: number }[];
}

const tone: Record<LeadItem['type'], string> = {
    seller: 'bg-amber-100 text-amber-900',
    buyer: 'bg-sky-100 text-sky-900',
    message: 'bg-gray-100 text-gray-800',
};
const action =
    'border-brand-line hover:bg-brand-mint inline-flex min-h-10 items-center gap-1.5 rounded-xl border bg-white px-3 py-1.5 text-sm font-medium';
const primary =
    'bg-brand-green border-brand-green inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90';

/** "Reply in 12 min", "Reply in 3 h" or "Overdue by 5 min", from the routing rules' due time. */
export function countdown(dueAt: string | null, now: number): { text: string; late: boolean } | null {
    if (!dueAt) return null;
    const diff = Math.round((new Date(dueAt).getTime() - now) / 60000);
    const span = (m: number) => (m < 60 ? `${m} min` : m < 48 * 60 ? `${Math.round(m / 60)} h` : `${Math.round(m / 1440)} days`);

    return diff >= 0 ? { text: `Reply in ${span(Math.max(1, diff))}`, late: false } : { text: `Overdue by ${span(-diff)}`, late: true };
}

const tel = (phone: string) => phone.replace(/\s/g, '');

/** Every new lead in one queue, newest and most urgent first (Sprint 50.4). */
export default function NewLeads({ area, items, agents, agent, replyTimes }: NewLeadsProps) {
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        const t = window.setInterval(() => setNow(Date.now()), 30_000);
        return () => window.clearInterval(t);
    }, []);
    const keep = { preserveScroll: true };

    return (
        <BackOfficeShell area={area} title="New leads">
            <PageHeader
                title="New leads"
                description="Every new buyer enquiry, seller prospect and website message, in one place. Reply before the timer runs out, or the lead moves to the next agent."
            />
            <FlashStatus />
            {area === 'agency' && agents.length > 0 && (
                <div className="mb-4 flex flex-wrap items-end gap-4">
                    <label className="text-sm font-medium">
                        Agent
                        <select
                            className="border-brand-line ml-2 rounded-lg border px-2 py-1"
                            value={agent ?? ''}
                            onChange={(e) => router.get(`/${area}/new-leads`, { agent: e.target.value || undefined }, { preserveScroll: true })}
                        >
                            <option value="">Everyone</option>
                            {agents.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            )}

            {items.length === 0 ? (
                <EmptyState icon={Clock} title="You’re all caught up">
                    New enquiries, appraisal requests and website messages appear here the moment they arrive.
                </EmptyState>
            ) : (
                <ul className="grid gap-3" aria-label={`${items.length} new leads`}>
                    {items.map((i) => {
                        const due = countdown(i.due_at, now);
                        return (
                            <li
                                key={i.key}
                                className={`rounded-2xl border bg-white p-4 ${i.overdue || due?.late ? 'border-red-300' : 'border-brand-line'}`}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 text-xs">
                                            <span className={`rounded-full px-2 py-0.5 font-semibold ${tone[i.type]}`}>{i.label}</span>
                                            <span className="text-brand-muted">
                                                {i.source} · {i.received}
                                                {area === 'agency' && i.agent ? ` · ${i.agent}` : ''}
                                                {area === 'agency' && !i.agent ? ' · Not assigned' : ''}
                                            </span>
                                        </p>
                                        <h2 className="mt-1 text-lg font-semibold">
                                            <Link href={i.open} className="hover:underline">
                                                {i.name}
                                            </Link>
                                        </h2>
                                        <p className="text-brand-muted text-sm">{i.about}</p>
                                        {i.message && <p className="mt-1 line-clamp-2 text-sm">“{i.message}”</p>}
                                    </div>
                                    {due && (
                                        <p
                                            className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm font-semibold ${due.late ? 'bg-red-100 text-red-800' : 'bg-brand-mint text-brand-green'}`}
                                        >
                                            <Clock className="size-4" aria-hidden="true" /> {due.text}
                                        </p>
                                    )}
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {i.phone && (
                                        <a href={`tel:${tel(i.phone)}`} className={action}>
                                            <Phone className="size-4" aria-hidden="true" /> Call
                                        </a>
                                    )}
                                    {i.phone && (
                                        <a href={`sms:${tel(i.phone)}`} className={action}>
                                            <MessageSquare className="size-4" aria-hidden="true" /> Text
                                        </a>
                                    )}
                                    {i.conversation_id ? (
                                        <Link href={i.open} className={primary}>
                                            <Mail className="size-4" aria-hidden="true" /> Reply
                                        </Link>
                                    ) : (
                                        i.email && (
                                            <a href={`mailto:${i.email}`} className={action}>
                                                <Mail className="size-4" aria-hidden="true" /> Email
                                            </a>
                                        )
                                    )}
                                    {i.deal_id !== null && (
                                        <>
                                            <Link href={i.open} className={action}>
                                                Open and book an appraisal
                                            </Link>
                                            <button
                                                type="button"
                                                className={primary}
                                                onClick={() => router.post(`/${area}/pipeline/${i.deal_id}/contacted`, {}, keep)}
                                            >
                                                I&rsquo;ve been in touch
                                            </button>
                                            <button
                                                type="button"
                                                className={action}
                                                onClick={() => router.post(`/${area}/new-leads/deals/${i.deal_id}/not-a-lead`, {}, keep)}
                                            >
                                                Not a lead
                                            </button>
                                        </>
                                    )}
                                    {i.conversation_id !== null && (
                                        <>
                                            {i.contact_id !== null && (
                                                <Link
                                                    href={`/${area}/pipeline?contact=${i.contact_id}&conversation=${i.conversation_id}`}
                                                    className={action}
                                                >
                                                    Make a seller prospect
                                                </Link>
                                            )}
                                            <button
                                                type="button"
                                                className={action}
                                                onClick={() =>
                                                    router.post(`/${area}/new-leads/conversations/${i.conversation_id}/not-a-lead`, {}, keep)
                                                }
                                            >
                                                Not a lead
                                            </button>
                                            <button
                                                type="button"
                                                className={`${action} text-red-700`}
                                                onClick={() =>
                                                    router.post(
                                                        `/${area}/new-leads/conversations/${i.conversation_id}/not-a-lead`,
                                                        { spam: true },
                                                        keep,
                                                    )
                                                }
                                            >
                                                Spam
                                            </button>
                                        </>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}

            {replyTimes.length > 0 && (
                <SectionCard title="How fast the team replies" className="mt-6">
                    <p className="text-brand-muted mb-2 text-sm">Typical time to the first reply over the last 30 days.</p>
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="py-1">Agent</th>
                                <th>Leads</th>
                                <th>Typical first reply</th>
                            </tr>
                        </thead>
                        <tbody>
                            {replyTimes.map((r) => (
                                <tr key={r.agent} className="border-brand-line border-t">
                                    <td className="py-2">{r.agent}</td>
                                    <td>{r.leads}</td>
                                    <td>
                                        {r.minutes === null
                                            ? 'No replies yet'
                                            : r.minutes < 60
                                              ? `${r.minutes} min`
                                              : `${Math.round(r.minutes / 60)} h`}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
