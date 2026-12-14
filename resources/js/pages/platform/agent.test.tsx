import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const posts: unknown[][] = [];
vi.mock('@inertiajs/react', async (orig) => {
    const React = await import('react');
    return {
        ...(await orig<typeof import('@inertiajs/react')>()),
        usePage: () => ({
            props: { auth: { user: null }, siteTheme: null, siteMenu: null, brand: { name: 'SoldSolo', houseUrl: '', mainPages: ['agents'] } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                errors: {},
                processing: false,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (url: string) => posts.push([url, data]),
            };
        },
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    };
});
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

import Agent from './agent';

const agent = {
    id: 7,
    url: '/agent/7-sam-lee',
    name: 'Sam Lee',
    title: 'Sales agent',
    photo: null,
    agency: 'Harbour Realty',
    agency_url: '/agencies/harbour',
    licence_checked: true,
    areas: ['Manly'],
    for_sale: 2,
    sold: 5,
    rating: null,
    reviews: 0,
    bio: null,
    tagline: null,
    licence: null,
};
const base = { available: true, lines: null, note: null, codeSentBy: null, consent: 'Share my details with this agent.' } as const;

describe('Agent profile: services and fees (Sprint 35.6)', () => {
    it('asks for details and a mobile before showing anything, and sends them only to this agent', () => {
        render(<Agent agent={agent} homes={[]} services={base} />);
        expect(screen.getByRole('heading', { name: 'See Sam Lee’s services and fees' })).toBeInTheDocument();
        expect(screen.queryByText('2.2% incl. GST')).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Mobile'), { target: { value: '0412 345 678' } });
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(screen.getByRole('button', { name: 'Send me a code' }));
        expect(posts.at(-1)).toEqual(['/agent/7-sam-lee/services/code', expect.objectContaining({ phone: '0412 345 678', consent: true })]);
    });

    it('asks for the code once sent, saying where it went', () => {
        render(<Agent agent={agent} homes={[]} services={{ ...base, codeSentBy: 'email' }} />);
        expect(screen.getByText(/We emailed you a 6-digit code/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Code'), { target: { value: '123456' } });
        fireEvent.click(screen.getByRole('button', { name: 'Show the services' }));
        expect(posts.at(-1)).toEqual(['/agent/7-sam-lee/services/verify', { code: '123456' }]);
    });

    it('shows the services once verified', () => {
        render(
            <Agent
                agent={agent}
                homes={[]}
                services={{
                    ...base,
                    lines: [{ name: 'Full service', price: '2.2% incl. GST', includes: ['Photos', 'Open homes'] }],
                    note: 'Marketing paid upfront.',
                }}
            />,
        );
        expect(screen.getByText('2.2% incl. GST')).toBeInTheDocument();
        expect(screen.getByText('Open homes')).toBeInTheDocument();
        expect(screen.getByText('Marketing paid upfront.')).toBeInTheDocument();
    });

    it('shows nothing when the agent has not added services', () => {
        render(<Agent agent={agent} homes={[]} services={{ ...base, available: false }} />);
        expect(screen.queryByText(/services and fees/)).not.toBeInTheDocument();
    });
});
