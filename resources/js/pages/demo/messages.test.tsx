import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import DemoMessages from './messages';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: (...a: unknown[]) => post(...a) },
    usePage: () => ({
        props: { demo: { roles: { agent: { label: 'Sales agent', name: 'Sam Reid' }, buyer: { label: 'Buyer', name: 'Mia Lopez' } } } },
    }),
}));
const toast = vi.fn();
vi.mock('@/components/soldly/toaster', () => ({ toast: (...a: unknown[]) => toast(...a) }));

const url = 'https://soldsolo.test/verify-email/5/abc?expires=1&signature=x';
const props = {
    kinds: { email: 'Email' },
    kind: null,
    counts: { email: 1 },
    pagination: { current: 1, last: 1, total: 1 },
    messages: [
        {
            id: 7,
            kind: 'email',
            kind_label: 'Email',
            to: 'new@agency.test',
            subject: 'Confirm your email',
            body: 'Please confirm.',
            has_html: true,
            service: null,
            at: null,
            links: [{ label: 'Confirm my email', url }],
        },
    ],
};

describe('Messages sent (QA round 4)', () => {
    it('opens or copies each link in an email, and says the link was copied', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.assign(navigator, { clipboard: { writeText } });
        render(<DemoMessages {...props} />);
        expect(screen.getByRole('link', { name: 'Open the link' })).toHaveAttribute('href', url);
        fireEvent.click(screen.getByRole('button', { name: 'Copy the link: Confirm my email' }));
        await waitFor(() => expect(screen.getByText('Link copied')).toBeInTheDocument());
        expect(writeText).toHaveBeenCalledWith(url);
        expect(toast).toHaveBeenCalledWith('success', 'Link copied');
    });

    it('lists the roles in Try another role, never an empty box', () => {
        render(<DemoMessages {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Try another role' }));
        expect(screen.getByRole('dialog', { name: 'Try another role' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Sales agent/ }));
        expect(post).toHaveBeenCalledWith('/demo/sign-in', { role: 'agent' }, expect.anything());
    });
});
