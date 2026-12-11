import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
let enabled = true;
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/seller/listings/abc/edit', props: { betaFeedback: enabled } }),
    useForm: (initial: Record<string, string>) => {
        const data = { ...initial };
        return {
            data,
            errors: {},
            processing: false,
            setData: (key: string, value: string) => (data[key] = value),
            transform: vi.fn(),
            post: (...args: unknown[]) => post(...args),
            reset: vi.fn(),
        };
    },
}));

import { FeedbackButton } from './feedback-button';

describe('FeedbackButton (Sprint 22.4)', () => {
    it('opens a form and sends it', () => {
        render(<FeedbackButton />);
        fireEvent.click(screen.getByRole('button', { name: 'Feedback' }));
        expect(screen.getByRole('radio', { name: 'Something is not working' })).toBeChecked();
        fireEvent.submit(screen.getByRole('button', { name: 'Send feedback' }).closest('form')!);
        expect(post).toHaveBeenCalledWith('/feedback', expect.objectContaining({ preserveScroll: true }));
    });

    it('is hidden unless the beta is on', () => {
        enabled = false;
        const { container } = render(<FeedbackButton />);
        expect(container).toBeEmptyDOMElement();
        enabled = true;
    });
});
