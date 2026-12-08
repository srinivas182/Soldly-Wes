import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const page = {
    props: {
        auth: { user: null },
        flash: { status: null as string | null },
        turnstileSiteKey: null,
        storefront: { id: 1, name: 'Soldly Homes', tagline: null, logo_url: null, primary_color: '#1F5C4A', is_house: true, agency_name: null },
    },
};

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => page,
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

import EstimateResult, { type EstimateData } from './estimate-result';

const base: EstimateData = {
    id: '01JTEST',
    address: '7 Elm Court, Seaview VIC 3999',
    is_street_address: true,
    suburb: 'Seaview',
    state: 'VIC',
    property_type: 'house',
    property_type_label: 'House',
    bedrooms: 4,
    bathrooms: 2,
    car_spaces: 2,
    low: 1150000,
    mid: 1200000,
    high: 1250000,
    confidence: 'high',
    confidence_label: 'High confidence',
    is_suburb_median: false,
    source_label: 'Domain price estimate',
    source_date: '2026-11-30',
    needs_review: false,
    created_at: '2026-12-08T00:00:00Z',
};

const types = [
    { value: 'house', label: 'House' },
    { value: 'unit', label: 'Apartment or unit' },
];

describe('Estimate result', () => {
    it('shows the range, confidence and source', () => {
        render(<EstimateResult estimate={base} propertyTypes={types} addressRef="gnaf:1" startUrl="/register?estimate=01JTEST" />);

        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('7 Elm Court, Seaview VIC 3999');
        expect(screen.getByText('$1.15m – $1.25m')).toBeInTheDocument();
        expect(screen.getByText('High confidence')).toBeInTheDocument();
        expect(screen.getByText(/Source: Domain price estimate, November 2026/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start my free draft listing' })).toHaveAttribute('href', '/register?estimate=01JTEST');
        expect(screen.queryByText('Want a more accurate price?')).toBeNull();
        expect(document.querySelector('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
    });

    it('says plainly when the figure is only a suburb median', () => {
        render(
            <EstimateResult
                estimate={{
                    ...base,
                    confidence: 'low',
                    confidence_label: 'Low confidence',
                    is_suburb_median: true,
                    needs_review: true,
                    low: 850000,
                    high: 1150000,
                }}
                propertyTypes={types}
                addressRef="suburb:1"
                startUrl="/register"
            />,
        );

        expect(screen.getByText('Suburb price guide')).toBeInTheDocument();
        expect(screen.getByText(/not an estimate for your home/)).toBeInTheDocument();
        expect(screen.getByText('Want a more accurate price?')).toBeInTheDocument();
    });

    it('shows no number when there is no reliable estimate', () => {
        render(
            <EstimateResult
                estimate={{
                    ...base,
                    low: null,
                    mid: null,
                    high: null,
                    confidence: null,
                    confidence_label: null,
                    source_label: null,
                    needs_review: true,
                }}
                propertyTypes={types}
                addressRef="gnaf:1"
                startUrl="/register"
            />,
        );

        expect(screen.getByText("We can't give a reliable estimate for this property yet.")).toBeInTheDocument();
        expect(screen.queryByText(/\$/)).toBeNull();
    });

    it('asks for explicit consent before tracking and confirms by email', () => {
        const { rerender } = render(<EstimateResult estimate={base} propertyTypes={types} addressRef="gnaf:1" startUrl="/register" />);

        expect(screen.getByRole('checkbox', { name: /once a month/ })).not.toBeChecked();
        expect(screen.getByRole('button', { name: 'Track my property' })).toBeInTheDocument();

        page.props.flash.status = 'track-check-email';
        rerender(<EstimateResult estimate={base} propertyTypes={types} addressRef="gnaf:1" startUrl="/register" />);
        expect(screen.getByRole('status')).toHaveTextContent('Check your email and confirm');
        page.props.flash.status = null;
    });
});

describe('Buyers looking', () => {
    it('shows the number of matched buyers when there are enough', () => {
        render(
            <EstimateResult
                estimate={base}
                propertyTypes={types}
                addressRef="gnaf:1"
                startUrl="/register"
                buyers={{ count: 23, threshold: 3 }}
                alertsUrl="/buyer-alerts?suburb=1"
            />,
        );

        expect(screen.getByText('23 buyers')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Buying too? Get alerts' })).toHaveAttribute('href', '/buyer-alerts?suburb=1');
    });

    it('does not show a small number', () => {
        render(
            <EstimateResult estimate={base} propertyTypes={types} addressRef="gnaf:1" startUrl="/register" buyers={{ count: null, threshold: 3 }} />,
        );

        expect(screen.getByText(/Fewer than 3 buyers/)).toBeInTheDocument();
    });
});
