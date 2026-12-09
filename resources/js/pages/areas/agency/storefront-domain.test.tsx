import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/storefront/domain',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T,>(initial: T) => ({ data: initial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
    };
});

import StorefrontDomain from './storefront-domain';

const base = { soldlyAddress: 'harbour.stores.soldly.test', live: null, hosts: [], records: [], email: null, emailRecords: [] };

describe('storefront domain', () => {
    it('asks for a domain, then shows the records with plain-English problems', () => {
        const { rerender } = render(<StorefrontDomain allowed {...base} />);
        expect(screen.getByLabelText('Your domain')).toBeTruthy();
        rerender(
            <StorefrontDomain
                allowed
                {...base}
                hosts={[
                    {
                        host: 'www.harbourrealty.com.au',
                        kind: 'www',
                        status: 'waiting',
                        error: 'www.harbourrealty.com.au points to 192.0.2.55 (probably your old website).',
                        checked_at: null,
                    },
                ]}
                records={[{ type: 'CNAME', name: 'www', value: 'edge.soldly.test', why: 'Sends www to your storefront.' }]}
            />,
        );
        expect(screen.getByText(/probably your old website/)).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Copy edge.soldly.test' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Check now' })).toBeTruthy();
    });

    it('tells Starter agencies it is part of Pro', () => {
        render(<StorefrontDomain allowed={false} {...base} />);
        expect(screen.getByText(/part of the Pro and Network plans/)).toBeTruthy();
    });
});
