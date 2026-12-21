import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { put: (...a: unknown[]) => put(...a), delete: vi.fn() },
    useForm: () => ({ data: {}, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, reset: vi.fn() }),
    usePage: () => ({ props: { flash: {} } }),
}));

import { AgentPlans, type Seat } from './team';

const seats: Seat[] = [
    { membership_id: 7, user_id: 2, name: 'Sam Reid', role: 'Agent', plan: 'pro', plan_name: 'Pro', paid_by: 'agency', status: null },
    { membership_id: 8, user_id: 3, name: 'Aisha Patel', role: 'Agent', plan: 'starter', plan_name: 'Starter', paid_by: 'agent', status: 'unpaid' },
];
const plans = [
    { slug: 'starter', name: 'Starter', price_cents: 9900 },
    { slug: 'pro', name: 'Pro', price_cents: 14900 },
];

describe('Agents’ plans and who pays (Sprint 51.5)', () => {
    it('lets the principal change a plan and who pays, and shows who still needs a card', () => {
        render(<AgentPlans seats={seats} plans={plans} interval="month" trial={false} canManage />);
        expect(screen.getAllByRole('option', { name: 'Pro, $149 a month' })).toHaveLength(2);
        expect(screen.getByText('Waiting for their card')).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('Plan for Sam Reid'), { target: { value: 'starter' } });
        expect(put).toHaveBeenCalledWith('/agency/team/members/7/plan', { plan: 'starter', paid_by: 'agency' }, { preserveScroll: true });
        fireEvent.change(screen.getByLabelText('Who pays for Sam Reid'), { target: { value: 'agent' } });
        expect(put).toHaveBeenLastCalledWith('/agency/team/members/7/plan', { plan: 'pro', paid_by: 'agent' }, { preserveScroll: true });
    });

    it('is read-only for others, and free during the trial', () => {
        render(<AgentPlans seats={seats} plans={plans} interval="month" trial canManage={false} />);
        expect(screen.queryByRole('combobox')).toBeNull();
        expect(screen.getByText('Free during your trial; card needed after')).toBeInTheDocument();
    });
});
