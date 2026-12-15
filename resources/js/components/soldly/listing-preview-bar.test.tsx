import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        useForm: <T extends object>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), post, processing: false, errors: {} };
        },
    };
});

import { ListingPreviewBar } from './listing-preview-bar';

const card = {
    id: 'abc',
    url: '/property/x',
    address: '12 Harbour St, Manly',
    suburb: 'Manly',
    price: 'Contact seller',
    photo: null,
    beds: 3,
    baths: 2,
    cars: 1,
    land: null,
} as never;

afterEach(() => vi.unstubAllGlobals());

describe('ListingPreviewBar', () => {
    it('shows the checks with Fix links and makes a private link for the vendor', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: true, json: async () => ({ url: 'https://x.test/preview/tok', expires: '22 Dec 2026', can_approve: true }) })),
        );
        render(
            <ListingPreviewBar
                preview={{
                    mode: 'studio',
                    back: '/agency/listings/abc/edit',
                    shareUrl: '/agency/listings/abc/preview-link',
                    card,
                    checks: [
                        { key: 'details', label: 'Required details', passed: true, detail: null },
                        { key: 'photos', label: 'Photos', passed: false, detail: 'Add at least 5 photos' },
                    ],
                    approval: null,
                    vendorCanApprove: true,
                    live: false,
                }}
            />,
        );
        expect(screen.getByText('1 thing to fix first')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Fix' })).toHaveAttribute('href', '/agency/listings/abc/edit');
        fireEvent.click(screen.getByRole('button', { name: /Send to the vendor to approve/ }));
        expect(await screen.findByText('https://x.test/preview/tok')).toBeInTheDocument();
        expect(screen.getByText(/The vendor can approve it from this link/)).toBeInTheDocument();
    });

    it('lets the vendor approve with their name', async () => {
        render(
            <ListingPreviewBar
                preview={{ mode: 'shared', card, canApprove: true, approved: null, approveUrl: '/preview/tok/approve', expires: '22 Dec 2026' }}
            />,
        );
        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Sunil' } });
        fireEvent.click(screen.getByLabelText(/approve it/));
        fireEvent.click(screen.getByRole('button', { name: 'Approve the listing' }));
        await waitFor(() => expect(post).toHaveBeenCalledWith('/preview/tok/approve', expect.anything()));
    });
});
