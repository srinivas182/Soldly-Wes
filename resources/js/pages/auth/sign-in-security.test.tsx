import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

let props: Record<string, unknown> = {};
const posted: { url: string; data: unknown }[] = [];
const routerPost = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: (...args: unknown[]) => routerPost(...args) },
    usePage: () => ({ props }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        const [data, setAll] = useState(initial);
        return {
            data,
            setData: (key: keyof T, value: unknown) => setAll((d) => ({ ...d, [key]: value })),
            post: (url: string) => posted.push({ url, data }),
            processing: false,
            errors: {},
            reset: () => undefined,
        };
    },
}));

vi.stubGlobal('route', (name: string) => `/${name}`);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

import SecureAccount from './secure-account';
import TwoFactorChallenge from './two-factor-challenge';

beforeEach(() => {
    posted.length = 0;
    routerPost.mockClear();
    props = {
        brand: { name: 'SoldSolo', tagline: '', abn: null, email: 'hello@soldsolo.com.au', platformUrl: 'https://soldsolo.com.au', social: [] },
        storefront: null,
        demo: null,
    };
});

describe('Two-step code: trust this device (Sprint 62.2)', () => {
    it('sends the trust choice with the code', () => {
        render(<TwoFactorChallenge canTrust trustDays={30} />);

        fireEvent.change(screen.getByLabelText('Authentication code'), { target: { value: '123456' } });
        fireEvent.click(screen.getByRole('checkbox', { name: /Trust this device for 30 days/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Continue' }));

        expect(posted[0]).toEqual({ url: '/two-factor.login.store', data: { code: '123456', recovery_code: '', trust_device: true } });
    });

    it('is not offered to HQ staff', () => {
        render(<TwoFactorChallenge canTrust={false} />);

        expect(screen.queryByRole('checkbox', { name: /Trust this device/ })).toBeNull();
    });
});

describe('Secure my account (Sprint 62.2)', () => {
    it('shows the device and only acts when the button is pressed', () => {
        render(
            <SecureAccount
                device="Firefox on Windows"
                when="24 Dec 2026, 9:15 pm"
                ip="203.0.113.9"
                confirmUrl="/account/secure/4?signature=x"
                done={false}
            />,
        );

        expect(screen.getByText('Firefox on Windows')).toBeInTheDocument();
        expect(screen.getByText('203.0.113.9')).toBeInTheDocument();
        expect(routerPost).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Secure my account' }));
        expect(routerPost).toHaveBeenCalledWith('/account/secure/4?signature=x', {}, expect.anything());
    });

    it('says what happened once done', () => {
        render(<SecureAccount device="Firefox on Windows" when={null} ip={null} confirmUrl={null} done />);

        expect(screen.getByText(/emailed you a link to set a new password/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Go to sign in' })).toHaveAttribute('href', '/login');
    });
});
