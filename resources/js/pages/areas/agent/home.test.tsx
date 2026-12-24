import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/copilot', () => ({ MorningBriefCard: () => null, NotesCapture: () => null }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { auth: { user: { name: 'Sam Doyle' } }, flash: {}, errors: {} } }),
}));

import AgentHome from './home';

describe('Agent My day (Sprint 61.1)', () => {
    it('groups the day under plain headings, most urgent first', () => {
        render(<AgentHome inspections={[]} />);
        const headings = screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent);
        expect(headings.indexOf('Needs you now')).toBeGreaterThan(-1);
        expect(headings.indexOf('Today')).toBeGreaterThan(headings.indexOf('Needs you now'));
        expect(screen.getByRole('heading', { name: 'Good day, Sam' })).toBeInTheDocument();
    });
});
