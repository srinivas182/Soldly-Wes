import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const get = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => post(...a), get: (...a: unknown[]) => get(...a) },
        usePage: () => ({
            url: '/agency/marketing/library',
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

import LibraryPage, { type LibraryTemplate, price } from './library';

const base: LibraryTemplate = {
    id: 1,
    kind: 'brochure',
    kind_label: 'Brochure (A4)',
    name: 'Coastal',
    description: 'Light and open.',
    style: 'SoldSolo library',
    by: 'SoldSolo',
    price_cents: 0,
    installed: false,
    rating: null,
    ratings: 0,
    installs: 0,
    my_rating: null,
    new: true,
};

describe('template library', () => {
    it('adds free templates, buys paid ones, previews and filters', () => {
        render(
            <LibraryPage
                templates={[
                    base,
                    { ...base, id: 2, name: 'Linen', by: 'Dee Studio', price_cents: 4900 },
                    { ...base, id: 3, name: 'Owned', installed: true, my_rating: 4 },
                ]}
                filters={{ kind: '', style: '', price: '', new: false }}
                kinds={[{ key: 'brochure', label: 'Brochure (A4)' }]}
                styles={['SoldSolo library']}
                hasListing
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Add Coastal' }));
        expect(post).toHaveBeenCalledWith('/agency/marketing/library/1/add', {}, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: /Buy for \$49/ }));
        expect(post).toHaveBeenCalledWith('/agency/marketing/library/2/buy');
        expect(screen.getAllByRole('button', { name: /stars?$/ }).length).toBe(5);
        fireEvent.click(screen.getByRole('button', { name: 'Preview Linen' }));
        expect((screen.getByTitle('Preview of Linen') as HTMLIFrameElement).src).toContain('/agency/marketing/templates/2/preview');
        fireEvent.click(screen.getByLabelText('New this month'));
        expect(get).toHaveBeenCalledWith('/agency/marketing/library', { new: true }, expect.anything());
    });

    it('shows prices plainly', () => {
        expect(price(0)).toBe('Free');
        expect(price(4900)).toBe('$49');
        expect(price(4950)).toBe('$49.50');
    });
});
