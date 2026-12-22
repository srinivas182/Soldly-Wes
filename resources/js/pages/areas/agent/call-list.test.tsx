import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/agent/call-list',
        props: { auth: { user: { name: 'Sam', email: 's@example.com' } }, areas: [], errors: {}, flash: {} },
    }),
}));

import CallList from './call-list';

describe('Who to call today', () => {
    it('lists people with their reasons and outcomes to log', () => {
        render(
            <CallList
                people={[
                    {
                        contact: { id: 9, name: 'Vic Visitor', mobile: '0400 000 002', mobile_e164: '+61400000002', email: null },
                        score: 85,
                        reasons: ['Came to the open home at 12 Bay St, not followed up'],
                    },
                ]}
                outcomes={{ answered: 'Spoke to them' }}
            />,
        );
        expect(screen.getByRole('link', { name: 'Vic Visitor' })).toHaveAttribute('href', '/agent/contacts/9');
        expect(screen.getByText('Came to the open home at 12 Bay St, not followed up')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call Vic Visitor' })).toHaveAttribute('href', 'tel:+61400000002');
    });

    it('says when there is nobody to call', () => {
        render(<CallList people={[]} outcomes={{}} />);
        expect(screen.getByText(/Nobody needs a call right now/)).toBeInTheDocument();
    });

    it('shows calls planned for later this week (Sprint 54.1)', () => {
        render(<CallList people={[]} outcomes={{}} upcoming={[{ contact_id: 4, name: 'Mia Ross', when: 'Friday 25 Dec', what: 'Call back' }]} />);
        expect(screen.getByText('Coming up this week')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Mia Ross' })).toHaveAttribute('href', '/agent/contacts/4');
        expect(screen.getByText('Friday 25 Dec')).toBeInTheDocument();
    });
});
