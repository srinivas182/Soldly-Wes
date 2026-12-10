import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
let user: { id: number } | null = null;

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        usePage: () => ({ props: { auth: { user } } }),
        useForm: (initial: Record<string, string>) => {
            const [data, setAll] = useState(initial);

            return {
                data,
                errors: {},
                processing: false,
                setData: (key: string, value: string) => setAll((d) => ({ ...d, [key]: value })),
                post: (url: string) => post(url, data),
            };
        },
    };
});

import { ReportButton } from './report-button';

describe('ReportButton', () => {
    beforeEach(() => {
        post.mockReset();
        user = null;
    });

    it('opens a short form and sends the reason, details and a guest’s email', () => {
        render(<ReportButton url="/property/home-1/report" label="Report this listing" what="listing" />);
        const toggle = screen.getByRole('button', { name: 'Report this listing' });
        expect(toggle).toHaveAttribute('aria-expanded', 'false');
        fireEvent.click(toggle);
        expect(toggle).toHaveAttribute('aria-expanded', 'true');

        fireEvent.change(screen.getByLabelText('What’s wrong with this listing?'), { target: { value: 'scam' } });
        fireEvent.change(screen.getByLabelText('Anything else we should know (optional)'), { target: { value: 'Wants a deposit first.' } });
        fireEvent.change(screen.getByLabelText('Your email'), { target: { value: 'gus@example.test' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send report' }));

        expect(post).toHaveBeenCalledWith('/property/home-1/report', {
            reason: 'scam',
            details: 'Wants a deposit first.',
            email: 'gus@example.test',
        });
    });

    it('doesn’t ask signed-in people for their email', () => {
        user = { id: 1 };
        render(<ReportButton url="/x" what="message" />);
        fireEvent.click(screen.getByRole('button', { name: 'Report' }));
        expect(screen.getByLabelText('What’s wrong with this message?')).toBeInTheDocument();
        expect(screen.queryByLabelText('Your email')).not.toBeInTheDocument();
    });
});
