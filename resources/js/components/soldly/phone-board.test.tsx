import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { CallOutcome } from './call-outcome';
import { PhoneBoard } from './phone-board';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post } }));

const stages = { new: 'New lead', appraised: 'Appraised', listed: 'Listed' };
const open = ['new', 'appraised', 'listed'];
const deal = {
    id: 7,
    name: 'Kim Park',
    address: '12 Wren St',
    stage: 'appraised',
    phone: '0412 555 222',
    next_action: 'Send the proposal',
    next_action_at: 'Mon 21 Dec',
    overdue: false,
};

describe('On a phone (Sprint 50.8)', () => {
    beforeEach(() => vi.clearAllMocks());

    it('shows one stage at a time and moves a card with the arrows, with Undo', () => {
        render(<PhoneBoard area="agent" deals={[deal]} stages={stages} open={open} onOpen={vi.fn()} />);
        expect(screen.getByRole('tab', { name: /Appraised/ })).toHaveAttribute('aria-selected', 'true');
        const panel = screen.getByRole('tabpanel', { name: 'Appraised' });
        expect(within(panel).getByRole('link', { name: /Call/ })).toHaveAttribute('href', 'tel:0412555222');

        fireEvent.click(screen.getByRole('button', { name: 'Move Kim Park on to Listed' }));
        expect(post).toHaveBeenCalledWith('/agent/pipeline/7/stage', { stage: 'listed' }, { preserveScroll: true, preserveState: true });
        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        expect(post).toHaveBeenLastCalledWith('/agent/pipeline/7/stage', { stage: 'appraised' }, { preserveScroll: true, preserveState: true });
    });

    it('moves a card on when it is swiped left', () => {
        render(<PhoneBoard area="agent" deals={[deal]} stages={stages} open={open} onOpen={vi.fn()} />);
        const card = screen.getByText('Kim Park').closest('li') as HTMLElement;
        fireEvent.touchStart(card, { touches: [{ clientX: 300, clientY: 100 }] });
        fireEvent.touchMove(card, { touches: [{ clientX: 180, clientY: 105 }] });
        fireEvent.touchEnd(card);
        expect(post).toHaveBeenCalledWith('/agent/pipeline/7/stage', { stage: 'listed' }, { preserveScroll: true, preserveState: true });
    });

    it('logs how a call went in one tap', () => {
        const done = vi.fn();
        render(<CallOutcome base="/agent/pipeline/7" name="Kim Park" onDone={done} />);
        fireEvent.click(screen.getByRole('button', { name: 'No answer' }));
        expect(post).toHaveBeenCalledWith(
            '/agent/pipeline/7/call-outcome',
            { outcome: 'no_answer' },
            expect.objectContaining({ preserveScroll: true }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Not now' }));
        expect(done).toHaveBeenCalled();
    });
});
