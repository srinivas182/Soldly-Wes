/**
 * The extras on a listing page (Sprint 51.9, owner 21 Dec 2026, to match the big portals): the map on the page with
 * schools and transport, the suburb at a glance, add-to-calendar for inspections, a repayments guide, and on phones a
 * Call / Enquire bar that stays at the bottom.
 */
import { CalendarPlus, GraduationCap, Mail, MapPin, Phone, TrainFront } from 'lucide-react';
import { useState } from 'react';

import { formatCents } from '@/lib/money';

/* ---------- Map ---------- */

export interface Geo {
    lat: number;
    lng: number;
}

/** OpenStreetMap's own embed, around the home, with its marker. */
export const mapEmbed = (g: Geo): string => {
    const d = 0.006;
    const bbox = [g.lng - d, g.lat - d * 0.7, g.lng + d, g.lat + d * 0.7].map((n) => n.toFixed(6)).join('%2C');
    return `https://www.openstreetmap.org/export/embed.html?bbox=${bbox}&layer=mapnik&marker=${g.lat}%2C${g.lng}`;
};

const nearby = (what: string, g: Geo) => `https://www.openstreetmap.org/search?query=${encodeURIComponent(what)}#map=15/${g.lat}/${g.lng}`;

/** The state's own school-zone finders, where we know them. */
const SCHOOL_FINDERS: Record<string, string> = {
    NSW: 'https://schoolfinder.education.nsw.gov.au/',
    VIC: 'https://www.findmyschool.vic.gov.au/',
};

/**
 * The map on the page. It loads when the buyer asks for it, so nothing is sent to the map service until then.
 * The map shows schools, stations and stops around the home; the links search them.
 */
export function LocationMap({ geo, address, state }: { geo: Geo; address: string; state?: string | null }) {
    const [open, setOpen] = useState(false);
    const finder = state ? SCHOOL_FINDERS[state] : undefined;
    return (
        <div className="space-y-3">
            {open ? (
                <iframe
                    title={`Map of ${address}`}
                    src={mapEmbed(geo)}
                    loading="lazy"
                    className="border-brand-line aspect-[16/10] w-full rounded-[var(--look-radius,1rem)] border"
                />
            ) : (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="border-brand-line bg-brand-cream flex aspect-[16/10] w-full flex-col items-center justify-center gap-2 rounded-[var(--look-radius,1rem)] border"
                >
                    <MapPin className="size-8" aria-hidden="true" />
                    <span className="font-semibold">Show the map</span>
                    <span className="text-brand-muted text-sm">Streets, schools, stations and stops around the home</span>
                </button>
            )}
            <div className="flex flex-wrap gap-2">
                <a
                    href={nearby('school', geo)}
                    target="_blank"
                    rel="noreferrer nofollow"
                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-semibold"
                >
                    <GraduationCap className="size-4" aria-hidden="true" /> Schools nearby <span className="sr-only">(opens in a new tab)</span>
                </a>
                <a
                    href={nearby('station', geo)}
                    target="_blank"
                    rel="noreferrer nofollow"
                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-semibold"
                >
                    <TrainFront className="size-4" aria-hidden="true" /> Stations and stops nearby{' '}
                    <span className="sr-only">(opens in a new tab)</span>
                </a>
                {finder && (
                    <a
                        href={finder}
                        target="_blank"
                        rel="noreferrer nofollow"
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold"
                    >
                        Check the school zones ({state}) <span className="sr-only">(opens in a new tab)</span>
                    </a>
                )}
            </div>
            <p className="text-brand-muted text-xs">Map © OpenStreetMap contributors.</p>
        </div>
    );
}

/* ---------- Suburb at a glance ---------- */

export interface Snapshot {
    suburb: string;
    median: { price: number; type: string; sales: number | null; period: string; source: string } | null;
    for_sale: number;
    sold: { street: string; price: number | null; date: string; beds: number | null }[];
    median_days: number | null;
    buyers: number;
    url: string | null;
}

export function SuburbSnapshot({ snapshot: s, forSaleLabel }: { snapshot: Snapshot; forSaleLabel: string }) {
    const tiles = [
        s.median && {
            label: `Median price, ${s.median.type}`,
            value: formatCents(s.median.price * 100),
            note: `${s.median.period} · ${s.median.source}`,
        },
        { label: forSaleLabel, value: String(s.for_sale), note: 'On this site now' },
        s.median_days !== null && { label: 'Days to sell', value: String(s.median_days), note: 'Median, sold here in the last year' },
        s.buyers > 0 && { label: 'Buyers looking', value: String(s.buyers), note: `With alerts for ${s.suburb}` },
    ].filter(Boolean) as { label: string; value: string; note: string }[];
    return (
        <div>
            <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {tiles.map((t) => (
                    <div key={t.label} className="border-brand-line rounded-[var(--look-radius,1rem)] border bg-white p-4">
                        <dt className="text-brand-muted text-xs font-semibold">{t.label}</dt>
                        <dd className="mt-1 text-2xl font-bold">{t.value}</dd>
                        <dd className="text-brand-muted mt-0.5 text-xs">{t.note}</dd>
                    </div>
                ))}
            </dl>
            {s.sold.length > 0 && (
                <div className="mt-4">
                    <h3 className="text-sm font-semibold">Recently sold in {s.suburb}</h3>
                    <ul className="divide-brand-line mt-2 divide-y text-sm">
                        {s.sold.map((r, i) => (
                            <li key={i} className="flex justify-between gap-3 py-2">
                                <span>
                                    {r.street || s.suburb}
                                    {r.beds !== null ? ` · ${r.beds} bed` : ''}
                                </span>
                                <span className="text-brand-muted">
                                    {r.price !== null ? formatCents(r.price * 100) : 'Price withheld'} · {r.date}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {s.url && (
                <a href={s.url} className="mt-3 inline-block text-sm font-semibold underline">
                    More about {s.suburb}
                </a>
            )}
        </div>
    );
}

/* ---------- Add to calendar ---------- */

const stamp = (iso: string) =>
    new Date(iso)
        .toISOString()
        .replace(/[-:]/g, '')
        .replace(/\.\d{3}/, '');
const icsText = (s: string) =>
    s
        .replace(/\\/g, '\\\\')
        .replace(/[,;]/g, (c) => `\\${c}`)
        .replace(/\n/g, '\\n');

/** An .ics file for one inspection, for any calendar app. */
export function icsFor(i: { id: number; starts_at: string; ends_at?: string | null }, title: string, address: string, url: string): string {
    const end = i.ends_at ?? new Date(new Date(i.starts_at).getTime() + 30 * 60 * 1000).toISOString();
    return [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//SoldSolo//Inspections//EN',
        'BEGIN:VEVENT',
        `UID:inspection-${i.id}@soldsolo`,
        `DTSTAMP:${stamp(new Date().toISOString())}`,
        `DTSTART:${stamp(i.starts_at)}`,
        `DTEND:${stamp(end)}`,
        `SUMMARY:${icsText(title)}`,
        `LOCATION:${icsText(address)}`,
        `URL:${url}`,
        'END:VEVENT',
        'END:VCALENDAR',
    ].join('\r\n');
}

export function AddToCalendar({
    inspection,
    title,
    address,
    url,
}: {
    inspection: { id: number; starts_at: string; ends_at?: string | null; label: string };
    title: string;
    address: string;
    url: string;
}) {
    const end = inspection.ends_at ?? new Date(new Date(inspection.starts_at).getTime() + 30 * 60 * 1000).toISOString();
    const google = `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${encodeURIComponent(title)}&dates=${stamp(inspection.starts_at)}/${stamp(end)}&location=${encodeURIComponent(address)}&details=${encodeURIComponent(url)}`;
    const ics = `data:text/calendar;charset=utf-8,${encodeURIComponent(icsFor(inspection, title, address, url))}`;
    return (
        <span className="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm">
            <a href={ics} download={`inspection-${inspection.id}.ics`} className="inline-flex items-center gap-1 font-medium underline">
                <CalendarPlus className="size-4" aria-hidden="true" /> Add to calendar <span className="sr-only">for {inspection.label}</span>
            </a>
            <a href={google} target="_blank" rel="noreferrer" className="font-medium underline">
                Google Calendar <span className="sr-only">(opens in a new tab)</span>
            </a>
        </span>
    );
}

/* ---------- Repayments guide ---------- */

/** Monthly principal-and-interest repayment, in dollars. */
export function monthlyRepayment(loan: number, ratePercent: number, years: number): number {
    const n = years * 12;
    const r = ratePercent / 100 / 12;
    if (loan <= 0 || n <= 0) return 0;
    return r === 0 ? loan / n : (loan * r) / (1 - Math.pow(1 + r, -n));
}

/**
 * Sprint 71.4 (Wes's minutes): the price is filled in; deposit, interest rate and loan term start empty, and the
 * estimate shows only once the buyer has entered all three, so no figure looks like ours.
 */
export function RepaymentsGuide({ price }: { price: number }) {
    const [amount, setAmount] = useState(price);
    const [deposit, setDeposit] = useState('');
    const [rate, setRate] = useState('');
    const [years, setYears] = useState('');
    const ready = deposit !== '' && rate !== '' && years !== '' && amount > 0;
    const loan = Math.max(0, amount * (1 - Math.min(100, Number(deposit)) / 100));
    const monthly = ready ? monthlyRepayment(loan, Number(rate), Number(years)) : 0;
    const input = 'border-brand-line mt-1 block min-h-11 w-full rounded-xl border bg-white px-3';
    return (
        <div className="border-brand-line rounded-[var(--look-radius,1rem)] border bg-white p-5">
            <div className="grid gap-3 sm:grid-cols-4">
                <label className="text-sm font-medium">
                    Price
                    <input
                        type="number"
                        inputMode="numeric"
                        min={0}
                        step={10000}
                        className={input}
                        value={amount}
                        onChange={(e) => setAmount(Number(e.target.value) || 0)}
                    />
                </label>
                <label className="text-sm font-medium">
                    Deposit (%)
                    <input
                        type="number"
                        inputMode="decimal"
                        min={0}
                        max={100}
                        placeholder="For example 20"
                        className={input}
                        value={deposit}
                        onChange={(e) => setDeposit(e.target.value === '' ? '' : String(Math.min(100, Math.max(0, Number(e.target.value) || 0))))}
                    />
                </label>
                <label className="text-sm font-medium">
                    Interest rate (%)
                    <input
                        type="number"
                        inputMode="decimal"
                        min={0}
                        max={20}
                        step={0.05}
                        placeholder="Your lender's rate"
                        className={input}
                        value={rate}
                        onChange={(e) => setRate(e.target.value === '' ? '' : String(Math.max(0, Number(e.target.value) || 0)))}
                    />
                </label>
                <label className="text-sm font-medium">
                    Loan term (years)
                    <select className={input} value={years} onChange={(e) => setYears(e.target.value)}>
                        <option value="">Choose</option>
                        {[10, 15, 20, 25, 30].map((y) => (
                            <option key={y} value={y}>
                                {y}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <p className="mt-4 text-lg" aria-live="polite">
                {ready ? (
                    <>
                        About <strong className="text-2xl">{formatCents(Math.round(monthly) * 100)}</strong> a month, on a loan of{' '}
                        {formatCents(Math.round(loan) * 100)}.
                    </>
                ) : (
                    <span className="text-brand-muted text-base">Enter your deposit, interest rate and loan term to see an estimate.</span>
                )}
            </p>
            <p className="text-brand-muted mt-1 text-xs">
                This is a guide only, not a loan offer. It is for principal and interest and isn’t financial advice; talk to a lender or broker. Stamp
                duty and fees are extra.
            </p>
        </div>
    );
}

/* ---------- The bar at the bottom on phones ---------- */

export function StickyContactBar({ phone, label, inert }: { phone: string | null; label: string; inert: boolean }) {
    if (inert) return null;
    return (
        <div
            className="border-brand-line fixed inset-x-0 bottom-0 z-40 flex gap-2 border-t bg-white/95 p-3 shadow-[0_-4px_16px_rgba(0,0,0,0.08)] backdrop-blur md:hidden"
            role="region"
            aria-label="Contact"
        >
            {phone && (
                <a
                    href={`tel:${phone.replace(/\s/g, '')}`}
                    className="border-brand-line inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-full border font-semibold"
                >
                    <Phone className="size-4" aria-hidden="true" /> Call
                </a>
            )}
            <a
                href="#enquire"
                className="bg-brand-ink inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-full font-semibold text-white"
            >
                <Mail className="size-4" aria-hidden="true" /> {label}
            </a>
        </div>
    );
}
