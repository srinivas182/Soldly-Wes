import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { InspectionReportView } from './inspection-report';

const base = {
    address: '12 Harbour St',
    weeks: [{ week: 'Week of 7 Dec', enquiries: 3, inspections: 1, attendees: 6, feedback: 2, offers: 2 }],
    totals: { enquiries: 3, inspections: 1, attendees: 6, repeat: 1 },
    opinions: { 'Loved it': 1 },
    prices: { 'About right': 1 },
    comments: [],
};

describe('Vendor report', () => {
    it('shows offers for the vendor', () => {
        render(
            <InspectionReportView
                report={{ ...base, offers: { count: 2, open: 2, highest: '$1,050,000', status: 'Offers are being considered.' } }}
            />,
        );
        expect(screen.getByLabelText('Offers')).toHaveTextContent('2 offers received, 2 still open. Highest: $1,050,000.');
        expect(screen.getByRole('columnheader', { name: 'Offers' })).toBeInTheDocument();
    });

    it('still works for reports without offers', () => {
        render(<InspectionReportView report={base} />);
        expect(screen.queryByLabelText('Offers')).not.toBeInTheDocument();
    });
});
