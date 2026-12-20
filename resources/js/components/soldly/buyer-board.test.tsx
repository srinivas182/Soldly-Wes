import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { BuyerBoard } from './buyer-board';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post } }));

const stages = { new: 'New', contacted: 'Contacted', inspected: 'Inspected', offer: 'Offer made', bought: 'Bought', lost: 'Lost' };
const row = (id: number, name: string, buyer_stage: string) => ({
    id,
    name,
    phone: '0412 555 019',
    listing: { id: 'x', address: '14 Pakington St' },
    agent: 'Sam',
    band: 'hot',
    next: 'Call today',
    buyer_stage,
});

describe('BuyerBoard (Sprint 50.5)', () => {
    it('shows buyers by stage, counts the lost ones and moves a card with Move', () => {
        render(
            <BuyerBoard
                base="/agent/buyer-leads"
                rows={[row(1, 'Chloe Martin', 'inspected'), row(2, 'Ben Lost', 'lost')]}
                stages={stages}
                showAgent
            />,
        );
        const inspected = screen.getByRole('region', { name: 'Inspected' });
        expect(within(inspected).getByText('Chloe Martin')).toBeInTheDocument();
        expect(screen.queryByRole('region', { name: 'Lost' })).not.toBeInTheDocument();
        expect(screen.getByText('1 buyer marked lost (shown in the list).')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Move Chloe Martin' }));
        fireEvent.click(screen.getByRole('menuitem', { name: 'Offer made' }));
        expect(post).toHaveBeenCalledWith('/agent/buyer-leads/1/stage', { stage: 'offer' }, { preserveScroll: true, preserveState: true });
    });
});
