import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/api',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T, value: unknown) => setState((d) => ({ ...d, [key]: value })),
                post: (...a: unknown[]) => post(...a, data),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import ApiPartners from './api-partners';

const events = ['listing.published', 'listing.sold'];
const scopes = {
    'listings:read': 'Read listings as buyers see them',
    'listings:changes': 'Read the change feed',
    'listings:sold': 'See sold prices',
};

describe('Partners and API', () => {
    it('shows a new secret once with its client ID', () => {
        render(
            <ApiPartners
                clients={[]}
                scopes={scopes}
                events={events}
                newWebhookSecret={null}
                tokenUrl="https://soldly.test/api/v1/oauth/token"
                docsUrl="/developers"
                newSecret={{ client_id: 'cl_abc', secret: 'sk_secret', name: 'Coastal Homes' }}
            />,
        );
        expect(screen.getByRole('alert')).toHaveTextContent('sk_secret');
        expect(screen.getByRole('alert')).toHaveTextContent('We won’t show it again');
    });

    it('adds a partner with the chosen permissions', () => {
        render(
            <ApiPartners clients={[]} scopes={scopes} events={events} newWebhookSecret={null} tokenUrl="/t" docsUrl="/developers" newSecret={null} />,
        );
        fireEvent.change(screen.getByLabelText('Partner name'), { target: { value: 'Coastal Homes' } });
        fireEvent.click(screen.getByLabelText('See sold prices'));
        fireEvent.click(screen.getByLabelText('Read the change feed'));
        fireEvent.submit(screen.getByRole('button', { name: 'Add partner' }));
        expect(post).toHaveBeenCalledWith('/agency/api', expect.anything(), { name: 'Coastal Homes', scopes: ['listings:read', 'listings:sold'] });
    });

    it('lists partners with their calls and switches one off', () => {
        render(
            <ApiPartners
                clients={[
                    {
                        id: 7,
                        name: 'Coastal Homes',
                        client_id: 'cl_abc',
                        scopes: ['listings:read'],
                        active: true,
                        last_used_at: null,
                        calls: [{ method: 'GET', path: '/api/v1/listings', status: 200, duration_ms: 12, at: '2026-12-09T01:00:00Z' }],
                        webhooks: [],
                    },
                ]}
                scopes={scopes}
                events={events}
                newWebhookSecret={null}
                tokenUrl="/t"
                docsUrl="/developers"
                newSecret={null}
            />,
        );
        expect(screen.getByText('Recent calls (1)')).toBeInTheDocument();
        expect(screen.getAllByText('Read listings as buyers see them')).toHaveLength(2);
        fireEvent.click(screen.getByRole('button', { name: 'Switch off' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/api/7/toggle', {}, { preserveScroll: true });
    });

    it('shows webhooks with failed deliveries that can be sent again', () => {
        render(
            <ApiPartners
                clients={[
                    {
                        id: 7,
                        name: 'socialrealestate.ai',
                        client_id: 'cl_abc',
                        scopes: ['listings:read', 'webhooks'],
                        active: true,
                        last_used_at: null,
                        calls: [],
                        webhooks: [
                            {
                                id: 3,
                                url: 'https://hooks.example.com/soldly',
                                events: ['listing.published'],
                                status: 'paused',
                                failing_since: '2026-12-01T00:00:00Z',
                                last_success_at: null,
                                deliveries: [
                                    {
                                        id: 9,
                                        type: 'listing.published',
                                        status: 'gave_up',
                                        attempts: 7,
                                        response_status: 500,
                                        error: 'The partner answered 500.',
                                        at: '2026-12-01T00:00:00Z',
                                    },
                                ],
                            },
                        ],
                    },
                ]}
                scopes={scopes}
                events={events}
                newWebhookSecret={{ url: 'https://hooks.example.com/soldly', secret: 'whsec_abc' }}
                tokenUrl="/t"
                docsUrl="/developers"
                newSecret={null}
            />,
        );
        expect(screen.getByText('Paused after 3 days of failures')).toBeInTheDocument();
        expect(screen.getByRole('alert')).toHaveTextContent('whsec_abc');
        fireEvent.click(screen.getByRole('button', { name: 'Send again' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/webhook-deliveries/9/replay', {}, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Switch on' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/webhooks/3/toggle', {}, { preserveScroll: true });
    });
});
