import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Agents from './agents';

vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    router: { get: vi.fn() },
    usePage: () => ({
        props: { auth: { user: null }, siteTheme: null, siteMenu: null, brand: { name: 'SoldSolo', houseUrl: '', mainPages: ['agents'] } },
    }),
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

const agent = (id: number, name: string) => ({
    id,
    url: `/agent/${id}-x`,
    name,
    title: 'Sales agent',
    photo: null,
    agency: 'Harbour Realty',
    agency_url: '/agencies/harbour',
    licence_checked: true,
    areas: ['Manly'],
    for_sale: 2,
    sold: 5,
    rating: 4.8,
    reviews: 12,
});

const props = { filters: { place: 'Manly', name: '' }, agents: [agent(1, 'Sam'), agent(2, 'Aisha'), agent(3, 'Ben'), agent(4, 'Tom')], maxPicks: 3 };

describe('Find an agent', () => {
    it('shows each agent’s badge, numbers and reviews', () => {
        render(<Agents {...props} />);
        expect(screen.getAllByText('SoldSolo agent')).toHaveLength(4);
        expect(screen.getAllByText('Covers Manly')).toHaveLength(4);
        expect(screen.getByText('4 agents covering Manly')).toBeInTheDocument();
    });

    it('lets the owner pick up to three and then ask them all', () => {
        render(<Agents {...props} />);
        fireEvent.click(screen.getByLabelText('Ask Sam for an appraisal'));
        fireEvent.click(screen.getByLabelText('Ask Aisha for an appraisal'));
        fireEvent.click(screen.getByLabelText('Ask Ben for an appraisal'));
        expect(screen.getByLabelText('Ask Tom for an appraisal')).toBeDisabled();
        expect(screen.getByText(/3 of 3 agents picked/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Ask for 3 appraisals' })).toHaveAttribute('href', '/appraisal?agents=1,2,3');

        fireEvent.click(screen.getByLabelText('Ask Aisha for an appraisal'));
        expect(screen.getByLabelText('Ask Tom for an appraisal')).not.toBeDisabled();
    });

    it('says when nobody covers the place yet', () => {
        render(<Agents {...props} agents={[]} />);
        expect(screen.getByText('No agents cover Manly yet. Try a nearby suburb or postcode.')).toBeInTheDocument();
    });
});
