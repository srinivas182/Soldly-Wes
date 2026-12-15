import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type Area = 'agency' | 'agent' | 'seller';

export interface InspectionRow {
    id: number;
    label: string;
    address: string | null;
    type: string;
    past: boolean;
    booked: number;
    attended: number;
    capacity: number | null;
}

export interface RequestRow {
    id: number;
    name: string | null;
    mobile: string | null;
    verified: boolean;
    address: string | null;
    preferred_times: string;
    at: string;
}

interface IndexProps {
    area: Area;
    listings: { id: string; address: string }[];
    inspections: InspectionRow[];
    requests: RequestRow[];
    /** The agency's opens today and ones the agent hosts, for their own sign-in QR (Sprint 45.2). */
    helping?: { id: number; label: string; address: string | null }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/** Open homes and private inspections: add times, answer requests, open each register. */
export default function InspectionsIndex({ area, listings, inspections, requests, helping = [] }: IndexProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        listing: listings[0]?.id ?? '',
        date: '',
        start: '11:00',
        end: '11:30',
        capacity: '',
        registration_required: false as boolean,
    });
    const base = `/${area}`;
    const upcoming = inspections.filter((i) => !i.past);
    const past = inspections.filter((i) => i.past);

    const add: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/inspections`, { preserveScroll: true, onSuccess: () => form.reset('date') });
    };

    return (
        <BackOfficeShell area={area} title="Inspections">
            <PageHeader
                title="Inspections"
                description="Open homes show on the listing page and the portals. Buyers book online and get reminders."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <div className="grid content-start gap-5">
                    {requests.length > 0 && (
                        <SectionCard title={`Private inspection requests (${requests.length})`}>
                            <ul className="divide-brand-line divide-y">
                                {requests.map((r) => (
                                    <RequestItem key={r.id} request={r} base={base} />
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                    {helping.length > 0 && (
                        <SectionCard title="Helping at today’s opens">
                            <p className="text-brand-muted mb-2 text-sm">Open one for your own sign-in QR. People you sign in are credited to you.</p>
                            <ul className="divide-brand-line divide-y text-sm">
                                {helping.map((h) => (
                                    <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <span>
                                            <span className="font-medium">{h.address}</span> · {h.label}
                                        </span>
                                        <a className={ghost} href={`/${area}/inspections/${h.id}`}>
                                            My sign-in QR
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                    <SectionCard title="Coming up">
                        {upcoming.length === 0 ? (
                            <p className="text-brand-muted text-sm">No inspections booked. Add an open home.</p>
                        ) : (
                            <InspectionList items={upcoming} base={base} />
                        )}
                    </SectionCard>
                    {past.length > 0 && (
                        <SectionCard title="Last two weeks">
                            <InspectionList items={past} base={base} />
                        </SectionCard>
                    )}
                </div>
                <SectionCard title="Add an open home">
                    {listings.length === 0 ? (
                        <p className="text-brand-muted text-sm">Open homes can be added once you have a listing.</p>
                    ) : (
                        <form onSubmit={add} className="grid gap-3">
                            <label className="text-sm font-medium">
                                Property
                                <select className={field} value={form.data.listing} onChange={(e) => form.setData('listing', e.target.value)}>
                                    {listings.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {l.address}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm font-medium">
                                Date
                                <input
                                    type="date"
                                    className={field}
                                    value={form.data.date}
                                    onChange={(e) => form.setData('date', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.date ?? (form.errors as Record<string, string>).starts_at} />
                            </label>
                            <div className="grid grid-cols-2 gap-3">
                                <label className="text-sm font-medium">
                                    Starts
                                    <input
                                        type="time"
                                        className={field}
                                        value={form.data.start}
                                        onChange={(e) => form.setData('start', e.target.value)}
                                        required
                                    />
                                </label>
                                <label className="text-sm font-medium">
                                    Ends
                                    <input
                                        type="time"
                                        className={field}
                                        value={form.data.end}
                                        onChange={(e) => form.setData('end', e.target.value)}
                                        required
                                    />
                                    <InputError message={(form.errors as Record<string, string>).ends_at} />
                                </label>
                            </div>
                            <label className="text-sm font-medium">
                                Most people (optional)
                                <input
                                    inputMode="numeric"
                                    className={field}
                                    value={form.data.capacity}
                                    onChange={(e) => form.setData('capacity', e.target.value)}
                                />
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.registration_required}
                                    onChange={(e) => form.setData('registration_required', e.target.checked)}
                                />
                                Buyers must book a place
                            </label>
                            <div>
                                <button type="submit" className={button} disabled={form.processing || form.data.date === ''}>
                                    Add open home
                                </button>
                            </div>
                        </form>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}

function InspectionList({ items, base }: { items: InspectionRow[]; base: string }) {
    return (
        <ul className="divide-brand-line divide-y">
            {items.map((i) => (
                <li key={i.id}>
                    <Link href={`${base}/inspections/${i.id}`} className="flex flex-wrap items-center justify-between gap-2 py-3">
                        <span>
                            <span className="block font-semibold">{i.label}</span>
                            <span className="text-brand-muted text-sm">
                                {i.address} · {i.type === 'private' ? 'Private inspection' : 'Open home'}
                            </span>
                        </span>
                        <span className="text-sm">
                            {i.past ? `${i.attended} came` : `${i.booked} booked${i.capacity ? ` of ${i.capacity}` : ''}`}
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function RequestItem({ request, base }: { request: RequestRow; base: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ date: '', start: '10:00', end: '10:30' });

    return (
        <li className="py-3 text-sm">
            <p className="font-semibold">
                {request.name} {request.verified && <span className="text-tone-green-fg text-xs font-medium">mobile verified</span>}
            </p>
            <p className="text-brand-muted">
                {request.address} · {request.mobile}
            </p>
            <p className="mt-1">Times that suit: {request.preferred_times}</p>
            {open ? (
                <form
                    className="mt-2 flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`${base}/inspection-requests/${request.id}/accept`, { preserveScroll: true });
                    }}
                >
                    <label>
                        Date
                        <input type="date" className={field} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} required />
                    </label>
                    <label>
                        From
                        <input type="time" className={field} value={form.data.start} onChange={(e) => form.setData('start', e.target.value)} />
                    </label>
                    <label>
                        To
                        <input type="time" className={field} value={form.data.end} onChange={(e) => form.setData('end', e.target.value)} />
                    </label>
                    <button type="submit" className={button} disabled={form.processing || form.data.date === ''}>
                        Book it
                    </button>
                    <InputError message={(form.errors as Record<string, string>).starts_at ?? (form.errors as Record<string, string>).request} />
                </form>
            ) : (
                <div className="mt-2 flex gap-2">
                    <button type="button" className={button} onClick={() => setOpen(true)}>
                        Offer a time
                    </button>
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => {
                            const message = window.prompt(
                                'Message to the buyer (optional)',
                                "Sorry, we can't fit in a private inspection. Please come to an open home.",
                            );
                            if (message !== null)
                                router.post(`${base}/inspection-requests/${request.id}/decline`, { message }, { preserveScroll: true });
                        }}
                    >
                        Decline
                    </button>
                </div>
            )}
        </li>
    );
}
