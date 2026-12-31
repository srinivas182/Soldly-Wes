import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { PortalChoice, type PortalExtras } from './portal-choice';

const extras: PortalExtras = {
    included: [
        { key: 'socialrealestate', name: 'socialrealestate.ai' },
        { key: 'rea', name: 'realestate.com.au' },
    ],
    optional: [
        { key: 'domain', name: 'Domain', cents: 30000, chosen: false },
        { key: 'homely', name: 'Homely', cents: null, chosen: false },
    ],
    total_cents: 0,
    to_quote: false,
    gst_percent: 10,
    pending: null,
};

describe('PortalChoice (Sprint 71.3)', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows what is included and the price of each extra, and saves a tick', async () => {
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(
            new Response(
                JSON.stringify({
                    portal_extras: { ...extras, optional: [{ ...extras.optional[0], chosen: true }, extras.optional[1]], total_cents: 30000 },
                }),
            ),
        );
        render(<PortalChoice base="/seller/listings/l1" extras={extras} />);

        expect(screen.getAllByText('Included')).toHaveLength(2);
        expect(screen.getByText('+$300.00')).toBeInTheDocument();
        expect(screen.getByText('Price confirmed by us')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('checkbox', { name: /Domain/ }));
        await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('Extra: $300.00, plus GST'));
        expect(screen.getByRole('status')).toHaveTextContent('You pay only after we have checked your listing and confirmed the price');
        expect(fetchMock).toHaveBeenCalledWith(
            '/seller/listings/l1/extra-portals',
            expect.objectContaining({ method: 'PUT', body: JSON.stringify({ portals: ['domain'] }) }),
        );
    });

    it('links to the order once HQ has confirmed the price', () => {
        render(
            <PortalChoice
                base="/seller/listings/l1"
                extras={{ ...extras, pending: { order: 'o1', total_cents: 33000, portals: ['Domain'], paid: false } }}
            />,
        );
        expect(screen.getByRole('link', { name: 'Review and pay' })).toHaveAttribute('href', '/seller/orders/o1');
    });
});
