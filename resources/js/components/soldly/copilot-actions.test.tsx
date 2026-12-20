import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { ActionConfirm } from './copilot';

const { copilot } = vi.hoisted(() => ({ copilot: vi.fn() }));
vi.mock('@/lib/copilot', () => ({ copilot, reportOutcome: vi.fn() }));
vi.mock('@/lib/ask-name', () => ({ useAskName: () => 'Ask Soldly' }));
vi.mock('@inertiajs/react', () => ({ Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, router: { reload: vi.fn() } }));

describe('Ask Soldly confirm card (Sprint 50.10)', () => {
    beforeEach(() => vi.clearAllMocks());

    it('changes nothing until Do it, and asks which one when two match', async () => {
        copilot.mockResolvedValue({ done: 'Jack Taylor is now in Appraised.', href: '/agent/pipeline?deal=3' });
        const done = vi.fn();
        render(
            <ActionConfirm
                area="agent"
                card={{
                    kind: 'move',
                    summary: 'Move Jack Taylor to Appraised.',
                    choices: [
                        { id: 3, label: 'Jack Taylor, 12 Wren St' },
                        { id: 4, label: 'Jack Taylor, 3 Bay Rd' },
                    ],
                    done: false,
                    request: 9,
                }}
                onDone={done}
                onCancel={vi.fn()}
            />,
        );
        expect(screen.getByText('Move Jack Taylor to Appraised.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Do it' })).toBeDisabled();
        fireEvent.click(screen.getByLabelText('Jack Taylor, 12 Wren St'));
        fireEvent.click(screen.getByRole('button', { name: 'Do it' }));
        expect(copilot).toHaveBeenCalledWith('agent', '/requests/9/confirm', { body: { choice: 3 } });
        await waitFor(() => expect(done).toHaveBeenCalledWith('Jack Taylor is now in Appraised.'));
    });

    it('shows a list straight away when nothing changes, like who is overdue', () => {
        render(
            <ActionConfirm
                area="agent"
                card={{
                    kind: 'overdue',
                    summary: '1 prospect due or overdue today.',
                    choices: [],
                    done: true,
                    results: [{ label: 'Late Lee', detail: 'Call, Mon 21 Dec', href: '/agent/pipeline?deal=5' }],
                    request: 9,
                }}
                onDone={vi.fn()}
                onCancel={vi.fn()}
            />,
        );
        expect(screen.getByRole('link', { name: 'Late Lee' })).toHaveAttribute('href', '/agent/pipeline?deal=5');
        expect(screen.queryByRole('button', { name: 'Do it' })).not.toBeInTheDocument();
    });
});
