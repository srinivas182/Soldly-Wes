import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router }));

import { PortalPriceTools } from './portal-price-tools';

const current = [
    {
        id: 1,
        portal_key: 'domain',
        postcode_from: 4000,
        postcode_to: 4999,
        price_from: null,
        price_to: null,
        package_slug: null,
        amount_cents: 25000,
        note: null,
    },
];
const priceable = [
    { key: 'domain', name: 'Domain', price_page_url: 'https://prices.example.com', checked: '2 Jan 2027' },
    { key: 'homely', name: 'Homely', price_page_url: null, checked: null },
];

afterEach(() => {
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('Portal prices from a spreadsheet and the AI check (Sprint 75.3)', () => {
    it('previews an uploaded file (new, changed, removed, problems) and saves only when HQ says so', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({
                ok: true,
                json: async () => ({
                    rows: [
                        { ...current[0], id: undefined, amount_cents: 27500 },
                        {
                            portal_key: 'homely',
                            postcode_from: null,
                            postcode_to: null,
                            price_from: null,
                            price_to: null,
                            package_slug: null,
                            amount_cents: 9900,
                            note: null,
                        },
                    ],
                    errors: [{ line: 4, message: '"Nowhere" is not one of the extra portals.' }],
                }),
            })),
        );
        render(<PortalPriceTools prices={current} priceable={priceable} suggestions={[]} />);
        expect(screen.getByRole('link', { name: /Download current prices/ })).toHaveAttribute(
            'href',
            '/admin/private-selling/portal-prices/download',
        );
        fireEvent.change(screen.getByLabelText('Choose a CSV or Excel file of portal prices'), {
            target: { files: [new File(['x'], 'prices.csv')] },
        });

        expect(await screen.findByText('Check before you save')).toBeInTheDocument();
        expect(screen.getByText('1 new')).toBeInTheDocument();
        expect(screen.getByText('1 changed')).toBeInTheDocument();
        expect(screen.getByText('0 removed')).toBeInTheDocument();
        expect(screen.getByText(/Row 4: "Nowhere"/)).toBeInTheDocument();
        expect(router.put).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Save 2 prices' }));
        expect(router.put).toHaveBeenCalledWith(
            '/admin/private-selling/portal-prices',
            expect.objectContaining({ rows: expect.any(Array) }),
            expect.anything(),
        );
    });

    it('runs the AI check, says what happened and shows when each portal was checked', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: true, json: async () => ({ checked: ['Domain'], skipped: ['Homely'], suggested: 1, problems: [] }) })),
        );
        render(<PortalPriceTools prices={current} priceable={priceable} suggestions={[]} />);
        expect(screen.getByText('Checked 2 Jan 2027')).toBeInTheDocument();
        expect(screen.getByText('Not checked yet')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Check latest prices with AI/ }));
        expect(
            await screen.findByText(/Checked Domain\. 1 suggestion to review below\. Add a price page link to check Homely\./),
        ).toBeInTheDocument();
        await waitFor(() => expect(router.reload).toHaveBeenCalled());
    });

    it('shows each suggestion with the page’s own words, to use or ignore', () => {
        render(
            <PortalPriceTools
                prices={current}
                priceable={priceable}
                suggestions={[
                    {
                        id: 9,
                        portal: 'Domain',
                        current_cents: 25000,
                        suggested_cents: 27000,
                        covers: 'Standard listing',
                        quote: 'Standard listing: $297',
                        source_url: 'https://prices.example.com',
                        found: '2 Jan 2027',
                    },
                ]}
            />,
        );
        expect(screen.getByText('Domain: $250 → $270 before GST')).toBeInTheDocument();
        expect(screen.getByText('“Standard listing: $297”')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Use \$270/ }));
        expect(router.post).toHaveBeenCalledWith('/admin/private-selling/portal-price-suggestions/9/accept', {}, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: /Ignore/ }));
        expect(router.post).toHaveBeenCalledWith('/admin/private-selling/portal-price-suggestions/9/ignore', {}, expect.anything());
    });
});
