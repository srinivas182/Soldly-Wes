import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import AiCredits from './ai-credits';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post }, usePage: () => ({ props: { errors: {}, flash: { status: null } } }) }));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));
vi.mock('@/lib/ask-name', () => ({ useAskName: () => 'Ask Soldly' }));

const props = {
    summary: { included: 300, used: 0, included_left: 300, bought: 0, left: 300, percent_used: 0 },
    bySource: [],
    byPerson: [],
    pack: { credits: 500, price_cents: 4900, gst_cents: 490 },
    topups: [],
    outcomes: { used: 0, edited: 0, discarded: 0 },
    copilotOn: true,
};

describe('AI credits top-up (CRED-02)', () => {
    beforeEach(() => post.mockClear());

    it('asks before buying and buys once', () => {
        render(<AiCredits {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Add 500 credits' }));
        expect(post).not.toHaveBeenCalled();
        expect(screen.getByText(/Add 500 credits for \$53\.90 including GST\? It goes on your next invoice\./)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Yes, add 500 credits' }));
        expect(post).toHaveBeenCalledTimes(1);
        expect(screen.getByRole('button', { name: 'Adding…' })).toBeDisabled();
    });

    it('can be cancelled', () => {
        render(<AiCredits {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Add 500 credits' }));
        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        expect(screen.getByRole('button', { name: 'Add 500 credits' })).toBeInTheDocument();
        expect(post).not.toHaveBeenCalled();
    });
});
