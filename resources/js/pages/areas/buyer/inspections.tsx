import { Calendar, MessageSquare } from 'lucide-react';

import { BookingLink } from '@/components/soldly/booking-dialog';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface BookingRow {
    id: number;
    address: string | null;
    when: string | null;
    upcoming: boolean;
    status: string;
    url: string;
    calendar: string;
}

interface EnquiryRow {
    id: number;
    address: string | null;
    asked: string;
    message: string | null;
}

/** The buyer's inspection bookings, upcoming first, and the homes they asked about. */
export default function BuyerInspections({ bookings, enquiries }: { bookings: BookingRow[]; enquiries: EnquiryRow[] }) {
    const upcoming = bookings.filter((b) => b.upcoming);
    const past = bookings.filter((b) => !b.upcoming);

    const list = (rows: BookingRow[]) => (
        <ul className="divide-brand-line divide-y">
            {rows.map((b) => (
                <li key={b.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p className="font-semibold">{b.address}</p>
                        <p className="text-brand-muted text-sm">{b.when}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <StatusBadge tone={b.upcoming ? 'green' : 'gray'}>{b.status}</StatusBadge>
                        {b.upcoming && (
                            <a href={b.calendar} className="text-brand-green min-h-11 content-center text-sm font-medium underline">
                                Add to calendar<span className="sr-only"> for {b.address}</span>
                            </a>
                        )}
                        <BookingLink
                            url={b.url}
                            title={`${b.address ?? 'Inspection'}${b.when ? `, ${b.when}` : ''}`}
                            detail={b.status}
                            upcoming={b.upcoming}
                            className="text-brand-green min-h-11 content-center text-sm font-medium underline"
                        >
                            Details<span className="sr-only"> for {b.address}</span>
                        </BookingLink>
                    </div>
                </li>
            ))}
        </ul>
    );

    return (
        <BackOfficeShell area="buyer" title="Inspections">
            <PageHeader title="Inspections" description="Open homes and private inspections you booked, and homes you asked about." />
            <div className="grid gap-5">
                <SectionCard title="Coming up">
                    {upcoming.length === 0 ? (
                        <EmptyState icon={Calendar} title="No inspections booked">
                            Book an open home from any listing and it appears here.
                        </EmptyState>
                    ) : (
                        list(upcoming)
                    )}
                </SectionCard>
                {past.length > 0 && <SectionCard title="Past and cancelled">{list(past)}</SectionCard>}
                <SectionCard title="Homes you asked about">
                    {enquiries.length === 0 ? (
                        <EmptyState icon={MessageSquare} title="No questions yet">
                            Questions you send to sellers appear here.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {enquiries.map((e) => (
                                <li key={e.id} className="py-3">
                                    <p className="font-semibold">{e.address}</p>
                                    <p className="text-brand-muted text-sm">Asked {e.asked}</p>
                                    {e.message && <p className="mt-1 text-sm">{e.message}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
