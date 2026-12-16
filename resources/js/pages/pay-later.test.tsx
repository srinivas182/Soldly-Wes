import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const put = vi.fn();
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    router: { post: (...a: unknown[]) => post(...a) },
    usePage: () => ({ props: { flash: { status: null } } }),
    useForm: <T extends object>(initial: T) => {
        const [data, set] = useState(initial);
        return {
            data,
            setData: (k: keyof T, v: unknown) => set({ ...data, [k]: v }),
            put: (...a: unknown[]) => put(...a, data),
            processing: false,
            errors: {},
        };
    },
}));

import PayLaterPage from './pay-later';

const partners = [
    {
        partner: 'property_credit' as const,
        name: 'Property.Credit',
        website: 'https://property.credit',
        enabled: false,
        has_key: false,
        application_url: '',
        fee_note: '',
        notify_email: '',
    },
    {
        partner: 'campaignagent' as const,
        name: 'CampaignAgent',
        website: 'https://campaignagent.com.au',
        enabled: true,
        has_key: true,
        application_url: 'https://x.test',
        fee_note: 'Flat 6.9%',
        notify_email: 'a@b.test',
    },
];

describe('Pay at settlement (Sprint 48.3)', () => {
    it('saves a partner and confirms an application with the partner’s reference', () => {
        vi.spyOn(window, 'prompt').mockReturnValue('PC-1');
        render(
            <PayLaterPage
                area="agency"
                partners={partners}
                orders={[
                    {
                        id: 'ord1',
                        buyer: 'Kate',
                        listing: '12 Harbour St',
                        amount_cents: 142450,
                        partner: 'CampaignAgent',
                        status: 'awaiting',
                        reference: null,
                        notified: false,
                        date: '16 Dec 2026',
                    },
                ]}
            />,
        );
        expect(screen.getByText('(saved; leave empty to keep it)')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Offer Property.Credit at checkout'));
        fireEvent.click(screen.getAllByRole('button', { name: 'Save' })[0]);
        expect(put).toHaveBeenCalledWith(
            '/agency/payments/pay-later/partners/property_credit',
            expect.anything(),
            expect.objectContaining({ enabled: true }),
        );
        fireEvent.click(screen.getByRole('button', { name: /^Approved/ }));
        expect(post).toHaveBeenCalledWith('/agency/payments/pay-later/orders/ord1/approve', { reference: 'PC-1' }, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: /^Declined/ }));
        expect(post).toHaveBeenCalledWith('/agency/payments/pay-later/orders/ord1/decline', {}, expect.anything());
    });
});
