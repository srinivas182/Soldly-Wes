import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const page = {
    props: {
        auth: { user: null },
        flash: { status: null },
        turnstileSiteKey: null,
        storefront: { id: 1, name: 'SoldSolo Homes', tagline: null, logo_url: null, primary_color: '#1F5C4A', is_house: true, agency_name: null },
    },
};

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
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

import { type EstimateData } from './estimate-result';
import Start from './start';

const estimate = {
    id: '01jtestestimate0000000000a',
    address: 'Seaview VIC 3999',
    property_type_label: 'House',
    bedrooms: 3,
    bathrooms: 2,
    low: 765000,
    high: 1035000,
    is_suburb_median: true,
} as EstimateData;

const consentText = { collection: 'I have read the collection notice.', marketing: 'Send me tips.' };

describe('Seller start', () => {
    it('shows what the draft listing will start with', () => {
        render(<Start estimate={estimate} googleEnabled={false} consentText={consentText} />);

        expect(screen.getByText('Seaview VIC 3999')).toBeInTheDocument();
        expect(screen.getByText('House · 3 bed · 2 bath')).toBeInTheDocument();
        expect(screen.getByText('Suburb guide: $765,000 – $1,035,000')).toBeInTheDocument();
        expect(screen.queryByText('Continue with Google')).toBeNull();
    });

    it('asks for the collection notice and keeps marketing optional and unticked', () => {
        render(<Start estimate={null} googleEnabled consentText={consentText} />);

        expect(screen.getByRole('checkbox', { name: /collection notice/ })).not.toBeChecked();
        expect(screen.getByRole('checkbox', { name: /Send me tips\. \(optional\)/ })).not.toBeChecked();
        expect(screen.getByRole('link', { name: 'Get your free price estimate first' })).toHaveAttribute('href', '/estimate');
        expect(screen.getByRole('link', { name: 'Continue with Google' })).toHaveAttribute('href', '/auth/google?marketing=0');
    });
});
