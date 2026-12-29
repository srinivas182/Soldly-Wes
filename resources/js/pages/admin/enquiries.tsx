import { plural } from '@/lib/plural';
import { Link, router, useForm } from '@inertiajs/react';
import { Inbox } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Enquiry {
    id: number;
    type: 'partner' | 'general' | 'feedback' | 'ask_bot';
    type_label: string;
    status: string;
    name: string;
    email: string;
    phone: string | null;
    agency_name: string | null;
    offices: number | null;
    state: string | null;
    message: string | null;
    created_at: string;
    demo_at?: string | null;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface EnquiriesProps {
    enquiries: Paginated<Enquiry>;
    filters: { status: string | null; type: string | null };
    counts: { new: number };
    statuses: { value: string; label: string }[];
    demos?: { id: number; name: string; email: string; phone: string | null; agency_name: string | null; at: string }[];
    demoCalendar?: { minutes: number; notice_hours: number; days_ahead: number; hours: Record<string, [string, string]>; email: string };
}

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/** Soldly's own demo calendar (Sprint 39.2): upcoming demos booked by Ask Soldly, and its hours. */
function DemoCalendarCard({
    demos,
    calendar,
}: {
    demos: NonNullable<EnquiriesProps['demos']>;
    calendar: NonNullable<EnquiriesProps['demoCalendar']>;
}) {
    const form = useForm({
        minutes: String(calendar.minutes),
        notice_hours: String(calendar.notice_hours),
        days_ahead: String(calendar.days_ahead),
        email: calendar.email,
        hours: Object.fromEntries(DAYS.map((_, i) => [String(i + 1), calendar.hours[String(i + 1)] ?? ['', '']])) as Record<string, [string, string]>,
    });
    const input = 'border-brand-line block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

    return (
        <section aria-labelledby="demos-title" className="border-brand-line mb-6 rounded-2xl border bg-white p-5">
            <h2 id="demos-title" className="text-lg font-semibold">
                Demos (Sydney time)
            </h2>
            {demos.length === 0 ? (
                <p className="text-brand-muted mt-1 text-sm">No demos booked yet. Ask Soldly books them here from the website.</p>
            ) : (
                <ul className="mt-2 space-y-1 text-sm">
                    {demos.map((d) => (
                        <li key={d.id}>
                            <strong>{d.at}</strong> · {d.name}
                            {d.agency_name ? ` (${d.agency_name})` : ''} ·{' '}
                            <a href={`mailto:${d.email}`} className="underline">
                                {d.email}
                            </a>
                            {d.phone ? ` · ${d.phone}` : ''}
                        </li>
                    ))}
                </ul>
            )}
            <details className="mt-4">
                <summary className="cursor-pointer text-sm font-medium">Demo hours and settings</summary>
                <form
                    className="mt-3 space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put('/admin/enquiries/demo-calendar', { preserveScroll: true });
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-4">
                        <label className="text-sm">
                            Minutes each
                            <input
                                className={input}
                                inputMode="numeric"
                                value={form.data.minutes}
                                onChange={(e) => form.setData('minutes', e.target.value)}
                            />
                        </label>
                        <label className="text-sm">
                            Notice (hours)
                            <input
                                className={input}
                                inputMode="numeric"
                                value={form.data.notice_hours}
                                onChange={(e) => form.setData('notice_hours', e.target.value)}
                            />
                        </label>
                        <label className="text-sm">
                            Days ahead
                            <input
                                className={input}
                                inputMode="numeric"
                                value={form.data.days_ahead}
                                onChange={(e) => form.setData('days_ahead', e.target.value)}
                            />
                        </label>
                        <label className="text-sm">
                            Tell this email
                            <input className={input} type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </label>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-7">
                        {DAYS.map((d, i) => {
                            const key = String(i + 1);
                            const [from, to] = form.data.hours[key] ?? ['', ''];
                            return (
                                <fieldset key={key} className="text-sm">
                                    <legend className="font-medium">{d}</legend>
                                    <input
                                        aria-label={`${d} from`}
                                        type="time"
                                        className={input}
                                        value={from}
                                        onChange={(e) => form.setData('hours', { ...form.data.hours, [key]: [e.target.value, to] })}
                                    />
                                    <input
                                        aria-label={`${d} to`}
                                        type="time"
                                        className={`${input} mt-1`}
                                        value={to}
                                        onChange={(e) => form.setData('hours', { ...form.data.hours, [key]: [from, e.target.value] })}
                                    />
                                </fieldset>
                            );
                        })}
                    </div>
                    <p className="text-brand-muted text-xs">Leave a day empty to take no demos that day.</p>
                    {Object.values(form.errors)[0] && <p className="text-sm text-red-700">{Object.values(form.errors)[0]}</p>}
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Save demo hours
                    </button>
                </form>
            </details>
        </section>
    );
}

const filterClass = (on: boolean) =>
    `inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${on ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`;

/** Super admin inbox: demo and trial requests from agencies, and contact-page questions. */
export default function Enquiries({ enquiries, filters, counts, statuses, demos, demoCalendar }: EnquiriesProps) {
    const setStatus = (id: number, status: string) => router.patch(`/admin/enquiries/${id}`, { status }, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Enquiries">
            <PageHeader
                title="Enquiries and demos"
                description="Demo bookings and questions from the website. Reply to new ones within one business day."
            />
            <StatStrip
                stats={[
                    { label: 'New', value: counts.new, tone: counts.new > 0 ? 'alert' : 'normal' },
                    { label: 'Shown', value: enquiries.total },
                    { label: 'Demos coming up', value: demos?.filter((d) => new Date(d.at).getTime() >= Date.now()).length ?? 0 },
                ]}
            />
            {demos && demoCalendar && <DemoCalendarCard demos={demos} calendar={demoCalendar} />}
            <nav aria-label="Filter enquiries" className="mb-5 flex flex-wrap gap-2">
                <Link href="/admin/enquiries" className={filterClass(!filters.status && !filters.type)}>
                    All
                </Link>
                <Link href="/admin/enquiries?type=partner" className={filterClass(filters.type === 'partner')}>
                    Agencies
                </Link>
                <Link href="/admin/enquiries?type=seller" className={filterClass(filters.type === 'seller')}>
                    Private sellers
                </Link>
                <Link href="/admin/enquiries?type=ask_bot" className={filterClass(filters.type === 'ask_bot')}>
                    Website chat
                </Link>
                <Link href="/admin/enquiries?type=feedback" className={filterClass(filters.type === 'feedback')}>
                    Beta feedback
                </Link>
                {statuses.map((s) => (
                    <Link key={s.value} href={`/admin/enquiries?status=${s.value}`} className={filterClass(filters.status === s.value)}>
                        {s.label}
                    </Link>
                ))}
            </nav>
            {enquiries.data.length === 0 ? (
                <EmptyState icon={Inbox} title="No enquiries yet">
                    Demo requests and contact-page questions will appear here.
                </EmptyState>
            ) : (
                <ul className="space-y-3">
                    {enquiries.data.map((e) => (
                        <li key={e.id} className="border-brand-line rounded-2xl border bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="font-semibold">
                                        {e.agency_name ?? e.name}
                                        <span className="bg-tone-gray-bg text-tone-gray-fg ml-2 rounded-full px-2.5 py-0.5 text-xs font-medium">
                                            {e.type_label}
                                        </span>
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {e.name} ·{' '}
                                        <a href={`mailto:${e.email}`} className="underline">
                                            {e.email}
                                        </a>
                                        {e.phone && (
                                            <>
                                                {' '}
                                                ·{' '}
                                                <a href={`tel:${e.phone}`} className="underline">
                                                    {e.phone}
                                                </a>
                                            </>
                                        )}
                                        {e.offices && <> · {plural(e.offices, 'office')}</>}
                                        {e.state && <> · {e.state}</>}
                                    </p>
                                    <p className="text-brand-muted text-xs">
                                        {new Date(e.created_at).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' })}
                                    </p>
                                </div>
                                <label className="text-sm">
                                    <span className="sr-only">Status for {e.name}</span>
                                    <select
                                        className="border-brand-line rounded-lg border bg-white px-3 py-2"
                                        value={e.status}
                                        onChange={(ev) => setStatus(e.id, ev.target.value)}
                                    >
                                        {statuses.map((s) => (
                                            <option key={s.value} value={s.value}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>
                            {e.message && <p className="mt-3 line-clamp-3 whitespace-pre-line">{e.message}</p>}
                            {/* Sprint 54.1 (QA, 22 Dec 2026): everything they sent, in one place. */}
                            <details className="group mt-3">
                                <summary className="text-brand-green min-h-11 cursor-pointer py-2 text-sm font-semibold underline-offset-4 hover:underline">
                                    View details
                                </summary>
                                <dl className="bg-brand-cream mt-2 grid gap-x-6 gap-y-3 rounded-xl p-4 text-sm sm:grid-cols-2">
                                    {(
                                        [
                                            ['Type', e.type_label],
                                            ['Name', e.name],
                                            ['Email', e.email],
                                            ['Phone', e.phone],
                                            ['Agency', e.agency_name],
                                            ['Offices', e.offices !== null ? String(e.offices) : null],
                                            ['State', e.state],
                                            ['Sent', new Date(e.created_at).toLocaleString('en-AU', { dateStyle: 'full', timeStyle: 'short' })],
                                            ['Demo booked', e.demo_at],
                                        ] as const
                                    ).map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-brand-muted">{label}</dt>
                                            <dd className="font-medium break-words">{value ?? 'Not given'}</dd>
                                        </div>
                                    ))}
                                    <div className="sm:col-span-2">
                                        <dt className="text-brand-muted">Message</dt>
                                        <dd className="whitespace-pre-line">{e.message ?? 'No message.'}</dd>
                                    </div>
                                </dl>
                            </details>
                        </li>
                    ))}
                </ul>
            )}
            {enquiries.links.length > 3 && (
                <nav aria-label="Pages" className="mt-5 flex flex-wrap gap-2">
                    {enquiries.links.map((l, i) =>
                        l.url ? <Link key={i} href={l.url} className={filterClass(l.active)} dangerouslySetInnerHTML={{ __html: l.label }} /> : null,
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}
