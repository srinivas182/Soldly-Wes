import { DraftReplyButton } from '@/components/soldly/copilot';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Mail, MessageCircle, MessageSquare, Phone, Search, StickyNote } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { type LeadBrief, LeadBriefCard } from '@/components/soldly/lead-brief';
import { PageHeader } from '@/components/soldly/page-header';
import { ReportButton } from '@/components/soldly/report-button';
import { buttonPrimary, Initials, button as outline, PageNote, Pill, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { bankBanner, hasBankDetails } from '@/lib/bank-details';
import { type SharedData } from '@/types';

export type InboxArea = 'agency' | 'agent' | 'seller';

export interface ConversationRow {
    id: number;
    name: string;
    subject: string | null;
    status: string;
    channel: string;
    snippet: string;
    from_buyer: boolean;
    /** Who wrote the last entry; "note" when a team note is all there is (Sprint 23.2). */
    from?: 'buyer' | 'you' | 'note' | null;
    waiting_minutes: number | null;
    last_at: string | null;
    assignee: string | null;
}

export interface InboxMessage {
    id: number;
    direction: 'in' | 'out' | 'note';
    channel: string;
    body: string;
    sender: string;
    status: string;
    error: string | null;
    source: string | null;
    unverified: boolean;
    bank_details?: boolean;
    at: string;
}

export interface CurrentConversation {
    id: number;
    status: string;
    subject: string | null;
    channel: string;
    assigned_to: number | null;
    waiting_minutes: number | null;
    assistant?: { state: string | null; note: string | null };
    brief?: LeadBrief | null;
    contact: {
        id: number;
        name: string;
        email: string | null;
        mobile: string | null;
        opted_out: boolean;
        can_market: boolean;
        can_text?: boolean;
        texts_stopped?: boolean;
        risk?: { level: 'low' | 'medium' | 'high' | null; reasons: string[] };
    } | null;
    listing: { id: string; address: string; status: string } | null;
    messages: InboxMessage[];
}

export interface SavedReplyRow {
    id: number | null;
    title: string;
    body: string;
    filled?: string;
}

interface InboxProps {
    area: InboxArea;
    filters: { status: string; q: string };
    counts: { open: number; waiting: number; done: number; spam: number };
    statuses: Record<string, string>;
    conversations: ConversationRow[];
    current: CurrentConversation | null;
    team: { id: number; name: string }[];
    savedReplies: SavedReplyRow[];
    channels: string[];
    target: number;
    assistant?: AssistantSettings;
}

export interface AssistantSettings {
    available: boolean;
    agency_default: boolean | null;
    listings: { id: string; address: string; enabled: boolean }[];
}

const channelLabel: Record<string, string> = {
    chat: 'Listing chat',
    email: 'Email',
    sms: 'SMS',
    whatsapp: 'WhatsApp',
    web: 'Website',
    portal: 'Portal',
    note: 'Note',
};
const field =
    'border-brand-line focus-visible:ring-brand-green block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = buttonPrimary;

export function waitingText(minutes: number | null): string | null {
    if (minutes === null) return null;
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 60 * 24) return `${Math.floor(minutes / 60)} h`;
    return `${Math.floor(minutes / 1440)} d`;
}

function when(iso: string): string {
    return new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' });
}

/** The unified inbox: every buyer conversation, from every channel, in one place. */
export default function InboxPage(props: InboxProps) {
    const { area, filters, counts, statuses, conversations, current, target } = props;
    const { flash } = usePage<SharedData>().props;
    const base = `/${area}/inbox`;
    const [q, setQ] = useState(filters.q);
    const tabs: [string, string, number | null][] = [
        ['open', statuses.open, counts.open],
        ['waiting', statuses.waiting, counts.waiting],
        ['done', statuses.done, null],
        ['spam', statuses.spam, null],
        ['all', 'All', null],
    ];
    const go = (params: Record<string, string>) => router.get(base, { ...filters, ...params }, { preserveState: true, preserveScroll: true });
    // Opening a conversation keeps the list as it is: the filter and the search stay (retest 31 Dec 2026).
    const keep = listQuery(filters);

    return (
        <BackOfficeShell area={area} title="Inbox">
            <PageHeader
                title="Inbox"
                description={`Every buyer, from your listing pages, the portals, email${props.channels.includes('sms') ? ', SMS and WhatsApp' : ''}. Aim to answer within ${target} minutes.`}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {area !== 'seller' && (
                <StatStrip
                    stats={[
                        { label: 'Needs a reply', value: counts.open, tone: counts.open > 0 ? 'alert' : 'normal' },
                        { label: 'Waiting on the buyer', value: counts.waiting },
                        { label: 'Longest wait', value: waitingText(Math.max(-1, ...conversations.map((c) => c.waiting_minutes ?? -1))) ?? 'None' },
                        { label: 'Reply target', value: `${target} min` },
                    ]}
                />
            )}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(260px,320px)_minmax(0,1fr)]">
                <section aria-label="Conversations" className={current ? 'hidden min-w-0 lg:block' : 'min-w-0'}>
                    <div className="flex flex-wrap gap-1" role="tablist" aria-label="Show">
                        {tabs.map(([key, label, count]) => (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                aria-selected={filters.status === key}
                                onClick={() => go({ status: key })}
                                className={`min-h-9 rounded-full border px-3.5 text-sm font-semibold ${filters.status === key ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line hover:bg-brand-mint bg-white'}`}
                            >
                                {label}
                                {count !== null && count > 0 && <span className="ml-1 font-semibold">{count}</span>}
                            </button>
                        ))}
                    </div>
                    <form
                        className="relative mt-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            go({ q });
                        }}
                    >
                        <Search className="text-brand-muted absolute top-2.5 left-3 size-4" aria-hidden />
                        <label htmlFor="inbox-search" className="sr-only">
                            Search buyers and listings
                        </label>
                        <input
                            id="inbox-search"
                            className={`${field} pl-9`}
                            placeholder="Name, email, mobile or address"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                        />
                    </form>
                    {conversations.length === 0 ? (
                        <p className="text-brand-muted mt-6 text-sm">Nothing here. New enquiries appear as soon as they arrive.</p>
                    ) : (
                        <ul className="mt-3 grid grid-cols-1 gap-2">
                            {conversations.map((c) => {
                                const late = c.waiting_minutes !== null && c.waiting_minutes > target;
                                const on = current?.id === c.id;
                                return (
                                    <li key={c.id}>
                                        <Link
                                            href={`${base}/${c.id}${keep}`}
                                            preserveState
                                            className={`hover:border-brand-green flex gap-3 rounded-2xl border bg-white p-3.5 ${on ? 'border-brand-green ring-brand-green bg-brand-mint/40 ring-1' : late ? 'border-red-300' : 'border-brand-line'}`}
                                            aria-current={on ? 'page' : undefined}
                                        >
                                            <Initials name={c.name} />
                                            <span className="min-w-0 flex-1">
                                                <span className="flex items-center justify-between gap-2">
                                                    <span className="truncate font-semibold">{c.name}</span>
                                                    {c.waiting_minutes !== null && (
                                                        <span
                                                            className={`shrink-0 text-xs font-medium ${late ? 'text-tone-red-fg' : 'text-brand-muted'}`}
                                                        >
                                                            waiting {waitingText(c.waiting_minutes)}
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="text-brand-muted block truncate text-xs">
                                                    {c.subject} · {channelLabel[c.channel] ?? c.channel}
                                                    {c.assignee && ` · ${c.assignee}`}
                                                </span>
                                                <span className="mt-0.5 block truncate text-sm">
                                                    {c.from === 'note' ? 'Note: ' : !c.from_buyer && c.from !== null ? 'You: ' : ''}
                                                    {c.snippet}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>

                {current ? (
                    <ConversationPane {...props} current={current} base={base} />
                ) : (
                    <p className="text-brand-muted hidden self-center text-center text-sm lg:block">Choose a conversation to read and reply.</p>
                )}
            </div>
            {/* Sprint 55.2: settings at the foot of the page, not above the messages. */}
            {(area === 'agency' || (props.assistant && props.assistant.available)) && (
                <PageNote>
                    <span className="grid gap-2">
                        {area === 'agency' && <TargetSetting target={target} />}
                        {props.assistant && props.assistant.available && <AssistantSettingsPanel area={area} settings={props.assistant} />}
                    </span>
                </PageNote>
            )}
        </BackOfficeShell>
    );
}

function ConversationPane({
    area,
    current,
    team,
    savedReplies,
    channels,
    statuses,
    base,
    filters,
}: InboxProps & { current: CurrentConversation; base: string }) {
    const usable = [
        ...(current.channel === 'chat' ? ['chat'] : []),
        ...channels.filter((c) => (c === 'email' ? Boolean(current.contact?.email) : Boolean(current.contact?.can_text))),
    ];
    const start = usable.includes(current.channel) ? current.channel : (usable[0] ?? 'email');
    const form = useForm<{ body: string; channel: string; confirm_bank_details: boolean }>({ body: '', channel: start, confirm_bank_details: false });
    const [mode, setMode] = useState<'reply' | 'note'>('reply');
    const bank = mode === 'reply' && hasBankDetails(form.data.body);

    const send: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/${current.id}/${mode === 'reply' ? 'reply' : 'note'}`, {
            preserveScroll: true,
            onSuccess: () => form.reset('body', 'confirm_bank_details'),
        });
    };
    const patch = (data: Record<string, string | number | null>) => router.patch(`${base}/${current.id}`, data, { preserveScroll: true });

    return (
        <div className={`grid gap-4 ${area !== 'seller' ? 'xl:grid-cols-[minmax(0,1fr)_250px]' : ''}`}>
            <section
                aria-label={`Conversation with ${current.contact?.name ?? 'buyer'}`}
                className="border-brand-line flex min-h-[60vh] min-w-0 flex-col overflow-hidden rounded-2xl border bg-white"
            >
                <header className="border-brand-line flex flex-wrap items-center justify-between gap-3 border-b p-4">
                    <div className="flex min-w-0 items-center gap-3">
                        <Link href={`${base}${listQuery(filters)}`} className="text-brand-muted inline-flex items-center gap-1 text-sm lg:hidden">
                            <ArrowLeft className="size-4" aria-hidden /> <span className="sr-only">All conversations</span>
                        </Link>
                        <Initials name={current.contact?.name ?? 'Buyer'} />
                        <div className="min-w-0">
                            <h2 className="text-lg font-semibold">
                                {current.contact?.name ?? 'Buyer'}{' '}
                                <Pill tone={current.listing ? 'buyer' : 'message'}>{current.listing ? 'Buyer' : 'Message'}</Pill>
                            </h2>
                            <p className="text-brand-muted truncate text-sm">
                                {current.listing ? `About ${current.listing.address}` : (current.subject ?? 'General enquiry')} ·{' '}
                                {channelLabel[current.channel] ?? current.channel}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        <label className="text-xs font-medium">
                            Status
                            <select className={`${field} mt-1`} value={current.status} onChange={(e) => patch({ status: e.target.value })}>
                                {Object.entries(statuses).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {area === 'agency' && (
                            <label className="text-xs font-medium">
                                Assigned to
                                <select
                                    className={`${field} mt-1`}
                                    value={current.assigned_to ?? ''}
                                    onChange={(e) => patch({ assigned_to: e.target.value === '' ? null : Number(e.target.value) })}
                                >
                                    <option value="">Nobody</option>
                                    {team.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {current.status !== 'done' && (
                            <button type="button" className={outline} onClick={() => patch({ status: 'done' })}>
                                Mark done
                            </button>
                        )}
                    </div>
                </header>

                {current.contact?.risk?.level && (
                    <div
                        className="border-brand-line border-b bg-amber-50 px-4 py-3 text-sm"
                        role="note"
                        aria-label="Things to check about this buyer"
                    >
                        <p className="font-semibold">Things to check about this buyer</p>
                        <ul className="mt-1 list-disc pl-5">
                            {current.contact.risk.reasons.map((r) => (
                                <li key={r}>{r}</li>
                            ))}
                        </ul>
                        <p className="mt-1">
                            This is a warning, not a block. Ask them to verify their ID before you share documents or accept an offer.
                        </p>
                    </div>
                )}

                {current.assistant?.state && current.assistant.state !== 'off' && (
                    <div className="border-brand-line flex flex-wrap items-center justify-between gap-2 border-b bg-sky-50 px-4 py-2 text-sm">
                        <span>
                            {current.assistant.state === 'active'
                                ? 'The AI assistant is answering this buyer from the listing details.'
                                : (current.assistant.note ?? 'The AI assistant handed this buyer to you.')}
                        </span>
                        {current.assistant.state === 'active' && (
                            <button
                                type="button"
                                className="border-brand-line rounded-full border bg-white px-3 py-1 font-medium"
                                onClick={() => router.post(`${base}/${current.id}/take-over`, {}, { preserveScroll: true })}
                            >
                                Take over
                            </button>
                        )}
                    </div>
                )}
                <ol className="flex-1 space-y-3 overflow-y-auto p-4" aria-label="Messages">
                    {current.messages.map((m) => (
                        <li key={m.id} className={`flex ${m.direction === 'in' ? 'justify-start' : 'justify-end'}`}>
                            <div
                                className={`max-w-[85%] rounded-2xl px-4 py-2.5 text-sm ${
                                    m.direction === 'in'
                                        ? 'bg-brand-cream'
                                        : m.direction === 'note'
                                          ? 'border border-dashed border-amber-400 bg-amber-50'
                                          : 'bg-brand-mint'
                                }`}
                            >
                                <p className="text-brand-muted mb-1 text-xs">
                                    {m.direction === 'note' ? 'Note for the team · ' : ''}
                                    {m.sender} · {m.source ?? channelLabel[m.channel] ?? m.channel} · {when(m.at)}
                                    {m.status === 'queued' && ' · sending'}
                                </p>
                                <p className="whitespace-pre-wrap">{m.body}</p>
                                {m.unverified && (
                                    <p className="text-tone-red-fg mt-1 text-xs">Sent from a different email address than the buyer’s.</p>
                                )}
                                {m.bank_details && (
                                    <p className="text-tone-red-fg bg-tone-red-bg mt-2 rounded-lg p-2 text-xs font-semibold">{bankBanner}</p>
                                )}
                                {m.status === 'failed' && <p className="text-tone-red-fg mt-1 text-xs">Not delivered: {m.error}</p>}
                                {m.direction === 'in' && (
                                    <div className="mt-1">
                                        <ReportButton url={`${base}/${current.id}/messages/${m.id}/report`} what="message" />
                                    </div>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>

                <form onSubmit={send} className="border-brand-line grid gap-2 border-t p-4">
                    <div className="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="Reply or note">
                        <button
                            type="button"
                            role="radio"
                            aria-checked={mode === 'reply'}
                            onClick={() => setMode('reply')}
                            className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm ${mode === 'reply' ? 'bg-brand-ink text-white' : 'border-brand-line border'}`}
                        >
                            <MessageSquare className="size-4" aria-hidden /> Reply to buyer
                        </button>
                        <button
                            type="button"
                            role="radio"
                            aria-checked={mode === 'note'}
                            onClick={() => setMode('note')}
                            className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm ${mode === 'note' ? 'bg-brand-ink text-white' : 'border-brand-line border'}`}
                        >
                            <StickyNote className="size-4" aria-hidden /> Note for the team
                        </button>
                        {mode === 'reply' && usable.length > 1 && (
                            <label className="ml-auto text-sm">
                                <span className="sr-only">Send by</span>
                                <select className={field} value={form.data.channel} onChange={(e) => form.setData('channel', e.target.value)}>
                                    {usable.map((c) => (
                                        <option key={c} value={c}>
                                            {channelLabel[c]}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </div>
                    {mode === 'reply' && savedReplies.length > 0 && (
                        <label className="text-sm">
                            <span className="sr-only">Insert a saved reply</span>
                            <select
                                className={field}
                                value=""
                                onChange={(e) => {
                                    const reply = savedReplies[Number(e.target.value)];
                                    if (reply) form.setData('body', reply.filled ?? reply.body);
                                }}
                            >
                                <option value="">Insert a saved reply…</option>
                                {savedReplies.map((r, i) => (
                                    <option key={`${r.title}-${i}`} value={i}>
                                        {r.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {mode === 'reply' && (area === 'agent' || area === 'agency') && current.brief && (
                        <LeadBriefCard brief={current.brief} compact onUseDraft={(text) => form.setData('body', text)} />
                    )}
                    {mode === 'reply' && (area === 'agent' || area === 'agency') && (
                        <DraftReplyButton area={area} conversationId={current.id} onDraft={(text) => form.setData('body', text)} />
                    )}
                    <label htmlFor="inbox-body" className="sr-only">
                        {mode === 'reply' ? 'Your reply' : 'Your note'}
                    </label>
                    <textarea
                        id="inbox-body"
                        rows={4}
                        className={field}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        placeholder={mode === 'reply' ? `Reply by ${channelLabel[form.data.channel] ?? 'email'}` : 'Only your team sees notes'}
                    />
                    <InputError message={form.errors.body} />
                    {bank && (
                        <div className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm" role="alert">
                            <p className="font-semibold">This message has bank details in it.</p>
                            <p>
                                Scammers copy messages like this to redirect deposits. Only send bank details if you must, and ask the buyer to check
                                them by phone.
                            </p>
                            <label className="mt-2 flex items-center gap-2 font-medium">
                                <input
                                    type="checkbox"
                                    checked={form.data.confirm_bank_details}
                                    onChange={(e) => form.setData('confirm_bank_details', e.target.checked)}
                                />
                                I'm sure: send these bank details
                            </label>
                        </div>
                    )}
                    <InputError message={(form.errors as Record<string, string | undefined>).confirm_bank_details} />
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-brand-muted inline-flex items-center gap-1 text-xs">
                            {mode === 'reply' &&
                                (form.data.channel === 'email' ? (
                                    <Mail className="size-3.5" aria-hidden />
                                ) : (
                                    <MessageCircle className="size-3.5" aria-hidden />
                                ))}
                            {mode === 'reply' &&
                                (area === 'seller'
                                    ? 'Sent from SoldSolo; your own email and number stay private.'
                                    : 'Sent from SoldSolo in your name.')}
                        </span>
                        <button
                            type="submit"
                            className={button}
                            disabled={form.processing || form.data.body.trim() === '' || (mode === 'reply' && usable.length === 0)}
                        >
                            {mode === 'reply' ? 'Send' : 'Add note'}
                        </button>
                    </div>
                </form>
            </section>
            {area !== 'seller' && <AboutPanel area={area} current={current} />}
        </div>
    );
}

/** Who this is and what to do with them, beside the conversation (Sprint 55.2). */
function AboutPanel({ area, current }: { area: InboxArea; current: CurrentConversation }) {
    const c = current.contact;
    const tel = c?.mobile?.replace(/\s/g, '');
    return (
        <aside aria-label="About this person" className="border-brand-line h-fit rounded-2xl border bg-white p-4 text-sm">
            <h3 className="font-semibold">About {c?.name ?? 'this buyer'}</h3>
            <dl className="mt-3 grid gap-2">
                <div>
                    <dt className="text-brand-muted text-xs">Email</dt>
                    <dd className="[overflow-wrap:anywhere]">{c?.email ?? 'Not given'}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted text-xs">Mobile</dt>
                    <dd>{c?.mobile ?? 'Not given'}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted text-xs">Marketing</dt>
                    <dd>
                        {c?.opted_out ? 'Opted out' : c?.can_market ? 'Agreed' : 'Not asked'}
                        {c?.texts_stopped ? ' · replied STOP to texts' : ''}
                    </dd>
                </div>
            </dl>
            <div className="mt-4 grid gap-2">
                {tel && (
                    <a href={`tel:${tel}`} className={outline}>
                        <Phone className="size-4" aria-hidden /> Call
                    </a>
                )}
                {c && (
                    <Link href={`/${area}/pipeline?contact=${c.id}&conversation=${current.id}`} className={outline}>
                        Make a seller prospect
                    </Link>
                )}
                {current.listing && (
                    <Link href={`/${area}/offers?conversation=${current.id}`} className={outline}>
                        Record an offer from this buyer
                    </Link>
                )}
                {c && (
                    <Link href={`/${area}/contacts/${c.id}`} className={outline}>
                        Open contact
                    </Link>
                )}
            </div>
        </aside>
    );
}

function TargetSetting({ target }: { target: number }) {
    const form = useForm({ minutes: String(target) });

    return (
        <details className="mb-4 text-sm">
            <summary className="cursor-pointer font-medium">Response target: {target} minutes in business hours</summary>
            <form
                className="mt-2 flex items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put('/agency/inbox-target', { preserveScroll: true });
                }}
            >
                <label className="text-sm">
                    Minutes
                    <input
                        inputMode="numeric"
                        className={`${field} mt-1 w-28`}
                        value={form.data.minutes}
                        onChange={(e) => form.setData('minutes', e.target.value)}
                    />
                </label>
                <button type="submit" className={button} disabled={form.processing}>
                    Save
                </button>
                <InputError message={form.errors.minutes} />
            </form>
        </details>
    );
}

function AssistantSettingsPanel({ area, settings }: { area: InboxArea; settings: AssistantSettings }) {
    const put = (data: Record<string, string | boolean | null>) => router.put(`/${area}/assistant`, data, { preserveScroll: true });
    const on = settings.listings.filter((l) => l.enabled).length;

    return (
        <details className="mb-4 text-sm">
            <summary className="cursor-pointer font-medium">
                AI buyer assistant: on for {on} of {settings.listings.length} listings
            </summary>
            <p className="text-brand-muted mt-2">
                It answers buyers at any hour from the listing details only, books open homes, says it is an AI, and passes price, offer, legal and
                finance questions to you. It stops as soon as you reply.
            </p>
            {settings.agency_default !== null && (
                <label className="mt-2 flex items-center gap-2">
                    <input type="checkbox" checked={settings.agency_default} onChange={(e) => put({ listing: null, enabled: e.target.checked })} />
                    On for all our listings unless switched off below
                </label>
            )}
            <ul className="mt-2 grid gap-1">
                {settings.listings.map((l) => (
                    <li key={l.id}>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={l.enabled} onChange={(e) => put({ listing: l.id, enabled: e.target.checked })} />
                            {l.address}
                        </label>
                    </li>
                ))}
            </ul>
        </details>
    );
}

/** The list's filter and search as a query string, so they survive opening a conversation. Empty for the default list. */
export function listQuery(filters: { status: string; q: string }): string {
    const params = new URLSearchParams();
    if (filters.status && filters.status !== 'open') {
        params.set('status', filters.status);
    }
    if (filters.q) {
        params.set('q', filters.q);
    }
    const qs = params.toString();

    return qs ? `?${qs}` : '';
}
