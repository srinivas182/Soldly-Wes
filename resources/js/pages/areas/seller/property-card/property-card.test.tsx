import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
    router: { post: (...a: unknown[]) => post(...a), patch: vi.fn(), delete: vi.fn() },
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        transform: vi.fn(),
        processing: false,
        errors: {},
    }),
    usePage: () => ({
        url: '/seller/property-card',
        props: { auth: { user: { name: 'Lucy', email: 'l@example.com' } }, areas: [], errors: {}, flash: {}, features: { property_card: true } },
    }),
}));

import PropertyCardIndex from './index';
import PropertyCardShow from './show';

const types = { residential: { house: 'House', villa: 'Villa' }, commercial: { office: 'Office' } };
const card = {
    id: '01abcdefghjkmnpqrstvwxyz00',
    address: '21 Jacaranda Avenue, Bayview QLD 4564',
    short: '21 Jacaranda Avenue, Bayview',
    category: 'residential',
    property_type: 'house',
    type_label: 'House',
    unit_number: null,
    street_number: '21',
    street_name: 'Jacaranda Avenue',
    suburb: 'Bayview',
    state: 'QLD',
    postcode: '4564',
    beds: 4,
    baths: 2,
    cars: 2,
    land_m2: 612,
    house_m2: null,
    front: null,
    photos: 0,
    from_listing: true,
};

describe('Property Card (Sprint 72.1)', () => {
    it('starts from the seller listing with nothing typed again', () => {
        render(<PropertyCardIndex cards={[]} listings={[{ id: 'l1', address: '21 Jacaranda Avenue, Bayview' }]} types={types} />);
        expect(screen.getByRole('button', { name: /21 Jacaranda Avenue, Bayview/ })).toBeInTheDocument();
        expect(screen.getByText(/Only you can open your cards/)).toBeInTheDocument();
    });

    it('shows the ring, the next step and every room, with nothing else on the page', () => {
        render(
            <PropertyCardShow
                card={card}
                rooms={[
                    { id: 1, kind: 'Kitchen', name: null, label: 'Kitchen', area: 22.7, photo: null, missing: ['photo', 'floor'] },
                    { id: 2, kind: 'Bedroom', name: "Kids' room", label: "Kids' room", area: null, photo: null, missing: ['photo', 'size', 'floor'] },
                ]}
                progress={{
                    percent: 14,
                    done: 1,
                    of: 7,
                    next: { title: 'Add a photo of the front', hint: 'It shows at the top of your card', room_id: null },
                }}
                roomKinds={['Kitchen', 'Study']}
                types={types}
            />,
        );
        expect(screen.getByRole('img', { name: '14% done' })).toBeInTheDocument();
        expect(screen.getAllByText('Add a photo of the front').length).toBeGreaterThan(0);
        expect(screen.getByText('22.7 m²')).toBeInTheDocument();
        expect(screen.getByText("Kids' room")).toBeInTheDocument();
        expect(screen.getByText('1 of 3')).toBeInTheDocument();
        expect(screen.getByText('Only you see this')).toBeInTheDocument();
        expect(screen.queryByText(/no leader/i)).not.toBeInTheDocument();
    });

    it('adds a room', () => {
        post.mockClear();
        render(
            <PropertyCardShow
                card={card}
                rooms={[]}
                progress={{ percent: 0, done: 0, of: 1, next: null }}
                roomKinds={['Kitchen', 'Study']}
                types={types}
            />,
        );
        fireEvent.change(screen.getByLabelText('Add a room'), { target: { value: 'Study' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(post).toHaveBeenCalledWith(`/seller/property-card/${card.id}/rooms`, { kind: 'Study' }, expect.anything());
    });

    it('downloads the PDF with or without prices (Sprint 72.6)', () => {
        render(
            <PropertyCardShow card={card} rooms={[]} progress={{ percent: 0, done: 0, of: 1, next: null }} roomKinds={['Kitchen']} types={types} />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Take it as a PDF/ }));
        expect(screen.getByRole('link', { name: /Download the PDF/ })).toHaveAttribute('href', `/seller/property-card/${card.id}/pdf?prices=1`);
        fireEvent.click(screen.getByRole('switch', { name: 'Prices and serial numbers' }));
        expect(screen.getByRole('link', { name: /Download the PDF/ })).toHaveAttribute('href', `/seller/property-card/${card.id}/pdf?prices=0`);
        expect(screen.getByText(/It is not a valuation/)).toBeInTheDocument();
    });
});
