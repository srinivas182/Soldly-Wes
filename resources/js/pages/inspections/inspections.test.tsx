import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const patch = vi.fn();
const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: {
            post: (...a: unknown[]) => post(...a),
            patch: (...a: unknown[]) => patch(...a),
            put: (...a: unknown[]) => put(...a),
            get: vi.fn(),
            delete: vi.fn(),
        },
        usePage: () => ({
            url: '/seller/inspections',
            props: { auth: { user: { name: 'Kate', email: 'k@example.com' } }, areas: [], errors: {}, flash: { status: null, code_sent: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T | T, v?: unknown) => setState((d) => (typeof k === 'object' ? (k as T) : { ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                patch: (...a: unknown[]) => patch(...a, data),
                transform: vi.fn(),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import { InspectionBooking } from '@/components/soldly/inspection-booking';
import CheckIn from '@/pages/inspection/check-in';

import { VendorTimesCard } from '@/components/soldly/vendor-times';

import InspectionsIndex from './index';
import InspectionShow from './show';

describe('Inspection times (Sprint 47.1)', () => {
    it('offers private times one buyer each, removes free ones, and lets the agency choose who manages times', () => {
        post.mockClear();
        render(
            <InspectionsIndex
                area="agency"
                listings={[{ id: 'abc', address: '12 Harbour St, Manly', seller_manages: true }]}
                sellerDefault
                inspections={[
                    {
                        id: 5,
                        label: 'Sat 12 Dec, 9:00–9:30am',
                        address: '12 Harbour St',
                        type: 'private',
                        past: false,
                        booked: 0,
                        attended: 0,
                        capacity: 1,
                        bookable: true,
                        window: 'abcdefghijkl',
                        by_seller: true,
                    },
                ]}
                requests={[]}
            />,
        );
        const add = screen.queryByRole('button', { name: '+ Add inspection times' });
        if (add && add.getAttribute('aria-expanded') === 'false') fireEvent.click(add); // Sprint 55.5: the form opens on demand
        expect(screen.getByText(/Private time, booked online/)).toHaveTextContent('added by the seller');
        expect(screen.getByText('Free')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Private times (one buyer each)'));
        fireEvent.change(screen.getByLabelText('Each time lasts'), { target: { value: '20' } });
        fireEvent.change(screen.getByLabelText('Gap between buyers'), { target: { value: '5' } });
        expect(screen.queryByLabelText('Most people (optional)')).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Date'), { target: { value: '2026-12-12' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add private times' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/inspections',
            expect.anything(),
            expect.objectContaining({ kind: 'private_slots', minutes: '20', gap: '5' }),
        );
        fireEvent.click(screen.getByRole('button', { name: /Remove free private times/ }));
        expect(post).toHaveBeenCalledWith('/agency/inspections/windows/abcdefghijkl/withdraw', {}, expect.anything());
        fireEvent.click(screen.getByLabelText('The seller can manage times at 12 Harbour St, Manly'));
        expect(put).toHaveBeenCalledWith('/agency/inspections/listings/abc/seller-times', { seller_manages: false }, expect.anything());
        fireEvent.click(screen.getByLabelText('Sellers can manage times on new listings'));
        expect(put).toHaveBeenCalledWith('/agency/inspections/seller-times-default', { seller_manages: false }, expect.anything());
    });

    it('lets the seller add and cancel times on their page only when allowed', () => {
        post.mockClear();
        const times = {
            can_manage: true,
            upcoming: [{ id: 3, label: 'Sat 12 Dec, 11:00–11:30am', type: 'open_home', bookable: false, booked: 4 }],
            lengths: [15, 30],
            gaps: [0, 5],
        };
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const { unmount } = render(<VendorTimesCard token="tok" times={times} />);
        expect(screen.getByText('Open home · 4 booked')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Cancel/ }));
        expect(post).toHaveBeenCalledWith('/vendor/tok/inspections/3/cancel', {}, expect.anything());
        fireEvent.change(screen.getByLabelText('Date'), { target: { value: '2026-12-13' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(post).toHaveBeenCalledWith(
            '/vendor/tok/inspections',
            expect.anything(),
            expect.objectContaining({ kind: 'open_home', date: '2026-12-13' }),
        );
        unmount();
        render(<VendorTimesCard token="tok" times={{ ...times, can_manage: false }} />);
        expect(screen.queryByRole('button', { name: /Cancel/ })).not.toBeInTheDocument();
        expect(screen.getByText(/Your agent sets the inspection times/)).toBeInTheDocument();
    });

    it('shows free private times on the listing page as one-buyer bookings', () => {
        render(
            <InspectionBooking
                url="/property/x"
                inspections={[
                    {
                        id: 9,
                        label: 'Sat 12 Dec, 9:00–9:30am',
                        starts_at: '2026-12-12T09:00:00+11:00',
                        places_left: null,
                        registration_required: false,
                        running_late: null,
                        private: true,
                    },
                ]}
            />,
        );
        expect(screen.getByText('Private inspection, just you')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Book this time' })).toBeInTheDocument();
    });
});

describe('Inspections', () => {
    it('adds an open home and lists requests to answer', () => {
        render(
            <InspectionsIndex
                area="seller"
                listings={[{ id: 'abc', address: '12 Harbour St, Manly' }]}
                inspections={[
                    {
                        id: 1,
                        label: 'Sat 12 Dec, 11:00–11:30am',
                        address: '12 Harbour St',
                        type: 'open_home',
                        past: false,
                        booked: 3,
                        attended: 0,
                        capacity: 10,
                    },
                ]}
                requests={[
                    {
                        id: 7,
                        name: 'Bea',
                        mobile: '0412 345 678',
                        verified: true,
                        address: '12 Harbour St',
                        preferred_times: 'Evenings',
                        at: '2026-12-09T00:00:00Z',
                    },
                ]}
            />,
        );
        const add = screen.queryByRole('button', { name: '+ Add inspection times' });
        if (add && add.getAttribute('aria-expanded') === 'false') fireEvent.click(add); // Sprint 55.5: the form opens on demand
        expect(screen.getByText('3 booked of 10')).toBeInTheDocument();
        expect(screen.getByText('mobile verified')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Date'), { target: { value: '2026-12-13' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add open home' }));
        expect(post).toHaveBeenCalledWith(
            '/seller/inspections',
            expect.anything(),
            expect.objectContaining({ listing: 'abc', date: '2026-12-13', start: '11:00' }),
        );
    });

    it('shows the register with private attendees, the QR code and changes', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(
            <InspectionShow
                area="seller"
                inspection={{
                    id: 4,
                    listing: 'abc',
                    label: 'Sat 12 Dec, 11:00–11:30am',
                    address: '12 Harbour St',
                    type: 'open_home',
                    cancelled: false,
                    past: false,
                    capacity: null,
                    running_late: null,
                    date: '2026-12-12',
                    start: '11:00',
                    end: '11:30',
                }}
                checkinUrl="https://soldly.test/check-in/abc"
                shareUrl="https://soldly.test/inspection-share/x"
                bookings={[]}
                attendees={[
                    {
                        id: 1,
                        name: 'Buyer 1',
                        contact: 'Kept private; reply through SoldSolo',
                        visits: 2,
                        interest: null,
                        notes: null,
                        method: 'qr',
                        feedback: ['Loved it'],
                        at: '2026-12-12T00:05:00Z',
                    },
                ]}
                interest={{ hot: 'Hot', warm: 'Warm', cold: 'Cold' }}
            />,
        );
        expect(screen.getByText('Visit 2')).toBeInTheDocument();
        expect(screen.getByText('Feedback: Loved it')).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'QR code for check-in' }).innerHTML).toContain('<svg');
        fireEvent.click(screen.getByRole('button', { name: 'Cancel it' }));
        expect(patch).toHaveBeenCalledWith('/seller/inspections/4', { action: 'cancel' }, { preserveScroll: true });
        fireEvent.change(screen.getByLabelText('Interest of Buyer 1'), { target: { value: 'hot' } });
        expect(patch).toHaveBeenCalledWith('/seller/inspection-attendances/1', { interest: 'hot', notes: null }, { preserveScroll: true });
    });

    it('lets buyers book a place on the listing page', () => {
        render(
            <InspectionBooking
                url="/property/manly-x"
                inspections={[
                    { id: 9, label: 'Sat 12 Dec, 11:00–11:30am', starts_at: '', places_left: 3, registration_required: false, running_late: null },
                ]}
            />,
        );
        expect(screen.getByText('3 places left')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Book a place' }));
        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Bea' } });
        fireEvent.click(screen.getByRole('button', { name: 'Book' }));
        expect(post).toHaveBeenCalledWith(
            '/property/manly-x/inspections/9/book',
            expect.anything(),
            expect.objectContaining({ name: 'Bea', people: '1' }),
        );
    });

    it('asks private sellers buyers whether to share their details at check-in', () => {
        render(<CheckIn token="abc" address="12 Harbour St" inspection="Sat 12 Dec, 11:00–11:30am" privateSeller kiosk={false} />);
        expect(screen.getByLabelText(/Share my name and contact details with the seller/)).not.toBeChecked();
        expect(screen.getByRole('link', { name: 'Collection notice' })).toHaveAttribute('href', '/collection-notice');
    });
});

describe('Likelihood score on attendees (Sprint 47.3)', () => {
    it('shows the score, band and each reason with its points', async () => {
        const { ScoreLine } = await import('./show');
        render(
            <ScoreLine
                score={{
                    score: 75,
                    score_band: 'hot',
                    score_reasons: [
                        { key: 'attended', label: 'Came to an inspection', points: 15 },
                        { key: 'needs_to_sell', label: 'Needs to sell first', points: -10 },
                    ],
                }}
            />,
        );
        expect(screen.getByText('Likelihood 75/100 · Hot')).toBeInTheDocument();
        expect(screen.getByText('Came to an inspection (+15)')).toBeInTheDocument();
        expect(screen.getByText('Needs to sell first (-10)')).toBeInTheDocument();
    });
});

describe('Listing report links (Sprint 47.5)', () => {
    it('links to the buyers for this home and the PDF', async () => {
        const { default: Report } = await import('./report');
        render(
            <Report
                area="agent"
                listing="abc"
                canShare={false}
                report={{
                    address: '12 Harbour St',
                    weeks: [],
                    totals: { enquiries: 0, inspections: 0, attendees: 0, repeat: 0 },
                    opinions: {},
                    prices: {},
                    comments: [],
                    offers: { count: 0, open: 0, highest: null, status: 'No offers yet' },
                }}
            />,
        );
        expect(screen.getByRole('link', { name: 'Buyers for this home' })).toHaveAttribute('href', '/agent/buyer-leads?listing=abc');
        expect(screen.getByRole('link', { name: 'Download the report (PDF)' })).toHaveAttribute('href', '/agent/buyer-leads/listings/abc/report.pdf');
    });
});
