import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { DealPanel, type Panel } from './deal-panel';

const { post, put, formPost, formPut } = vi.hoisted(() => ({ post: vi.fn(), put: vi.fn(), formPost: vi.fn(), formPut: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');
    return {
        Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: { post, put },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, set] = useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => set((d) => ({ ...d, [k]: v })),
                post: formPost,
                put: formPut,
                processing: false,
                reset: vi.fn(),
            };
        },
    };
});

const panel: Panel = {
    deal: {
        id: 7,
        name: 'Kim Park',
        email: 'kim@park.test',
        phone: '0412 555 222',
        address: '12 Wren Street',
        stage: 'new',
        stage_label: 'New lead',
        expected_price: 980000,
        commission_percent: '2.20',
        next_action: 'Call to book an appraisal',
        next_action_at: '2027-01-05T10:00',
        agent: 'Sam Reid',
        source: 'Website',
        message: null,
    },
    timeline: [
        { kind: 'Call', body: 'Spoke to Kim', by: 'Sam Reid', at: '20 Dec, 6:24pm' },
        { kind: 'Enquiry', body: 'Thinking of selling in March', by: 'Kim Park', at: '20 Dec, 6:20pm' },
    ],
    conversation: 31,
};
const stages = { new: 'New lead', appraised: 'Appraised', lost: 'Lost' };

describe('DealPanel (Sprint 50.3)', () => {
    beforeEach(() => vi.clearAllMocks());

    it('shows the prospect, one-tap actions and the timeline, and closes with Escape', () => {
        const onClose = vi.fn();
        render(<DealPanel panel={panel} area="agent" stages={stages} onClose={onClose} />);
        expect(screen.getByRole('dialog', { name: 'Kim Park' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Call/ })).toHaveAttribute('href', 'tel:0412555222');
        expect(screen.getByRole('link', { name: /Messages/ })).toHaveAttribute('href', '/agent/inbox/31');
        const items = screen.getAllByRole('listitem');
        expect(items[0]).toHaveTextContent('Spoke to Kim');
        expect(items[1]).toHaveTextContent('Thinking of selling in March');
        fireEvent.keyDown(window, { key: 'Escape' });
        expect(onClose).toHaveBeenCalled();
    });

    it('moves the stage, saves the next step and adds a call to the timeline without leaving the board', () => {
        render(<DealPanel panel={panel} area="agent" stages={stages} onClose={vi.fn()} />);
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'appraised' } });
        expect(post).toHaveBeenCalledWith('/agent/pipeline/7/stage', { stage: 'appraised' }, { preserveScroll: true, preserveState: true });

        fireEvent.click(screen.getByRole('button', { name: 'Save next step' }));
        expect(formPut).toHaveBeenCalledWith('/agent/pipeline/7/next-step', { preserveScroll: true, preserveState: true });

        fireEvent.click(screen.getByRole('button', { name: 'Call' }));
        expect(screen.getByRole('button', { name: 'Call' })).toHaveAttribute('aria-pressed', 'true');
        fireEvent.change(screen.getByLabelText('Details'), { target: { value: 'Left a message' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(formPost).toHaveBeenCalledWith('/agent/pipeline/7/activities', expect.objectContaining({ preserveScroll: true }));
    });

    it('offers the suggested next step to accept in one press (Sprint 50.6)', () => {
        render(
            <DealPanel
                panel={{ ...panel, suggested: { text: 'Create and send the proposal', at: '2027-01-07T09:00', when: 'Thu 7 Jan, 9:00am' } }}
                area="agent"
                stages={stages}
                onClose={vi.fn()}
            />,
        );
        expect(screen.getByText(/Create and send the proposal, Thu 7 Jan, 9:00am/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Use this' }));
        expect(put).toHaveBeenCalledWith(
            '/agent/pipeline/7/next-step',
            { next_action: 'Create and send the proposal', next_action_at: '2027-01-07T09:00' },
            { preserveScroll: true, preserveState: true },
        );
    });
});
