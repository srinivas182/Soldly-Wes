import { type CallListPerson } from '@/components/soldly/call-list';
import { router, useForm } from '@inertiajs/react';
import { Mic } from 'lucide-react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { SectionCard } from '@/components/soldly/section-card';
import { plural } from '@/lib/plural';

export type MyDayTask = {
    id: number;
    title: string;
    notes: string | null;
    due_at: string | null;
    repeat: string;
    source: string;
    about: { label: string; href: string } | null;
};

export type MyDayData = {
    /** Sprint 33.1: the top of "who to call today". */
    call_list?: CallListPerson[];
    timeline: {
        kind: string;
        title: string;
        starts_at: string;
        ends_at: string | null;
        where: string | null;
        href: string | null;
        phone: string | null;
        /** The property's time zone, so times match the listing and the texts buyers get (Sprint 24.1). */
        tz?: string | null;
    }[];
    tasks: { overdue: MyDayTask[]; today: MyDayTask[]; later: MyDayTask[] };
    next_inspection: {
        id: number;
        starts_at: string;
        address: string | null;
        booked: number;
        running_late: number | null;
        messages: Record<string, string>;
        tz?: string | null;
    } | null;
    pipeline: { stages: { stage: string; label: string; deals: number }[]; next_actions: number; href: string };
    listings: {
        address: string;
        status: string;
        days: number | null;
        enquiries: number;
        next_inspection: string | null;
        tz?: string | null;
        href: string;
    }[];
    earnings: {
        forecast: number;
        under_contract: number;
        unconditional: number;
        settled: number;
        split: number | null;
        take_home: { forecast: number; under_contract: number; unconditional: number; settled: number } | null;
        deals: number;
    };
    calendars: {
        provider: string;
        label: string;
        configured: boolean;
        status: string | null;
        email: string | null;
        last_synced_at: string | null;
        error: string | null;
    }[];
    repeats: Record<string, string>;
    mailbox?: {
        providers: { key: string; label: string; configured: boolean }[];
        connected: { provider: string; email: string | null; status: string; send_from: boolean; error: string | null } | null;
    };
    number?: string | null;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const ghost = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const money = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-AU')}`;
/** Times show in the property's own time zone when it has one (Sprint 24.1), otherwise the device's. */
const zone = (tz?: string | null) => (tz ? { timeZone: tz } : {});
const clock = (iso: string, tz?: string | null) => new Date(iso).toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit', ...zone(tz) });
const day = (iso: string, tz?: string | null) =>
    new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', ...zone(tz) });

type SpeechWindow = Window & { SpeechRecognition?: new () => SpeechRecognitionLike; webkitSpeechRecognition?: new () => SpeechRecognitionLike };
type SpeechRecognitionLike = {
    lang: string;
    onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void) | null;
    start: () => void;
};

/** Add a task, typed or spoken, optionally about a contact, listing or prospect. */
export function AddTask({
    area,
    about,
    repeats,
}: {
    area: 'agent' | 'agency';
    about?: { type: string; id: number; label: string };
    repeats: Record<string, string>;
}) {
    const form = useForm({ title: '', due_at: '', repeat: 'none', about_type: about?.type ?? '', about_id: about?.id ?? '' });
    const [canSpeak, setCanSpeak] = useState(false);
    useEffect(() => {
        const w = window as SpeechWindow;
        setCanSpeak(Boolean(w.SpeechRecognition ?? w.webkitSpeechRecognition));
    }, []);
    const listen = () => {
        const w = window as SpeechWindow;
        const Recognition = w.SpeechRecognition ?? w.webkitSpeechRecognition;
        if (!Recognition) return;
        const r = new Recognition();
        r.lang = 'en-AU';
        r.onresult = (e) => form.setData('title', e.results[0][0].transcript);
        r.start();
    };

    return (
        <form
            className="space-y-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/${area}/tasks`, { preserveScroll: true, onSuccess: () => form.reset('title', 'due_at') });
            }}
        >
            <label className="block text-sm font-medium">
                New task{about ? ` about ${about.label}` : ''}
                <span className="flex items-center gap-2">
                    <input
                        className={field}
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        placeholder="Call the vendor about feedback"
                    />
                    {canSpeak && (
                        <button type="button" className={`${ghost} mt-1`} onClick={listen} aria-label="Say the task">
                            <Mic className="size-4" />
                        </button>
                    )}
                </span>
            </label>
            <InputError message={form.errors.title} />
            <div className="grid gap-2 sm:grid-cols-2">
                <label className="block text-sm font-medium">
                    When
                    <input
                        type="datetime-local"
                        className={field}
                        value={form.data.due_at}
                        onChange={(e) => form.setData('due_at', e.target.value)}
                    />
                </label>
                <label className="block text-sm font-medium">
                    Repeat
                    <select className={field} value={form.data.repeat} onChange={(e) => form.setData('repeat', e.target.value)}>
                        {Object.entries(repeats).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <button type="submit" className={solid} disabled={form.processing || form.data.title.trim() === ''}>
                Add task
            </button>
        </form>
    );
}

function TaskRow({ task, area }: { task: MyDayTask; area: 'agent' | 'agency' }) {
    return (
        <li className="flex items-start gap-3 py-2">
            <input
                type="checkbox"
                className="mt-1 size-5"
                aria-label={`Done: ${task.title}`}
                onChange={() => router.patch(`/${area}/tasks/${task.id}`, { action: 'done' }, { preserveScroll: true })}
            />
            <span className="text-sm">
                <span className="font-medium">{task.title}</span>
                <span className="text-brand-muted block">
                    {task.due_at ? day(task.due_at) : 'No date'}
                    {task.repeat !== 'none' && ' · repeats'}
                    {task.about && (
                        <>
                            {' · '}
                            <a className="text-brand-green underline" href={task.about.href}>
                                {task.about.label}
                            </a>
                        </>
                    )}
                </span>
            </span>
        </li>
    );
}

export function MyDayTasks({
    tasks,
    repeats,
    area = 'agent',
}: {
    tasks: MyDayData['tasks'];
    repeats: Record<string, string>;
    area?: 'agent' | 'agency';
}) {
    const [adding, setAdding] = useState(false);
    const groups: [string, MyDayTask[]][] = [
        ['Overdue', tasks.overdue],
        ['Today', tasks.today],
        ['Coming up', tasks.later],
    ];

    return (
        <SectionCard title="Tasks">
            {groups.every(([, list]) => list.length === 0) && <p className="text-brand-muted text-sm">Nothing on your list.</p>}
            {groups.map(([title, list]) =>
                list.length === 0 ? null : (
                    <div key={title} className="mb-2">
                        <h3 className={`text-xs font-semibold tracking-wide uppercase ${title === 'Overdue' ? 'text-red-700' : 'text-brand-muted'}`}>
                            {title}
                        </h3>
                        <ul className="divide-brand-line divide-y">
                            {list.map((t) => (
                                <TaskRow key={t.id} task={t} area={area} />
                            ))}
                        </ul>
                    </div>
                ),
            )}
            {adding ? (
                <AddTask area={area} repeats={repeats} />
            ) : (
                <button type="button" className={ghost} onClick={() => setAdding(true)}>
                    Add a task
                </button>
            )}
        </SectionCard>
    );
}

export function NextUp({ next }: { next: NonNullable<MyDayData['next_inspection']> }) {
    const [minutes, setMinutes] = useState<string>('10');

    return (
        <SectionCard title="Next up">
            <p className="text-sm">
                <span className="font-semibold">{clock(next.starts_at, next.tz)}</span> · {next.address} · {next.booked} booked
            </p>
            {next.running_late !== null ? (
                <p className="mt-2 text-sm">Everyone booked knows you’re about {next.running_late} minutes late.</p>
            ) : (
                next.booked > 0 && (
                    <div className="mt-3 space-y-2">
                        <fieldset className="flex flex-wrap gap-3 text-sm">
                            <legend className="mb-1 text-sm font-medium">Running late?</legend>
                            {Object.keys(next.messages).map((m) => (
                                <label key={m} className="flex min-h-11 items-center gap-2">
                                    <input type="radio" name="late" checked={minutes === m} onChange={() => setMinutes(m)} />
                                    {m} minutes
                                </label>
                            ))}
                        </fieldset>
                        <p className="rounded-xl bg-gray-50 p-3 text-sm">
                            <span className="text-brand-muted block text-xs">The text {next.booked} people get:</span>
                            {next.messages[minutes]}
                        </p>
                        <button
                            type="button"
                            className={solid}
                            onClick={() =>
                                router.patch(`/agent/inspections/${next.id}`, { action: 'late', minutes: Number(minutes) }, { preserveScroll: true })
                            }
                        >
                            Send it
                        </button>
                    </div>
                )
            )}
        </SectionCard>
    );
}

export function Timeline({ items }: { items: MyDayData['timeline'] }) {
    return (
        <SectionCard title="Today">
            {items.length === 0 ? (
                <p className="text-brand-muted text-sm">No appointments today.</p>
            ) : (
                <ol className="divide-brand-line divide-y">
                    {items.map((item, i) => (
                        <li key={i} className="flex flex-wrap items-start justify-between gap-2 py-2 text-sm">
                            <span>
                                <span className="font-semibold">{clock(item.starts_at, item.tz)}</span>
                                {item.ends_at && <span className="text-brand-muted">–{clock(item.ends_at, item.tz)}</span>} ·{' '}
                                <span className="text-brand-muted">{item.kind}</span>
                                <span className="block">
                                    {item.href ? (
                                        <a href={item.href} className="underline">
                                            {item.title}
                                        </a>
                                    ) : (
                                        item.title
                                    )}
                                </span>
                            </span>
                            <span className="flex gap-2">
                                {item.phone && (
                                    <a className={ghost} href={`tel:${item.phone}`}>
                                        Call
                                    </a>
                                )}
                                {item.phone && (
                                    <a className={ghost} href={`sms:${item.phone}`}>
                                        Text
                                    </a>
                                )}
                                {item.where && (
                                    <a
                                        className={ghost}
                                        href={`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(item.where)}`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        Directions
                                    </a>
                                )}
                            </span>
                        </li>
                    ))}
                </ol>
            )}
        </SectionCard>
    );
}

export function Earnings({ earnings }: { earnings: MyDayData['earnings'] }) {
    const rows: [string, 'forecast' | 'under_contract' | 'unconditional' | 'settled'][] = [
        ['Forecast (weighted)', 'forecast'],
        ['Under contract', 'under_contract'],
        ['Unconditional', 'unconditional'],
        ['Settled this financial year', 'settled'],
    ];

    return (
        <SectionCard title="Your earnings">
            <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                {rows.map(([label, key]) => (
                    <div key={key}>
                        <dt className="text-brand-muted">{label}</dt>
                        <dd className="text-lg font-semibold">{earnings.take_home ? money(earnings.take_home[key]) : money(earnings[key])}</dd>
                    </div>
                ))}
            </dl>
            <p className="text-brand-muted mt-2 text-xs">
                {earnings.split !== null
                    ? `Your take-home at your ${earnings.split}% split.`
                    : 'Agency commission. Your principal hasn’t set your split yet.'}
            </p>
        </SectionCard>
    );
}

export function Calendars({ calendars }: { calendars: MyDayData['calendars'] }) {
    return (
        <SectionCard title="Your calendar">
            <ul className="space-y-2 text-sm">
                {calendars.map((c) => (
                    <li key={c.provider} className="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            {c.label}
                            {c.email && <span className="text-brand-muted"> · {c.email}</span>}
                            {c.error && <span className="block text-red-700">{c.error}</span>}
                        </span>
                        {c.status === 'active' || c.status === 'failing' ? (
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => router.delete(`/calendar/${c.provider}`, { preserveScroll: true })}
                            >
                                Disconnect
                            </button>
                        ) : c.configured ? (
                            <a className={ghost} href={`/calendar/${c.provider}/connect`}>
                                {c.status === 'disconnected' ? 'Connect again' : 'Connect'}
                            </a>
                        ) : (
                            <span className="text-brand-muted">Available soon</span>
                        )}
                    </li>
                ))}
            </ul>
            <p className="text-brand-muted mt-2 text-xs">
                Your appointments go in your calendar, and your busy times stop clashing bookings. Private events show only as busy.
            </p>
        </SectionCard>
    );
}

export function PipelineAndListings({ pipeline, listings }: { pipeline: MyDayData['pipeline']; listings: MyDayData['listings'] }) {
    return (
        <div className="grid gap-5 xl:grid-cols-2">
            <SectionCard title="Your pipeline" action={{ label: 'Open', href: pipeline.href }}>
                {pipeline.stages.length === 0 ? (
                    <p className="text-brand-muted text-sm">No prospects yet.</p>
                ) : (
                    <ul className="text-sm">
                        {pipeline.stages.map((s) => (
                            <li key={s.stage} className="flex justify-between py-1">
                                <span>{s.label}</span>
                                <span className="font-semibold">{s.deals}</span>
                            </li>
                        ))}
                    </ul>
                )}
                {pipeline.next_actions > 0 && <p className="mt-2 text-sm">{pipeline.next_actions} next actions due today.</p>}
            </SectionCard>
            <SectionCard title="Your listings">
                {listings.length === 0 ? (
                    <p className="text-brand-muted text-sm">No live listings.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {listings.map((l) => (
                            <li key={l.href} className="py-2">
                                <a href={l.href} className="font-medium underline">
                                    {l.address}
                                </a>
                                <span className="text-brand-muted block">
                                    {l.status}
                                    {l.days !== null && ` · ${plural(l.days, 'day')}`} · {plural(l.enquiries, 'enquiry', 'enquiries')} this week
                                    {l.next_inspection && ` · next inspection ${day(l.next_inspection, l.tz)}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </div>
    );
}

/** Keeps the last copy of "My day" readable without a signal (service worker, Sprint 14.4). */
export function useOfflineMyDay() {
    useEffect(() => {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').catch(() => undefined);
        }
    }, []);
}

/** Open tasks about one record, with a form to add another (deal and contact pages, Sprint 14.4). */
export function RecordTasks({
    area,
    about,
    tasks,
    repeats,
}: {
    area: 'agent' | 'agency';
    about: { type: 'contact' | 'listing' | 'deal'; id: number; label: string };
    tasks: { id: number; title: string; due_at: string | null; who: string | null }[];
    repeats: Record<string, string>;
}) {
    return (
        <SectionCard title="Tasks">
            {tasks.length > 0 && (
                <ul className="divide-brand-line mb-3 divide-y">
                    {tasks.map((t) => (
                        <li key={t.id} className="flex items-start gap-3 py-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1 size-5"
                                aria-label={`Done: ${t.title}`}
                                onChange={() => router.patch(`/${area}/tasks/${t.id}`, { action: 'done' }, { preserveScroll: true })}
                            />
                            <span>
                                <span className="font-medium">{t.title}</span>
                                <span className="text-brand-muted block">
                                    {t.due_at ? day(t.due_at) : 'No date'}
                                    {t.who && ` · ${t.who}`}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <AddTask area={area} about={about} repeats={repeats} />
        </SectionCard>
    );
}

/** The agent's own Gmail or Microsoft 365, and their own text number (Sprint 33.6). */
export function MailboxAndNumber({ mailbox, number }: { mailbox: NonNullable<MyDayData['mailbox']>; number: string | null }) {
    const c = mailbox.connected;

    return (
        <SectionCard title="Your mailbox and number">
            {c ? (
                <div className="grid gap-2 text-sm">
                    <p>
                        {mailbox.providers.find((p) => p.key === c.provider)?.label}
                        {c.email && <span className="text-brand-muted"> · {c.email}</span>}
                    </p>
                    {c.status === 'reconnect' && (
                        <p className="text-red-700">
                            {c.error ?? 'Connect it again.'}{' '}
                            <a className="underline" href={`/mailbox/${c.provider}/connect`}>
                                Connect again
                            </a>
                        </p>
                    )}
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={c.send_from}
                            onChange={(e) => router.put('/mailbox/send-from', { send_from: e.target.checked }, { preserveScroll: true })}
                        />
                        Send my inbox replies from this address
                    </label>
                    <div>
                        <button type="button" className={ghost} onClick={() => router.delete('/mailbox', { preserveScroll: true })}>
                            Disconnect
                        </button>
                    </div>
                </div>
            ) : (
                <div className="flex flex-wrap gap-2">
                    {mailbox.providers.map((p) =>
                        p.configured ? (
                            <a key={p.key} className={ghost} href={`/mailbox/${p.key}/connect`}>
                                Connect {p.label}
                            </a>
                        ) : (
                            <span key={p.key} className="text-brand-muted text-sm">
                                {p.label}: available soon
                            </span>
                        ),
                    )}
                </div>
            )}
            <p className="text-brand-muted mt-2 text-xs">
                Only emails with people already in your contacts are kept: the subject and a short preview, on their timeline. Mark any thread private
                and only you see it.
            </p>
            <p className="mt-3 text-sm">
                {number ? (
                    <>
                        Your text number: <strong>{number}</strong>. Texts you send go from it, and replies land in your inbox.
                    </>
                ) : (
                    'Want your own mobile number for texts? Ask your principal.'
                )}
            </p>
        </SectionCard>
    );
}
