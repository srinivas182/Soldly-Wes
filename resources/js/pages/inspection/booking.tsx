import { router, usePage } from '@inertiajs/react';

import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface BookingProps {
    token: string;
    status: string;
    when: string;
    where: string;
    cancelled: boolean;
}

/** A buyer's booking: add it to the calendar, or cancel it. */
export default function Booking({ token, status, when, where, cancelled }: BookingProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <SimplePage title="Your inspection">
            <h1 className="text-2xl font-bold">Your inspection</h1>
            <p className="mt-2">
                {where}, {when}
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}
            {cancelled ? (
                <p className="mt-4 rounded-xl bg-white p-4">This inspection has been cancelled.</p>
            ) : status === 'booked' ? (
                <div className="mt-6 flex flex-wrap gap-3">
                    <a
                        href={`/inspection-bookings/${token}.ics`}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                    >
                        Add to calendar
                    </a>
                    <button
                        type="button"
                        className="border-brand-line min-h-11 rounded-full border bg-white px-5 font-semibold"
                        onClick={() => window.confirm('Cancel your booking?') && router.post(`/inspection-bookings/${token}/cancel`)}
                    >
                        Cancel my booking
                    </button>
                </div>
            ) : (
                <p className="mt-4 rounded-xl bg-white p-4">{status === 'cancelled' ? 'You cancelled this booking.' : 'Thanks for coming.'}</p>
            )}
        </SimplePage>
    );
}
