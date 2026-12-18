import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router }));

import { DemoBanner, DemoSignIn } from './demo-banner';

const demo = {
    roles: { seller: { label: 'Private seller', name: 'Kate Wilson' }, agent: { label: 'Sales agent', name: 'Sam Reid' } },
    ai_samples: true,
    resets_at: '2026-12-10T16:00:00Z',
};

describe('demo site', () => {
    it('shows nothing on the live site', () => {
        const { container } = render(
            <>
                <DemoBanner demo={null} />
                <DemoSignIn demo={null} />
            </>,
        );
        expect(container).toBeEmptyDOMElement();
    });

    it('shares its height so the sidebar leaves room for it, and clears it when gone', () => {
        const { unmount } = render(<DemoBanner demo={demo} />);
        expect(document.documentElement.style.getPropertyValue('--demo-banner')).toMatch(/^\d+px$/);
        unmount();
        expect(document.documentElement.style.getPropertyValue('--demo-banner')).toBe('');
    });

    it('says it is a demo, links to messages sent and mentions sample AI answers', () => {
        render(<DemoBanner demo={demo} />);
        expect(screen.getByRole('region', { name: 'Demo site' })).toHaveTextContent('nothing is really sent');
        expect(screen.getByRole('link', { name: 'Messages sent' })).toHaveAttribute('href', '/demo/messages');
        expect(screen.getByRole('region', { name: 'Demo site' })).toHaveTextContent('AI answers are samples');
    });

    it('gives the reset time only while the nightly reset is on', () => {
        const { unmount } = render(<DemoBanner demo={demo} />);
        expect(screen.getByRole('region', { name: 'Demo site' })).toHaveTextContent('Everything resets at');
        unmount();
        render(<DemoBanner demo={{ ...demo, resets_at: null }} />);
        expect(screen.getByRole('region', { name: 'Demo site' })).not.toHaveTextContent('resets');
    });

    it('signs in with one click as the chosen role', () => {
        render(<DemoSignIn demo={demo} />);
        fireEvent.click(screen.getByRole('button', { name: /Sales agent/ }));
        expect(router.post).toHaveBeenCalledWith('/demo/sign-in', { role: 'agent' }, expect.anything());
        expect(screen.getByText('Signing in…')).toBeInTheDocument();
    });
});
