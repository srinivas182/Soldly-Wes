import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => post(...a) },
        usePage: () => ({ url: '/oauth/authorize', props: { auth: { user: { name: 'Pat' } }, errors: {}, flash: { status: null } } }),
    };
});

import Authorize, { type AuthorizeProps } from './authorize';

const props: AuthorizeProps = {
    problem: null,
    sandbox: false,
    app: { name: 'Partner Homes', description: 'Shows listings on partner sites.', website: 'https://partner.example.com' },
    developer: { name: 'Partner Pty Ltd', country: 'IN', overseas: true, abn: null, privacy_email: null },
    scopes: [
        { scope: 'listings:read', label: 'Read listings as buyers see them', personal: false },
        { scope: 'enquiries:read', label: 'Read enquiries', personal: true },
    ],
    agencies: [{ id: 4, name: 'Harbour Realty' }],
    query: { client_id: 'app_x' },
    termsUrl: '/partner-terms',
};

describe('Connect to SoldSolo', () => {
    it('shows who the developer is, warns about overseas partners and approves only what is ticked', () => {
        render(<Authorize {...props} />);
        expect(screen.getByRole('heading', { name: /Connect Partner Homes/ })).toBeInTheDocument();
        expect(screen.getByText(/outside Australia/)).toBeInTheDocument();
        expect(screen.getByText(/personal details/)).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText(/Read enquiries/));
        fireEvent.click(screen.getByRole('button', { name: 'Approve' }));
        expect(post).toHaveBeenCalledWith(
            '/oauth/authorize',
            { approve: true, query: { client_id: 'app_x' }, scopes: ['listings:read'], agency_id: 4 },
            expect.anything(),
        );
    });

    it('explains why an app can’t be connected', () => {
        render(<Authorize problem="This app is waiting for SoldSolo’s review before agencies can connect it." />);
        expect(screen.getByText(/waiting for SoldSolo’s review/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Approve' })).not.toBeInTheDocument();
    });
});
