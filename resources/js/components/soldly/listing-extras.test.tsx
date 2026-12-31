import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { AddToCalendar, LocationMap, RepaymentsGuide, StickyContactBar, SuburbSnapshot, icsFor, mapEmbed, monthlyRepayment } from './listing-extras';

describe('Listing page extras (Sprint 51.9)', () => {
    it('loads the map only when asked, with schools, stations and the state’s school zones', () => {
        render(<LocationMap geo={{ lat: -33.8, lng: 151.2 }} address="9 Fig Tree Lane" state="NSW" />);
        expect(screen.queryByTitle('Map of 9 Fig Tree Lane')).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: /Show the map/ }));
        expect(screen.getByTitle('Map of 9 Fig Tree Lane').getAttribute('src')).toBe(mapEmbed({ lat: -33.8, lng: 151.2 }));
        expect(mapEmbed({ lat: -33.8, lng: 151.2 })).toContain('marker=-33.8%2C151.2');
        expect(screen.getByRole('link', { name: /Schools nearby/ }).getAttribute('href')).toContain('query=school#map=15/-33.8/151.2');
        expect(screen.getByRole('link', { name: /Check the school zones \(NSW\)/ })).toHaveAttribute(
            'href',
            'https://schoolfinder.education.nsw.gov.au/',
        );
    });

    it('shows the suburb at a glance, with sold prices only when they were disclosed', () => {
        render(
            <SuburbSnapshot
                forSaleLabel="Homes for sale"
                snapshot={{
                    suburb: 'Seaview',
                    median: { price: 1250000, type: 'houses', sales: 48, period: 'September 2026', source: 'NSW Valuer General' },
                    for_sale: 6,
                    sold: [
                        { street: 'Banksia Crescent', price: 1310000, date: 'Nov 2026', beds: 4 },
                        { street: '', price: null, date: 'Oct 2026', beds: 3 },
                    ],
                    median_days: 21,
                    buyers: 12,
                    url: '/suburbs/seaview-qld',
                }}
            />,
        );
        expect(screen.getByText('$1,250,000')).toBeInTheDocument();
        expect(screen.getByText('September 2026 · NSW Valuer General')).toBeInTheDocument();
        expect(screen.getByText('21')).toBeInTheDocument();
        expect(screen.getByText(/\$1,310,000 · Nov 2026/)).toBeInTheDocument();
        expect(screen.getByText(/Price withheld · Oct 2026/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'More about Seaview' })).toHaveAttribute('href', '/suburbs/seaview-qld');
    });

    it('works out repayments', () => {
        expect(Math.round(monthlyRepayment(800000, 6, 30))).toBe(4796);
        expect(monthlyRepayment(120000, 0, 10)).toBe(1000);
        render(<RepaymentsGuide price={1000000} />);
        // Sprint 71.4: only the price is filled in; no estimate until all three are entered.
        expect(screen.getByLabelText('Price')).toHaveValue(1000000);
        expect(screen.getByLabelText('Deposit (%)')).toHaveValue(null);
        expect(screen.getByLabelText('Interest rate (%)')).toHaveValue(null);
        expect(screen.getByLabelText('Loan term (years)')).toHaveValue('');
        expect(screen.queryByText(/a month/)).not.toBeInTheDocument();
        expect(screen.getByText('Enter your deposit, interest rate and loan term to see an estimate.')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Deposit (%)'), { target: { value: '10' } });
        fireEvent.change(screen.getByLabelText('Interest rate (%)'), { target: { value: '6' } });
        expect(screen.queryByText(/a month/)).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Loan term (years)'), { target: { value: '30' } });
        expect(screen.getByText(/on a loan of \$900,000/)).toBeInTheDocument();
        expect(screen.getByText('$5,396')).toBeInTheDocument();
        expect(screen.getByText(/This is a guide only, not a loan offer/)).toBeInTheDocument();
    });

    it('adds an open home to a calendar', () => {
        const i = { id: 5, label: 'Sat 10:00 am', starts_at: '2027-01-09T00:00:00Z', ends_at: '2027-01-09T00:30:00Z' };
        const ics = icsFor(i, 'Open home: 9 Fig Tree Lane, Seaview', '9 Fig Tree Lane, Seaview', 'https://x.test/p');
        expect(ics).toContain('DTSTART:20270109T000000Z');
        expect(ics).toContain('DTEND:20270109T003000Z');
        expect(ics).toContain('SUMMARY:Open home: 9 Fig Tree Lane\\, Seaview');
        render(<AddToCalendar inspection={i} title="Open home" address="9 Fig Tree Lane" url="https://x.test/p" />);
        expect(screen.getByRole('link', { name: /Add to calendar/ })).toHaveAttribute('download', 'inspection-5.ics');
        expect(screen.getByRole('link', { name: /Google Calendar/ }).getAttribute('href')).toContain('dates=20270109T000000Z/20270109T003000Z');
    });

    it('keeps Call and Enquire at the bottom on phones, except in a draft preview', () => {
        const { rerender } = render(<StickyContactBar phone="0400 111 222" label="Email Sam" inert={false} />);
        expect(screen.getByRole('link', { name: 'Call' })).toHaveAttribute('href', 'tel:0400111222');
        expect(screen.getByRole('link', { name: 'Email Sam' })).toHaveAttribute('href', '#enquire');
        rerender(<StickyContactBar phone="0400 111 222" label="Email Sam" inert />);
        expect(screen.queryByRole('region', { name: 'Contact' })).toBeNull();
    });
});
