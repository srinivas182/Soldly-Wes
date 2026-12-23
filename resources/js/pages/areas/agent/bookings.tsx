import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { type LeadBrief, LeadBriefCard } from '@/components/soldly/lead-brief';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { button as outline, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type Hours = Record<string, [string, string][]>;

export interface AgentBookingsProps {
    settings: {
        enabled: boolean;
        kinds: string[];
        hours: Hours;
        buffer_minutes: number;
        travel_minutes: number;
        notice_hours: number;
        days_ahead: number;
        video_link: string | null;
        timezone: string;
    };
    kinds: Record<string, string>;
    link: string | null;
    upcoming: {
        id: number;
        kind: string;
        when: string;
        starts_at: string;
        past: boolean;
        status: string;
        name: string;
        contact_id: number;
        address: string | null;
        notes: string | null;
        mobile: string | null;
        conversation_id: number | null;
        brief?: LeadBrief | null;
    }[];
}

const DAYS: [string, string][] = [
    ['1', 'Monday'],
    ['2', 'Tuesday'],
    ['3', 'Wednesday'],
    ['4', 'Thursday'],
    ['5', 'Friday'],
    ['6', 'Saturday'],
    ['7', 'Sunday'],
];
const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const statusLabel: Record<string, string> = { booked: 'Booked', cancelled: 'Cancelled', completed: 'Done', no_show: 'Didn’t show' };

/** The agent's booking times, and the calls, video calls and appraisals people booked (Sprint 33.3). */
export default function AgentBookings({ settings, kinds, link, upcoming }: AgentBookingsProps) {
    const { flash } = usePage<SharedData>().props;
    const [copied, setCopied] = useState(false);
    const [setting, setSetting] = useState(false);
    const booked = upcoming.filter((u) => u.status === 'booked' && !u.past);
    const form = useForm({ ...settings, video_link: settings.video_link ?? '' });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, video_link: d.video_link || null }));
        form.put('/agent/bookings/settings', { preserveScroll: true });
    };
    const setDay = (day: string, ranges: [string, string][]) => form.setData('hours', { ...form.data.hours, [day]: ranges });

    return (
        <BackOfficeShell area="agent" title="Bookings">
            <PageHeader
                title="Bookings"
                description="People book a call, a video call or an appraisal into your free times. Open homes and busy times in your calendar stay free."
                actions={
                    <button type="button" className={outline} aria-expanded={setting} onClick={() => setSetting(!setting)}>
                        {setting ? 'Close booking times' : 'Your booking times'}
                    </button>
                }
            />
            <StatStrip
                stats={[
                    { label: 'Coming up', value: booked.length },
                    { label: 'Appraisals booked', value: booked.filter((b) => /apprais/i.test(b.kind)).length },
                    {
                        label: 'Need marking',
                        value: upcoming.filter((u) => u.status === 'booked' && u.past).length,
                        tone: upcoming.some((u) => u.status === 'booked' && u.past) ? 'alert' : 'normal',
                    },
                    { label: 'Booking link', value: link ? 'Live' : 'Not live yet' },
                ]}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className={`grid items-start gap-5 ${setting ? 'xl:grid-cols-[1.2fr_1fr]' : ''}`}>
                <SectionCard title={`Coming up (${booked.length})`}>
                    {link && (
                        <div className="mb-4 flex flex-wrap items-center gap-2 text-sm">
                            <span className="font-medium">Your booking link:</span>
                            <a href={link} className="break-all underline" target="_blank" rel="noreferrer">
                                {link}
                            </a>
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => {
                                    void navigator.clipboard?.writeText(link);
                                    setCopied(true);
                                }}
                            >
                                {copied ? 'Copied' : 'Copy'}
                            </button>
                        </div>
                    )}
                    {!link && <p className="mb-4 text-sm">Once your website is live, people can book from it and from your booking link.</p>}
                    {upcoming.length === 0 ? (
                        <p className="text-sm">No bookings yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {upcoming.map((b) => (
                                <li key={b.id} className="py-3">
                                    <p className="font-medium">
                                        {b.when}: {b.kind}
                                    </p>
                                    <p>
                                        <Link href={`/agent/contacts/${b.contact_id}`} className="underline">
                                            {b.name}
                                        </Link>
                                        {b.mobile && ` · ${b.mobile}`}
                                        {b.address && ` · ${b.address}`}
                                        <span className="text-brand-muted"> · {statusLabel[b.status] ?? b.status}</span>
                                    </p>
                                    {b.notes && <p className="text-brand-muted mt-1">{b.notes}</p>}
                                    {b.brief && b.status === 'booked' && !b.past && (
                                        <details className="mt-2">
                                            <summary className="cursor-pointer text-sm font-medium">Lead brief</summary>
                                            <div className="mt-2">
                                                <LeadBriefCard brief={b.brief} compact />
                                            </div>
                                        </details>
                                    )}
                                    {b.status === 'booked' && (
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {b.past ? (
                                                <>
                                                    <button
                                                        type="button"
                                                        className={ghost}
                                                        onClick={() =>
                                                            router.post(
                                                                `/agent/bookings/${b.id}/mark`,
                                                                { status: 'completed' },
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        Done
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className={ghost}
                                                        onClick={() =>
                                                            router.post(
                                                                `/agent/bookings/${b.id}/mark`,
                                                                { status: 'no_show' },
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        Didn’t show
                                                    </button>
                                                </>
                                            ) : (
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    onClick={() => {
                                                        const reason = window.prompt(
                                                            `Cancel ${b.name}’s booking? Add a short note for them (optional).`,
                                                        );
                                                        if (reason !== null) {
                                                            router.post(`/agent/bookings/${b.id}/cancel`, { reason }, { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    Cancel
                                                </button>
                                            )}
                                            {b.conversation_id && (
                                                <Link href={`/agent/inbox/${b.conversation_id}`} className={ghost}>
                                                    Message
                                                </Link>
                                            )}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                {setting && (
                    <SectionCard title="Your booking times">
                        <form onSubmit={save} className="grid gap-4 text-sm">
                            <label className="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.enabled}
                                    onChange={(e) => form.setData('enabled', e.target.checked)}
                                />
                                Let people book with me online
                            </label>
                            <fieldset>
                                <legend className="font-medium">What people can book</legend>
                                {Object.entries(kinds).map(([key, label]) => (
                                    <label key={key} className="mt-1 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={form.data.kinds.includes(key)}
                                            onChange={(e) =>
                                                form.setData(
                                                    'kinds',
                                                    e.target.checked ? [...form.data.kinds, key] : form.data.kinds.filter((k) => k !== key),
                                                )
                                            }
                                        />
                                        {label}
                                    </label>
                                ))}
                            </fieldset>
                            <fieldset className="grid gap-2">
                                <legend className="font-medium">Hours ({settings.timezone.replace('Australia/', '').replace('_', ' ')} time)</legend>
                                {DAYS.map(([key, name]) => {
                                    const range = form.data.hours[key]?.[0];
                                    return (
                                        <div key={key} className="flex flex-wrap items-center gap-2">
                                            <label className="flex w-32 items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    checked={range !== undefined}
                                                    onChange={(e) => setDay(key, e.target.checked ? [['09:00', '17:00']] : [])}
                                                />
                                                {name}
                                            </label>
                                            {range && (
                                                <>
                                                    <label>
                                                        <span className="sr-only">{name} from</span>
                                                        <input
                                                            type="time"
                                                            className="border-brand-line rounded-lg border px-2 py-1"
                                                            value={range[0]}
                                                            onChange={(e) => setDay(key, [[e.target.value, range[1]]])}
                                                        />
                                                    </label>
                                                    <span aria-hidden>to</span>
                                                    <label>
                                                        <span className="sr-only">{name} until</span>
                                                        <input
                                                            type="time"
                                                            className="border-brand-line rounded-lg border px-2 py-1"
                                                            value={range[1]}
                                                            onChange={(e) => setDay(key, [[range[0], e.target.value]])}
                                                        />
                                                    </label>
                                                </>
                                            )}
                                        </div>
                                    );
                                })}
                            </fieldset>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="font-medium">
                                    Gap between bookings (minutes)
                                    <input
                                        type="number"
                                        min={0}
                                        max={120}
                                        className={field}
                                        value={form.data.buffer_minutes}
                                        onChange={(e) => form.setData('buffer_minutes', Number(e.target.value))}
                                    />
                                </label>
                                <label className="font-medium">
                                    Travel time for appraisals (minutes)
                                    <input
                                        type="number"
                                        min={0}
                                        max={180}
                                        className={field}
                                        value={form.data.travel_minutes}
                                        onChange={(e) => form.setData('travel_minutes', Number(e.target.value))}
                                    />
                                </label>
                                <label className="font-medium">
                                    Notice I need (hours)
                                    <input
                                        type="number"
                                        min={0}
                                        max={168}
                                        className={field}
                                        value={form.data.notice_hours}
                                        onChange={(e) => form.setData('notice_hours', Number(e.target.value))}
                                    />
                                </label>
                                <label className="font-medium">
                                    How far ahead (days)
                                    <input
                                        type="number"
                                        min={1}
                                        max={90}
                                        className={field}
                                        value={form.data.days_ahead}
                                        onChange={(e) => form.setData('days_ahead', Number(e.target.value))}
                                    />
                                </label>
                            </div>
                            <label className="font-medium">
                                My video call room (Zoom, Teams or Meet link)
                                <input
                                    type="url"
                                    className={field}
                                    value={form.data.video_link}
                                    onChange={(e) => form.setData('video_link', e.target.value)}
                                    placeholder="https://"
                                />
                                <InputError message={form.errors.video_link} />
                            </label>
                            <div>
                                <button type="submit" className={button} disabled={form.processing}>
                                    Save
                                </button>
                            </div>
                        </form>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
