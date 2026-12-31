import { useForm, usePage } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { TestMobileHint } from '@/components/soldly/test-mobile-hint';
import { type SharedData } from '@/types';

export interface PublicInspection {
    id: number;
    label: string;
    starts_at: string;
    /** Sprint 51.9: for add-to-calendar. */
    ends_at?: string | null;
    places_left: number | null;
    registration_required: boolean;
    running_late: number | null;
    /** A private time for one buyer, taken by the first booking (Sprint 47.1). */
    private?: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-11 items-center justify-center rounded-full px-5 font-semibold text-white disabled:opacity-60';

/** Fired with an inspection id to open its booking form (Sprint 71.9). */
export const BOOK_EVENT = 'soldly:book-inspection';

export function bookInspection(id: number | null = null): void {
    window.dispatchEvent(new CustomEvent<number | null>(BOOK_EVENT, { detail: id }));
}

/** Open-home times on the listing page: book a place, or ask for a private inspection. */
export function InspectionBooking({ url, inspections }: { url: string; inspections: PublicInspection[] }) {
    const { flash, auth } = usePage<SharedData & { flash: { code_sent?: string | null } }>().props;
    // A signed-in buyer's details are filled in for them (story test, 29 Dec 2026).
    const me = auth?.user;
    const myName = me?.name ?? '';
    const myEmail = me?.email ?? '';
    const myPhone = typeof me?.phone === 'string' ? me.phone : '';
    const [booking, setBooking] = useState<number | null>(null);
    // Parul, 31 Dec set 3 (Sprint 71.9): "Book a place" elsewhere on the page opens the form for that time here.
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const open = (e: Event) => {
            const id = (e as CustomEvent<number | null>).detail ?? inspections.find((i) => i.places_left !== 0)?.id ?? null;
            if (id === null) return;
            setBooking(id);
            requestAnimationFrame(() => {
                box.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                box.current?.querySelector<HTMLInputElement>('form input')?.focus({ preventScroll: true });
            });
        };
        window.addEventListener(BOOK_EVENT, open);
        return () => window.removeEventListener(BOOK_EVENT, open);
    }, [inspections]);
    const [asking, setAsking] = useState(false);
    const book = useForm({ name: myName, email: myEmail, phone: myPhone, people: '1', website: '' });
    const request = useForm({ name: myName, email: myEmail, phone: myPhone, code: '', preferred_times: '' });
    const code = useForm({ phone: '', email: '' });
    const codeSent = typeof flash.code_sent === 'string';

    const submitBooking: FormEventHandler = (e) => {
        e.preventDefault();
        book.post(`${url}/inspections/${booking}/book`, { preserveScroll: true, onSuccess: () => setBooking(null) });
    };
    const sendCode = () => {
        code.setData({ phone: request.data.phone, email: request.data.email });
        code.transform(() => ({ phone: request.data.phone, email: request.data.email }));
        code.post(`${url}/inspection-code`, { preserveScroll: true });
    };
    const submitRequest: FormEventHandler = (e) => {
        e.preventDefault();
        request.post(`${url}/inspection-requests`, { preserveScroll: true, onSuccess: () => setAsking(false) });
    };

    return (
        <section aria-labelledby="inspections-title" className="border-brand-line space-y-3 rounded-2xl border bg-white p-5" ref={box}>
            <h2 id="inspections-title" className="flex items-center gap-2 text-xl font-bold">
                <CalendarCheck className="size-5" aria-hidden /> Inspections
            </h2>
            {typeof flash.status === 'string' && (flash.status.startsWith('Booked') || flash.status.startsWith('Request sent')) && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {inspections.length === 0 ? (
                <p className="text-sm">No open homes are set yet.</p>
            ) : (
                <ul className="space-y-2">
                    {inspections.map((i) => (
                        <li key={i.id} className="border-brand-line rounded-xl border p-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-semibold">
                                    {i.private && <span className="text-brand-muted block text-xs font-medium">Private inspection, just you</span>}
                                    {i.label}
                                </span>
                                {i.places_left === 0 ? (
                                    <span className="text-brand-muted text-sm">Full</span>
                                ) : (
                                    <button
                                        type="button"
                                        className="text-brand-green text-sm font-semibold underline"
                                        onClick={() => setBooking(i.id)}
                                        aria-expanded={booking === i.id}
                                    >
                                        {i.private ? 'Book this time' : i.registration_required ? 'Book a place (required)' : 'Book a place'}
                                    </button>
                                )}
                            </div>
                            {i.running_late !== null && <p className="text-tone-red-fg text-sm">Running about {i.running_late} minutes late.</p>}
                            {i.places_left !== null && i.places_left > 0 && i.places_left <= 5 && (
                                <p className="text-brand-muted text-sm">{i.places_left} places left</p>
                            )}
                            {booking === i.id && (
                                <form onSubmit={submitBooking} className="mt-3 grid gap-3" noValidate>
                                    <label className="text-sm font-medium">
                                        Your name
                                        <input
                                            className={field}
                                            value={book.data.name}
                                            onChange={(e) => book.setData('name', e.target.value)}
                                            autoComplete="name"
                                        />
                                        <InputError message={book.errors.name} />
                                    </label>
                                    <label className="text-sm font-medium">
                                        Email
                                        <input
                                            type="email"
                                            className={field}
                                            value={book.data.email}
                                            onChange={(e) => book.setData('email', e.target.value)}
                                            autoComplete="email"
                                        />
                                        <InputError message={book.errors.email} />
                                    </label>
                                    <label className="text-sm font-medium">
                                        Mobile, for a reminder (optional)
                                        <input
                                            type="tel"
                                            className={field}
                                            value={book.data.phone}
                                            onChange={(e) => book.setData('phone', e.target.value)}
                                            autoComplete="tel"
                                        />
                                        <InputError message={book.errors.phone} />
                                    </label>
                                    <label className="text-sm font-medium">
                                        People coming
                                        <select className={field} value={book.data.people} onChange={(e) => book.setData('people', e.target.value)}>
                                            {[1, 2, 3, 4, 5, 6].map((n) => (
                                                <option key={n} value={n}>
                                                    {n}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <InputError message={(book.errors as Record<string, string>).inspection} />
                                    <button type="submit" className={button} disabled={book.processing}>
                                        Book
                                    </button>
                                </form>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {asking ? (
                <form onSubmit={submitRequest} className="border-brand-line grid gap-3 rounded-xl border p-3" noValidate>
                    <h3 className="font-semibold">Ask for a private inspection</h3>
                    <label className="text-sm font-medium">
                        Your name
                        <input
                            className={field}
                            value={request.data.name}
                            onChange={(e) => request.setData('name', e.target.value)}
                            autoComplete="name"
                        />
                        <InputError message={request.errors.name} />
                    </label>
                    <label className="text-sm font-medium">
                        Email
                        <input
                            type="email"
                            className={field}
                            value={request.data.email}
                            onChange={(e) => request.setData('email', e.target.value)}
                            autoComplete="email"
                        />
                        <InputError message={request.errors.email ?? code.errors.email} />
                    </label>
                    <label className="text-sm font-medium">
                        Mobile
                        <input
                            type="tel"
                            className={field}
                            value={request.data.phone}
                            onChange={(e) => request.setData('phone', e.target.value)}
                            autoComplete="tel"
                        />
                        <InputError message={request.errors.phone ?? code.errors.phone} />
                        <TestMobileHint onUse={(m) => request.setData('phone', m)} />
                    </label>
                    <div>
                        <button
                            type="button"
                            className="border-brand-line min-h-10 rounded-full border px-4 text-sm font-semibold"
                            onClick={sendCode}
                            disabled={code.processing || request.data.phone === ''}
                        >
                            {codeSent ? 'Send a new code' : 'Send me a code'}
                        </button>
                        <p className="text-brand-muted mt-1 text-xs">
                            {codeSent
                                ? `We sent a 6-digit code by ${flash.code_sent === 'sms' ? 'text' : 'email'}.`
                                : 'We check your mobile so the seller knows who is coming.'}
                        </p>
                    </div>
                    <label className="text-sm font-medium">
                        Code
                        <input
                            inputMode="numeric"
                            maxLength={6}
                            className={field}
                            value={request.data.code}
                            onChange={(e) => request.setData('code', e.target.value)}
                            autoComplete="one-time-code"
                        />
                        <InputError message={request.errors.code} />
                    </label>
                    <label className="text-sm font-medium">
                        Times that suit you
                        <textarea
                            rows={2}
                            className={field}
                            value={request.data.preferred_times}
                            onChange={(e) => request.setData('preferred_times', e.target.value)}
                            placeholder="e.g. weekday evenings after 5pm"
                        />
                        <InputError message={request.errors.preferred_times} />
                    </label>
                    <button type="submit" className={button} disabled={request.processing}>
                        Send request
                    </button>
                </form>
            ) : (
                <button type="button" className="text-brand-green text-sm font-semibold underline" onClick={() => setAsking(true)}>
                    Can't make these? Ask for a private inspection
                </button>
            )}
        </section>
    );
}
