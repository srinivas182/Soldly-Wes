import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn() },
    usePage: () => ({ url: '/admin/moves', props: { auth: { user: { name: 'Admin', email: 'a@example.com' } }, areas: [], errors: {}, flash: {} } }),
}));

import Moves, { type MoveRow } from './moves';

const row: MoveRow = {
    agency: { id: 1, name: 'Real Estate Geelong' },
    source: 'MRI Vault CRM (VaultRE)',
    status: 'moving',
    ends_on: '2026-12-19',
    days_left: 2,
    steps: { source: true, team: true, listings: true, contacts: false, live: false, switch: false },
    done: 3,
    total: 6,
    counts: { members: 5, invited: 0, waiting: 12, live: 0, history: 40, contacts: 0 },
    held: 1,
    updated_at: '2026-12-17T00:00:00Z',
};

describe('Agency moves', () => {
    it('lists each move with days left and what is still to do', () => {
        render(
            <Moves
                moves={[row]}
                labels={{
                    source: 'where from',
                    team: 'the team',
                    listings: 'listings',
                    contacts: 'contacts',
                    live: 'going live',
                    switch: 'the switch-over checklist',
                }}
            />,
        );
        expect(screen.getByText('Real Estate Geelong')).toBeInTheDocument();
        expect(screen.getByText('2 days left')).toBeInTheDocument();
        expect(screen.getByText(/To do: contacts, going live, the switch-over checklist/)).toBeInTheDocument();
        expect(screen.getByText('1 held at go live')).toBeInTheDocument();
    });

    it('says when nobody is moving', () => {
        render(<Moves moves={[]} labels={{ source: '', team: '', listings: '', contacts: '', live: '', switch: '' }} />);
        expect(screen.getByText('No agency has started a move yet.')).toBeInTheDocument();
    });
});
