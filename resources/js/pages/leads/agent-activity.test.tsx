import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

import AgentActivity from './agent-activity';

describe('Agent activity (Sprint 47.2)', () => {
    it('lists each agent with what they bring in and the answered rate', () => {
        render(
            <AgentActivity
                days={30}
                ranges={[7, 30, 90, 365]}
                agents={[{ id: 1, name: 'Wes Agent', opens: 3, privates: 2, signed_in: 14, enquiries: 8, answered: 6, offers: 1, avg_score: 62 }]}
            />,
        );
        const row = screen.getByRole('row', { name: /Wes Agent/ });
        expect(row).toHaveTextContent('14');
        expect(row).toHaveTextContent('75%');
        expect(row).toHaveTextContent('62');
        expect(screen.getByRole('link', { name: 'Last 30 days' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('link', { name: 'Last year' })).toHaveAttribute('href', '/agency/agent-activity?days=365');
    });
});
