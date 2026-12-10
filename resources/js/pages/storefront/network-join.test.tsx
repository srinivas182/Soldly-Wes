import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const page = {
    props: {
        auth: { user: null },
        flash: { status: null as string | null },
        turnstileSiteKey: null,
        storefront: {
            id: 2,
            name: 'Harbour Network',
            tagline: null,
            logo_url: null,
            primary_color: '#1F5C4A',
            is_house: false,
            agency_name: 'Harbour Network',
        },
    },
};

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    usePage: () => page,
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setAll] = useState(initial);

        return {
            data,
            errors: {},
            processing: false,
            setData: (key: string | ((d: Record<string, unknown>) => Record<string, unknown>), value?: unknown) =>
                setAll((d) => (typeof key === 'function' ? key(d) : { ...d, [key]: value })),
            post: (url: string) => post(url, data),
            reset: vi.fn(),
        };
    },
}));

import NetworkJoin, { monthlyFee } from './network-join';

const states = [
    {
        code: 'NSW',
        name: 'New South Wales',
        own: ['Class 1 licence', 'Class 2 licence'],
        registered: 'Assistant agent (certificate of registration)',
    },
    { code: 'QLD', name: 'Queensland', own: ['Real estate agent licence'], registered: 'Real estate salesperson registration' },
];

describe('Join our network', () => {
    it('shows fees plainly', () => {
        expect(monthlyFee(9900)).toBe('$99 a month');
        expect(monthlyFee(4950)).toBe('$49.50 a month');
        expect(monthlyFee(0)).toBe('No monthly fee');
    });

    it('lists membership types and offers licence types for the chosen state', () => {
        render(
            <NetworkJoin
                network={{ name: 'Harbour Network', intro: null }}
                types={[
                    { id: 1, name: 'Member', description: 'Full membership', monthly_fee_cents: 9900, trial_days: 14, can_list: true },
                    { id: 2, name: 'Associate', description: null, monthly_fee_cents: 0, trial_days: 0, can_list: false },
                ]}
                states={states}
                licensed_states={['NSW']}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Join Harbour Network' })).toBeInTheDocument();
        expect(screen.getByText('First 14 days free')).toBeInTheDocument();
        expect(screen.getByText(/For referrals only/)).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('State you work in'), { target: { value: 'QLD' } });
        expect(screen.getByRole('option', { name: 'Real estate agent licence' })).toBeInTheDocument();
        expect(screen.getByLabelText(/registered to work under a licensed agent/)).toBeDisabled(); // no QLD licensee in charge
        expect(screen.getByText(/can’t take registered agents in Queensland/)).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('State you work in'), { target: { value: 'NSW' } });
        fireEvent.click(screen.getByLabelText(/registered to work under a licensed agent/));
        expect(screen.getByText(/You’ll be the network’s employee/)).toBeInTheDocument();
        expect(screen.queryByLabelText('Agency you also work with (optional)')).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Send application' }));
        expect(post).toHaveBeenCalledWith(
            '/join-our-network',
            expect.objectContaining({ state: 'NSW', licence_basis: 'registered', licence_kind: 'Assistant agent (certificate of registration)' }),
        );
    });
});
