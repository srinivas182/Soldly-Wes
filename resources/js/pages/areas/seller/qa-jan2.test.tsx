import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), reload: vi.fn(), put: vi.fn() } }));
const form = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', async () => {
    const actual = await vi.importActual<Record<string, unknown>>('@inertiajs/react');
    return {
        ...actual,
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router,
        usePage: () => ({ url: '/seller', props: { errors: {}, flash: { status: null } } }),
        useForm: (initial: Record<string, unknown>) => ({
            data: initial,
            setData: vi.fn(),
            transform: vi.fn(),
            put: vi.fn(),
            processing: false,
            errors: form.errors,
        }),
    };
});

import { PortalPriceTable } from '@/components/soldly/portal-price-table';

import OrderResult, { OrderLine } from './order';

describe('QA observations of 2 January 2027', () => {
    it('extra portals waiting for payment are not "waiting for Stripe", and each portal name is bold', () => {
        render(
            <OrderResult
                order={{
                    id: 'o1',
                    kind: 'extra_portals',
                    status: 'pending',
                    settled: false,
                    items: [{ description: 'Listing on Allhomes (12 Seaview Downs SA 5049)', total_cents: 13200 }],
                    discount_cents: 0,
                    total_cents: 13200,
                    gst_cents: 1200,
                    listing: '12 Seaview Downs SA 5049',
                    listing_id: 'L1',
                }}
                invoice={null}
            />,
        );
        expect(screen.queryByText(/Waiting for Stripe to confirm/)).toBeNull();
        expect(screen.getByRole('button', { name: 'Pay $132.00' })).toBeInTheDocument();
        expect(screen.getByText('Allhomes').tagName).toBe('STRONG');
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('OrderLine leaves other lines as they are', () => {
        render(<OrderLine text="Plus package" />);
        expect(screen.getByText('Plus package')).toBeInTheDocument();
    });

    it('the price table explains From and To and shows every problem beside its row', () => {
        form.errors = { 'rows.0.postcode_to': 'The last postcode must come after the first.' };
        render(
            <PortalPriceTable
                prices={[
                    {
                        portal_key: 'allhomes',
                        postcode_from: 4999,
                        postcode_to: 4000,
                        price_from: null,
                        price_to: null,
                        package_slug: null,
                        amount_cents: 12000,
                        note: null,
                    },
                ]}
                priceable={[{ key: 'allhomes', name: 'Allhomes' }]}
                packages={[]}
                gstPercent={10}
                canEdit
            />,
        );
        expect(screen.getByText('Postcodes (from, to)')).toBeInTheDocument();
        expect(screen.getByLabelText('Last postcode')).toHaveAttribute('placeholder', 'To (any)');
        expect(screen.getByText(/leave To empty for no upper limit/)).toBeInTheDocument();
        expect(screen.getByText('Row 1: The last postcode must come after the first.')).toBeInTheDocument();
        expect(screen.getByText('Not saved. Fix the rows marked in red, then press Save prices.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Save prices' }));
    });
});
