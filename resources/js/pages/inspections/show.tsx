import { FollowUps } from '@/components/soldly/copilot';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Copy, Printer, Tablet } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { AttendeeNotes } from '@/components/soldly/attendee-notes';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { qrSvg } from '@/lib/qr';
import { type SharedData } from '@/types';

type Area = 'agency' | 'agent' | 'seller';

export interface Attendee {
    id: number;
    name: string | null;
    contact: string;
    visits: number;
    interest: string | null;
    notes: string | null;
    /** Who signed them in (Sprint 45.2). */
    agent?: string | null;
    /** Likelihood score with its reasons (Sprint 47.3). */
    score?: { score: number | null; score_band: string | null; score_reasons: { key: string; label: string; points: number }[] | null } | null;
    /** Topics from the agent's note (Sprint 45.3). */
    tags?: string[];
    method: string;
    feedback: string[];
    at: string;
}

export interface BookingRow {
    id: number;
    name: string | null;
    mobile: string | null;
    email: string | null;
    people: number;
    status: string;
    conversation: number | null;
}

interface ShowProps {
    area: Area;
    inspection: {
        id: number;
        listing: string;
        label: string;
        address: string;
        type: string;
        cancelled: boolean;
        past: boolean;
        capacity: number | null;
        running_late: number | null;
        date: string;
        start: string;
        end: string;
    };
    checkinUrl: string;
    shareUrl: string | null;
    bookings: BookingRow[];
    attendees: Attendee[];
    interest: Record<string, string>;
    tagOptions?: Record<string, string>;
    voice?: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const statusLabel: Record<string, string> = { booked: 'Booked', attended: 'Came', no_show: "Didn't come", cancelled: 'Cancelled' };

/** One inspection: who booked, who came, check-in, and changes everyone booked is told about. */
export default function InspectionShow({
    area,
    inspection,
    checkinUrl,
    shareUrl,
    bookings,
    attendees,
    interest,
    tagOptions = {},
    voice = false,
}: ShowProps) {
    const { flash } = usePage<SharedData>().props;
    const base = `/${area}`;
    const qr = useMemo(() => qrSvg(checkinUrl, 'Scan to check in'), [checkinUrl]);
    const hostForm = useForm({ name: '', email: '', phone: '', share_with_seller: true as boolean, marketing: false as boolean });
    const moveForm = useForm({ action: 'move', date: inspection.date, start: inspection.start, end: inspection.end });
    const [pin, setPin] = useState('');
    const [copied, setCopied] = useState(false);

    const checkIn: FormEventHandler = (e) => {
        e.preventDefault();
        hostForm.post(`${base}/inspections/${inspection.id}/check-in`, { preserveScroll: true, onSuccess: () => hostForm.reset() });
    };

    return (
        <BackOfficeShell area={area} title="Inspection">
            <PageHeader
                title={inspection.label}
                description={`${inspection.address} · ${inspection.type === 'private' ? 'Private inspection' : 'Open home'}${inspection.cancelled ? ' · cancelled' : ''}`}
            />
            <p className="mb-4 text-sm">
                <Link href={`${base}/listings/${inspection.listing}/inspection-report`} className="text-brand-green font-semibold underline">
                    Buyer interest report for this property
                </Link>
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title={`Who came (${attendees.length})`}>
                        {attendees.length === 0 ? (
                            <p className="text-brand-muted text-sm">
                                Nobody has checked in yet. Put the QR code at the door, or check people in here.
                            </p>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {attendees.map((a) => (
                                    <li key={a.id} className="grid gap-2 py-3 text-sm sm:grid-cols-[1fr_auto]">
                                        <div>
                                            <p className="font-semibold">
                                                {a.name}
                                                {a.visits > 1 && (
                                                    <span className="bg-tone-blue-bg text-tone-blue-fg ml-2 rounded-full px-2 py-0.5 text-xs">
                                                        Visit {a.visits}
                                                    </span>
                                                )}
                                            </p>
                                            <p className="text-brand-muted">{a.contact}</p>
                                            {a.agent && <p className="text-brand-muted text-xs">Signed in by {a.agent}</p>}
                                            {a.score?.score !== null && a.score?.score !== undefined && <ScoreLine score={a.score} />}
                                            {a.feedback.length > 0 && <p className="mt-1">Feedback: {a.feedback.join(' · ')}</p>}
                                        </div>
                                        <div className="flex flex-wrap items-start gap-2">
                                            <label className="text-xs">
                                                <span className="sr-only">Interest of {a.name}</span>
                                                <select
                                                    className={field}
                                                    value={a.interest ?? ''}
                                                    onChange={(e) =>
                                                        router.patch(
                                                            `${base}/inspection-attendances/${a.id}`,
                                                            { interest: e.target.value || null, notes: a.notes },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    <option value="">Interest…</option>
                                                    {Object.entries(interest).map(([k, v]) => (
                                                        <option key={k} value={k}>
                                                            {v}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                        </div>
                                        <AttendeeNotes
                                            url={`${base}/inspection-attendances/${a.id}`}
                                            name={a.name ?? 'this buyer'}
                                            notes={a.notes}
                                            interest={a.interest}
                                            tags={a.tags ?? []}
                                            tagOptions={tagOptions}
                                            interestOptions={interest}
                                            voice={voice}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                    <SectionCard
                        title={`Booked (${bookings.filter((b) => b.status !== 'cancelled').reduce((n, b) => n + b.people, 0)}${inspection.capacity ? ` of ${inspection.capacity}` : ''})`}
                    >
                        {bookings.length === 0 ? (
                            <p className="text-brand-muted text-sm">No bookings yet. Buyers book from the listing page.</p>
                        ) : (
                            <ul className="divide-brand-line divide-y text-sm">
                                {bookings.map((b) => (
                                    <li key={b.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <span>
                                            <span className="font-medium">{b.name}</span>
                                            {b.people > 1 && ` +${b.people - 1}`}
                                            <span className="text-brand-muted block">{[b.mobile, b.email].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        <label className="text-xs">
                                            <span className="sr-only">Booking status for {b.name}</span>
                                            <select
                                                className={field}
                                                value={b.status}
                                                onChange={(e) =>
                                                    router.patch(
                                                        `${base}/inspection-bookings/${b.id}`,
                                                        { status: e.target.value },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                {Object.entries(statusLabel).map(([k, v]) => (
                                                    <option key={k} value={k}>
                                                        {v}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                    {!inspection.past && !inspection.cancelled && (
                        <SectionCard title="Check someone in">
                            <form onSubmit={checkIn} className="grid gap-3 sm:grid-cols-3">
                                <label className="text-sm font-medium">
                                    Name
                                    <input className={field} value={hostForm.data.name} onChange={(e) => hostForm.setData('name', e.target.value)} />
                                    <InputError message={hostForm.errors.name} />
                                </label>
                                <label className="text-sm font-medium">
                                    Mobile
                                    <input
                                        type="tel"
                                        className={field}
                                        value={hostForm.data.phone}
                                        onChange={(e) => hostForm.setData('phone', e.target.value)}
                                    />
                                    <InputError message={hostForm.errors.phone} />
                                </label>
                                <label className="text-sm font-medium">
                                    Email
                                    <input
                                        type="email"
                                        className={field}
                                        value={hostForm.data.email}
                                        onChange={(e) => hostForm.setData('email', e.target.value)}
                                    />
                                </label>
                                <div className="sm:col-span-3">
                                    <button type="submit" className={button} disabled={hostForm.processing || hostForm.data.name === ''}>
                                        Check in
                                    </button>
                                </div>
                            </form>
                        </SectionCard>
                    )}
                </div>

                <div className="grid content-start gap-5">
                    <SectionCard title="Check-in at the door">
                        <div className="mx-auto w-48" aria-label="QR code for check-in" role="img" dangerouslySetInnerHTML={{ __html: qr }} />
                        <p className="mt-2 text-center text-xs break-all">{checkinUrl}</p>
                        {area !== 'seller' && (
                            <p className="mt-1 text-center text-xs">
                                Your own sign-in QR: people who scan it are credited to you. Each agent at the open sees their own.
                            </p>
                        )}
                        <div className="mt-3 flex flex-wrap justify-center gap-2">
                            <button type="button" className={ghost} onClick={() => window.print()}>
                                <Printer className="mr-1.5 size-4" aria-hidden /> Print door sign
                            </button>
                        </div>
                        {!inspection.past && !inspection.cancelled && (
                            <form
                                className="mt-4 flex items-end justify-center gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post(`${base}/inspections/${inspection.id}/kiosk`, { pin });
                                }}
                            >
                                <label className="text-sm">
                                    Kiosk PIN (4 digits)
                                    <input
                                        inputMode="numeric"
                                        maxLength={4}
                                        className={`${field} w-28`}
                                        value={pin}
                                        onChange={(e) => setPin(e.target.value)}
                                    />
                                </label>
                                <button type="submit" className={ghost} disabled={pin.length !== 4}>
                                    <Tablet className="mr-1.5 size-4" aria-hidden /> Start kiosk
                                </button>
                            </form>
                        )}
                    </SectionCard>
                    {shareUrl && (
                        <SectionCard title="Stay safe">
                            <p className="text-sm">
                                Send this link to a friend or family member so they know when and where you are showing your home, and how many people
                                are coming.
                            </p>
                            <button
                                type="button"
                                className={`${ghost} mt-2`}
                                onClick={() => {
                                    void navigator.clipboard?.writeText(shareUrl).then(() => {
                                        setCopied(true); // Parul, 31 Dec set 3: say it worked (Sprint 71.9)
                                        setTimeout(() => setCopied(false), 3000);
                                    });
                                }}
                            >
                                {copied ? <Check className="mr-1.5 size-4" aria-hidden /> : <Copy className="mr-1.5 size-4" aria-hidden />}
                                {copied ? 'Link copied' : 'Copy the link'}
                            </button>
                            <span role="status" className="sr-only">
                                {copied ? 'Link copied' : ''}
                            </span>
                        </SectionCard>
                    )}
                    {!inspection.past && !inspection.cancelled && (
                        <SectionCard title="Change it">
                            <form
                                className="grid gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    moveForm.patch(`${base}/inspections/${inspection.id}`, { preserveScroll: true });
                                }}
                            >
                                <div className="grid grid-cols-3 gap-2">
                                    <label className="text-xs">
                                        Date
                                        <input
                                            type="date"
                                            className={field}
                                            value={moveForm.data.date}
                                            onChange={(e) => moveForm.setData('date', e.target.value)}
                                        />
                                    </label>
                                    <label className="text-xs">
                                        Starts
                                        <input
                                            type="time"
                                            className={field}
                                            value={moveForm.data.start}
                                            onChange={(e) => moveForm.setData('start', e.target.value)}
                                        />
                                    </label>
                                    <label className="text-xs">
                                        Ends
                                        <input
                                            type="time"
                                            className={field}
                                            value={moveForm.data.end}
                                            onChange={(e) => moveForm.setData('end', e.target.value)}
                                        />
                                    </label>
                                </div>
                                <InputError message={(moveForm.errors as Record<string, string>).starts_at} />
                                <div className="flex flex-wrap gap-2">
                                    <button type="submit" className={ghost} disabled={moveForm.processing}>
                                        Move it
                                    </button>
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() =>
                                            router.patch(
                                                `${base}/inspections/${inspection.id}`,
                                                { action: 'late', minutes: 15 },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Running 15 min late
                                    </button>
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() =>
                                            window.confirm('Cancel this inspection? Everyone booked is told.') &&
                                            router.patch(`${base}/inspections/${inspection.id}`, { action: 'cancel' }, { preserveScroll: true })
                                        }
                                    >
                                        Cancel it
                                    </button>
                                </div>
                                <p className="text-brand-muted text-xs">Everyone booked gets an email and, where they gave a mobile, a text.</p>
                            </form>
                        </SectionCard>
                    )}
                </div>
            </div>
            {area !== 'seller' && attendees.length > 0 && (
                <div className="mt-5">
                    <FollowUps area={area} inspectionId={inspection.id} />
                </div>
            )}
        </BackOfficeShell>
    );
}

const BANDS: Record<string, string> = { hot: 'Hot', warm: 'Warm', cold: 'Cold' };

/** The buyer's likelihood score and why (Sprint 47.3). */
export function ScoreLine({ score }: { score: NonNullable<Attendee['score']> }) {
    return (
        <details className="text-xs">
            <summary className="cursor-pointer">
                Likelihood {score.score}/100 · {BANDS[score.score_band ?? ''] ?? ''}
            </summary>
            <ul className="text-brand-muted mt-1 space-y-0.5">
                {(score.score_reasons ?? []).map((r) => (
                    <li key={r.key}>
                        {r.label} ({r.points > 0 ? `+${r.points}` : r.points})
                    </li>
                ))}
            </ul>
        </details>
    );
}
