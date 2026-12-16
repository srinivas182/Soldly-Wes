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
    /** A private time buyers book online, one each (Sprint 47.1). */
    bookable?: boolean;
    window?: string | null;
    by_seller?: boolean;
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
    /** seller_manages: on agency listings, whether the seller may manage times (Sprint 47.1). */
    listings: { id: string; address: string; seller_manages?: boolean | null }[];
    sellerDefault?: boolean | null;
    slotLengths?: number[];
    slotGaps?: number[];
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
export default function InspectionsIndex({
    area,
    listings,
    inspections,
    requests,
    helping = [],
    sellerDefault = null,
    slotLengths = [15, 20, 30, 45],
    slotGaps = [0, 5, 10],
}: IndexProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        listing: listings[0]?.id ?? '',
        date: '',
        start: '11:00',
        end: '11:30',
        capacity: '',
        registration_required: false as boolean,
        kind: 'open_home' as 'open_home' | 'private_slots',
        minutes: '30',
        gap: '0',
    });
    const agencyListings = listings.filter((l) => l.seller_manages !== null && l.seller_manages !== undefined);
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
                actions={
                    <span className="flex gap-4">
                        <a href={`/${area}/buyer-leads`} className="text-brand-green font-medium underline">
                            Buyer leads
                        </a>
                        {sellerDefault !== null && (
                            <a href="/agency/agent-activity" className="text-brand-green font-medium underline">
                                Agent activity
                            </a>
                        )}
                    </span>
                }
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
                        <FreeWindows items={upcoming} base={base} />
                    </SectionCard>
                    {past.length > 0 && (
                        <SectionCard title="Last two weeks">
                            <InspectionList items={past} base={base} />
                        </SectionCard>
                    )}
                </div>
                <div className="grid content-start gap-5">
                    <SectionCard title="Add inspection times">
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
                                <fieldset className="text-sm">
                                    <legend className="font-medium">What kind</legend>
                                    <div className="mt-1 flex flex-wrap gap-4">
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="radio"
                                                name="kind"
                                                checked={form.data.kind === 'open_home'}
                                                onChange={() => form.setData('kind', 'open_home')}
                                            />
                                            Open home (any number of people)
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="radio"
                                                name="kind"
                                                checked={form.data.kind === 'private_slots'}
                                                onChange={() => form.setData('kind', 'private_slots')}
                                            />
                                            Private times (one buyer each)
                                        </label>
                                    </div>
                                </fieldset>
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
                                {form.data.kind === 'private_slots' && (
                                    <div className="grid grid-cols-2 gap-3">
                                        <label className="text-sm font-medium">
                                            Each time lasts
                                            <select
                                                className={field}
                                                value={form.data.minutes}
                                                onChange={(e) => form.setData('minutes', e.target.value)}
                                            >
                                                {slotLengths.map((m) => (
                                                    <option key={m} value={m}>
                                                        {m} minutes
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="text-sm font-medium">
                                            Gap between buyers
                                            <select className={field} value={form.data.gap} onChange={(e) => form.setData('gap', e.target.value)}>
                                                {slotGaps.map((g) => (
                                                    <option key={g} value={g}>
                                                        {g === 0 ? 'No gap' : `${g} minutes`}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <p className="text-brand-muted col-span-2 text-xs">
                                            The window is cut into times buyers book online. Each time is for one buyer and is taken by the first
                                            booking.
                                        </p>
                                    </div>
                                )}
                                {form.data.kind === 'open_home' && (
                                    <>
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
                                    </>
                                )}
                                <div>
                                    <button type="submit" className={button} disabled={form.processing || form.data.date === ''}>
                                        {form.data.kind === 'private_slots' ? 'Add private times' : 'Add open home'}
                                    </button>
                                    <InputError message={(form.errors as Record<string, string>).minutes} />
                                </div>
                            </form>
                        )}
                    </SectionCard>
                    {agencyListings.length > 0 && <SellerTimes area={area} listings={agencyListings} sellerDefault={sellerDefault} />}
                </div>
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
                                {i.address} · {i.bookable ? 'Private time, booked online' : i.type === 'private' ? 'Private inspection' : 'Open home'}
                                {i.by_seller && ' · added by the seller'}
                            </span>
                        </span>
                        <span className="text-sm">
                            {i.past
                                ? `${i.attended} came`
                                : i.bookable
                                  ? i.booked > 0
                                      ? 'Booked'
                                      : 'Free'
                                  : `${i.booked} booked${i.capacity ? ` of ${i.capacity}` : ''}`}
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

/** Take the free private times of a window off the listing; booked ones stay (Sprint 47.1). */
function FreeWindows({ items, base }: { items: InspectionRow[]; base: string }) {
    const windows = [...new Set(items.filter((i) => i.bookable && i.window && i.booked === 0).map((i) => i.window as string))];
    if (windows.length === 0) {
        return null;
    }
    return (
        <div className="mt-3 flex flex-wrap gap-2 text-sm">
            {windows.map((w) => {
                const first = items.find((i) => i.window === w);
                return (
                    <button
                        key={w}
                        type="button"
                        className={ghost}
                        onClick={() => router.post(`${base}/inspections/windows/${w}/withdraw`, {}, { preserveScroll: true })}
                    >
                        Remove free private times from {first?.label.split(',')[0] ?? 'this window'}
                    </button>
                );
            })}
        </div>
    );
}

/** Who manages inspection times on agency listings (Sprint 47.1). */
function SellerTimes({
    area,
    listings,
    sellerDefault,
}: {
    area: Area;
    listings: { id: string; address: string; seller_manages?: boolean | null }[];
    sellerDefault: boolean | null;
}) {
    return (
        <SectionCard title="Who manages the times">
            <p className="text-brand-muted mb-3 text-sm">
                When the seller manages them, they add and cancel times from their seller page and you are emailed every change.
            </p>
            {sellerDefault !== null && (
                <label className="mb-3 flex items-center gap-2 text-sm font-medium">
                    <input
                        type="checkbox"
                        checked={sellerDefault}
                        onChange={(e) =>
                            router.put(`/${area}/inspections/seller-times-default`, { seller_manages: e.target.checked }, { preserveScroll: true })
                        }
                    />
                    Sellers can manage times on new listings
                </label>
            )}
            <ul className="divide-brand-line divide-y text-sm">
                {listings.map((l) => (
                    <li key={l.id} className="flex items-center justify-between gap-3 py-2">
                        <span>{l.address}</span>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={!!l.seller_manages}
                                onChange={(e) =>
                                    router.put(
                                        `/${area}/inspections/listings/${l.id}/seller-times`,
                                        { seller_manages: e.target.checked },
                                        { preserveScroll: true },
                                    )
                                }
                                aria-label={`The seller can manage times at ${l.address}`}
                            />
                            Seller manages
                        </label>
                    </li>
                ))}
            </ul>
        </SectionCard>
    );
}
