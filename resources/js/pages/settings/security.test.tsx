import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const posted: string[] = [];

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: (...args: unknown[]) => routerPost(...args), reload: vi.fn() },
    usePage: () => ({
        url: '/settings/security',
        props: {
            auth: { user: { name: 'Jess Principal', email: 'jess@example.com' } },
            currentAgency: null,
            name: 'SoldSolo',
            brand: { name: 'SoldSolo', platformUrl: 'https://soldsolo.com.au' },
            settingsArea: 'agency',
            areas: [],
        },
    }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        const [data, setAll] = useState(initial);
        return {
            data,
            setData: (key: keyof T, value: unknown) => setAll((d) => ({ ...d, [key]: value })),
            post: (url: string) => posted.push(url),
            processing: false,
            errors: {},
            reset: () => undefined,
        };
    },
}));

vi.stubGlobal('route', (name: string, id?: number) => (id === undefined ? `/${name}` : `/${name}/${id}`));

import Security, { lastUsed, type SecurityDevice } from './security';

const devices: SecurityDevice[] = [
    {
        id: 1,
        label: 'Chrome on Mac',
        ip: '203.0.113.1',
        last_used_at: new Date().toISOString(),
        first_seen_at: null,
        trusted_until: null,
        current: true,
    },
    {
        id: 2,
        label: 'Safari on iPhone',
        ip: '203.0.113.2',
        last_used_at: new Date(Date.now() - 3 * 86_400_000).toISOString(),
        first_seen_at: null,
        trusted_until: new Date(Date.now() + 10 * 86_400_000).toISOString(),
        current: false,
    },
];

describe('Settings → Security (Sprint 62.2)', () => {
    it('lists the devices, marks this one, and signs out another', () => {
        render(<Security devices={devices} twoFactor canTrust trustDays={30} status={null} />);

        expect(screen.getByText('This device')).toBeInTheDocument();
        expect(screen.getByText(/3 days ago, IP 203.0.113.2/)).toBeInTheDocument();
        expect(screen.getByText(/Two-step code skipped until/)).toBeInTheDocument();
        // No sign-out button for this device.
        expect(screen.queryByRole('button', { name: 'Sign out Chrome on Mac' })).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Sign out Safari on iPhone' }));
        expect(routerPost).toHaveBeenCalledWith('/security.device.sign-out/2', {}, expect.anything());

        fireEvent.click(screen.getByRole('button', { name: 'Stop trusting' }));
        expect(routerPost).toHaveBeenCalledWith('/security.device.stop-trusting/2', {}, expect.anything());
    });

    it('asks for the password before signing out everywhere else', () => {
        render(<Security devices={devices} twoFactor canTrust trustDays={30} status={null} />);

        fireEvent.click(screen.getByRole('button', { name: 'Sign out everywhere else' }));
        fireEvent.change(screen.getByLabelText(/Enter your password/), { target: { value: 'secret' } });
        fireEvent.click(screen.getByRole('button', { name: 'Sign out everywhere else' }));

        expect(posted).toContain('/security.sign-out-others');
    });

    it('offers two-step login when it is off, and hides "everywhere else" with one device', () => {
        render(<Security devices={[devices[0]]} twoFactor={false} canTrust trustDays={30} status="Signed out 1 other device." />);

        expect(screen.getByRole('status')).toHaveTextContent('Signed out 1 other device.');
        expect(screen.getByRole('link', { name: 'Turn on two-step login' })).toHaveAttribute('href', '/settings/two-factor');
        expect(screen.queryByRole('button', { name: 'Sign out everywhere else' })).toBeNull();
    });

    it('says when a device was last used in plain words', () => {
        const now = Date.parse('2026-12-24T12:00:00Z');
        expect(lastUsed(null, now)).toBe('Not used yet');
        expect(lastUsed('2026-12-24T11:59:30Z', now)).toBe('Active now');
        expect(lastUsed('2026-12-24T11:30:00Z', now)).toBe('30 minutes ago');
        expect(lastUsed('2026-12-24T07:00:00Z', now)).toBe('5 hours ago');
        expect(lastUsed('2026-12-23T10:00:00Z', now)).toBe('Yesterday');
    });
});
