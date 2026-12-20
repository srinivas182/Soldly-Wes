import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { ScrollBoard } from './scroll-board';

/** jsdom does no layout, so the board's sizes are set by hand. */
function size(el: HTMLElement, { scrollWidth, clientWidth, scrollLeft = 0 }: { scrollWidth: number; clientWidth: number; scrollLeft?: number }) {
    Object.defineProperty(el, 'scrollWidth', { configurable: true, value: scrollWidth });
    Object.defineProperty(el, 'clientWidth', { configurable: true, value: clientWidth });
    Object.defineProperty(el, 'scrollLeft', { configurable: true, writable: true, value: scrollLeft });
}

describe('ScrollBoard (Sprint 50.1)', () => {
    it('shows an arrow only on the side with more columns, and scrolls one column', () => {
        render(
            <ScrollBoard label="Pipeline board">
                <section>New lead</section>
            </ScrollBoard>,
        );
        const board = screen.getByRole('region', { name: 'Pipeline board' });
        const scrollBy = vi.fn();
        board.scrollBy = scrollBy as unknown as typeof board.scrollBy;
        expect(screen.queryByRole('button', { name: 'Show more columns' })).not.toBeInTheDocument();

        size(board, { scrollWidth: 2000, clientWidth: 1000 });
        act(() => fireEvent.scroll(board));
        fireEvent.click(screen.getByRole('button', { name: 'Show more columns' }));
        expect(scrollBy).toHaveBeenCalledWith({ left: 272, behavior: 'smooth' });
        expect(screen.queryByRole('button', { name: 'Show earlier columns' })).not.toBeInTheDocument();

        size(board, { scrollWidth: 2000, clientWidth: 1000, scrollLeft: 1000 });
        act(() => fireEvent.scroll(board));
        expect(screen.getByRole('button', { name: 'Show earlier columns' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Show more columns' })).not.toBeInTheDocument();

        fireEvent.keyDown(board, { key: 'ArrowLeft' });
        expect(scrollBy).toHaveBeenLastCalledWith({ left: -272, behavior: 'smooth' });
    });
});
