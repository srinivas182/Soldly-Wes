import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', async () => {
    const react = await import('react');
    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => post(...a), put: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, set] = react.useState(initial);
            return {
                data,
                setData: (k: string | ((d: T) => T), v?: unknown) => set((d) => (typeof k === 'function' ? k(d) : { ...d, [k]: v })),
                post: (url: string) => post(url, data),
                put: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import { AgentPropertyCard, splitStreet } from './agent-start';
import { AgentBanner } from './holder';

const info = {
    card: null,
    start: {
        name: 'Olive Owner',
        email: 'olive@owner.test',
        address: '3/12 Gull Street, Seaview',
        suburb: 'Seaview',
        state: 'QLD',
        postcode: '4561',
        commercial: false,
    },
    types: { residential: { house: 'House', unit: 'Unit' }, commercial: { office: 'Offices' } },
};

describe('An agent starts a Property Card (Sprint 72.8)', () => {
    it('reads the street from the prospect address', () => {
        expect(splitStreet('12 Gull Street, Seaview')).toEqual({ unit_number: '', street_number: '12', street_name: 'Gull Street' });
        expect(splitStreet('3/12 Gull Street')).toEqual({ unit_number: '3', street_number: '12', street_name: 'Gull Street' });
    });

    it("fills the form from the prospect and asks for the owner's yes", () => {
        render(<AgentPropertyCard area="agent" dealId={7} info={info} />);
        fireEvent.click(screen.getByRole('button', { name: 'Start a Property Card' }));
        expect(screen.getByDisplayValue('Olive Owner')).toBeInTheDocument();
        expect(screen.getByDisplayValue('Gull Street')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText(/The owner said yes/));
        fireEvent.click(screen.getByRole('button', { name: 'Start the card' }));
        expect(post).toHaveBeenCalledWith(
            '/agent/pipeline/7/property-card',
            expect.objectContaining({ unit_number: '3', street_number: '12', owner_said_yes: true, postcode: '4561' }),
        );
    });

    it('shows the agent whose card it is and sends it', () => {
        post.mockClear();
        render(
            <AgentBanner
                base="/seller/property-card/c1"
                holder={{ owner: 'Olive Owner', email: 'olive@owner.test', sent: null, until: null, area: 'agent', back: null }}
            />,
        );
        expect(screen.getByText(/You're filling this in for Olive Owner/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Send it to the owner/ }));
        expect(post).toHaveBeenCalledWith('/seller/property-card/c1/send', {}, expect.anything());
    });
});
