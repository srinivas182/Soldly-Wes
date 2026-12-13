import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SlotDay, SlotPicker } from '@/components/soldly/slot-picker';
import { type SharedData } from '@/types';

export interface ManageBookingProps {
    booking: { token: string; kind: string; agent: string; when: string; address: string | null; status: string; open: boolean };
    days: SlotDay[];
}

/** A visitor's booking: add it to the calendar, move it or cancel it (Sprint 33.3). */
export default function ManageBooking({ booking, days }: ManageBookingProps) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [moving, setMoving] = useState(false);
    const [start, setStart] = useState<string | null>(null);
    const button = 'inline-flex min-h-11 items-center rounded-full px-5 font-semibold';

    return (
        <SimplePage title="Your booking">
            <h1 className="text-2xl font-bold">
                {booking.kind} with {booking.agent}
            </h1>
            <p className="mt-2">
                {booking.when}
                {booking.address && ` · ${booking.address}`}
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}
            {booking.status === 'cancelled' && <p className="mt-4 rounded-xl bg-white p-4">This booking is cancelled.</p>}
            {booking.open && (
                <div className="mt-6 grid gap-4">
                    <div className="flex flex-wrap gap-3">
                        <a href={`/bookings/${booking.token}.ics`} className={`${button} bg-brand-ink text-white`}>
                            Add to calendar
                        </a>
                        <button
                            type="button"
                            className={`${button} border-brand-line border bg-white`}
                            onClick={() => setMoving((m) => !m)}
                            aria-expanded={moving}
                        >
                            Change the time
                        </button>
                        <button
                            type="button"
                            className={`${button} border-brand-line border bg-white`}
                            onClick={() => {
                                if (window.confirm('Cancel this booking?')) {
                                    router.post(`/bookings/${booking.token}/cancel`);
                                }
                            }}
                        >
                            Cancel
                        </button>
                    </div>
                    {moving && (
                        <div className="grid gap-3 rounded-xl bg-white p-4">
                            <SlotPicker days={days} value={start} onChange={setStart} />
                            <InputError message={errors.starts_at} />
                            <div>
                                <button
                                    type="button"
                                    disabled={start === null}
                                    className={`${button} bg-brand-ink text-white disabled:opacity-60`}
                                    onClick={() => router.post(`/bookings/${booking.token}/move`, { starts_at: start })}
                                >
                                    Move to this time
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </SimplePage>
    );
}
