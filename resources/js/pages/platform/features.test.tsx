import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => ({ props: { auth: { user: null }, flash: { status: null }, brand: { name: 'SoldSolo' } } }),
}));

import Features, { JOURNEY, roadPath } from './features';

const areas = {
    agencies: {
        title: 'For agencies',
        intro: 'Run a private-sale service.',
        groups: [{ name: 'Service', items: [{ title: 'Packages paid to you', body: 'Sellers pay you.', sprint: '4', top: true }] }],
    },
};

describe('Why SoldSolo (Sprint 52.3)', () => {
    it('opens with the agency journey in nine stops', () => {
        render(<Features areas={areas} count={1} />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('From day one to sold, all in one place.');
        const journey = screen.getByRole('list', { name: /journey/ });
        expect(within(journey).getAllByRole('listitem')).toHaveLength(9);
        expect(JOURNEY[0]).toEqual(['Set up', 'Choose your plan, design, team and seller packages.']);
        expect(JOURNEY.map(([t]) => t)).toContain('Switch or start fresh');
        expect(
            roadPath([
                [0, 0],
                [10, 10],
                [20, 0],
            ]),
        ).toMatch(/^M 0 0 C .+ 20 0$/);
    });

    it('gives every module its challenge, the SoldSolo way and an anchor the home page links to', () => {
        const { container } = render(<Features areas={areas} count={1} />);
        for (const key of ['packages', 'listings', 'buyers', 'pipeline', 'websites', 'marketing', 'ai', 'team', 'move']) {
            expect(container.querySelector(`section#${key}`)).not.toBeNull();
        }
        expect(screen.getAllByText('The challenge')).toHaveLength(9);
        expect(screen.getAllByText('The SoldSolo way')).toHaveLength(9);
        expect(screen.getByRole('heading', { name: 'Set up a package for every seller.' })).toBeInTheDocument();
        expect(screen.getByText('Example packages')).toBeInTheDocument();
        expect(screen.getByText('Go it alone')).toBeInTheDocument();
        expect(screen.getByText('Your packages. Your inclusions. Your prices.')).toBeInTheDocument();
        expect(screen.getByText('Use your own domain on Pro and Network.')).toBeInTheDocument();
        expect(screen.getByText(/On your website, it answers buyers’ questions and books appraisals, day and night./)).toBeInTheDocument();
        // Section labels no longer carry step numbers that clash with the journey.
        expect(screen.getByText('Sales packages for every seller').closest('p')?.textContent).toBe('Sales packages for every seller');
    });

    it('opens at the section named in the address, such as #listings from the home page', async () => {
        window.history.replaceState(null, '', '/features#listings');
        const scroll = vi.fn();
        Element.prototype.scrollIntoView = scroll;
        render(<Features areas={areas} count={1} />);
        await new Promise((r) => setTimeout(r, 450));
        expect(scroll).toHaveBeenCalled();
        expect(scroll.mock.contexts[0]).toHaveProperty('id', 'listings');
        window.history.replaceState(null, '', '/features');
    });

    it('still lists every feature in detail', () => {
        render(<Features areas={areas} count={1} />);
        expect(screen.getByRole('heading', { name: 'Every feature, in detail' })).toBeInTheDocument();
        expect(screen.getByText(/Packages paid to you/)).toBeInTheDocument();
    });
});
