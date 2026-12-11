import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

let props: Record<string, unknown> = {};
const posted: { url: string; data: unknown }[] = [];

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({ props }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        // A small stand-in for Inertia's form helper that keeps real state.
        const [data, setAll] = useState(initial);
        return {
            data,
            setData: (key: keyof T, value: unknown) => setAll((d) => ({ ...d, [key]: value })),
            post: (url: string) => posted.push({ url, data }),
            processing: false,
            errors: {},
            reset: () => undefined,
            transform: () => undefined,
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

import Login from './login';
import Register from './register';

const brand = {
    name: 'SoldSolo',
    tagline: 'Private sale, made professional.',
    abn: null,
    email: 'hello@soldsolo.com.au',
    platformUrl: 'https://soldsolo.com.au',
    houseUrl: 'https://homes.soldsolo.com.au',
    developersUrl: 'https://developers.soldsolo.com.au',
    social: [],
};

beforeEach(() => {
    posted.length = 0;
    props = { brand, storefront: null, demo: null };
});

describe('Sign-in page', () => {
    it('has the brand panel, the form and the full footer', () => {
        render(<Login canResetPassword googleEnabled />);

        expect(screen.getByRole('heading', { name: 'Welcome back' })).toBeInTheDocument();
        expect(screen.getByText('Sell your home your way. Keep more of the price.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Continue with Google' })).toHaveAttribute('href', '/auth/google');
        expect(screen.getByRole('button', { name: 'Show password' })).toBeInTheDocument();
        expect(screen.getByRole('contentinfo', { name: 'Site footer' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Create an account' })).toBeInTheDocument();
    });

    it('sends "keep me signed in" with the form (it was not saved before)', () => {
        render(<Login canResetPassword />);

        fireEvent.change(screen.getByLabelText('Email address'), { target: { value: 'kate@example.com' } });
        fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'secret-phrase' } });
        fireEvent.click(screen.getByRole('checkbox', { name: 'Keep me signed in on this device' }));
        fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));

        expect(posted[0]).toEqual({ url: '/login', data: { email: 'kate@example.com', password: 'secret-phrase', remember: true } });
    });

    it('switches to an emailed sign-in link and back', () => {
        render(<Login canResetPassword />);

        fireEvent.click(screen.getByRole('button', { name: 'Email me a sign-in link instead' }));
        expect(screen.getByRole('form', { name: 'Email me a sign-in link' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Sign in with your password instead' }));
        expect(screen.getByLabelText('Password')).toBeInTheDocument();
    });

    it('uses the agency’s name and colour on an agency storefront', () => {
        props = {
            brand,
            demo: null,
            storefront: { is_house: false, name: 'Harbour Realty', agency_name: 'Harbour Realty Pty Ltd', primary_color: '#123456', logo_url: null },
        };
        render(<Login canResetPassword />);

        expect(screen.getByRole('complementary', { name: 'Harbour Realty' })).toBeInTheDocument();
        expect(screen.getByText(/Private sale service by Harbour Realty Pty Ltd\. Powered by SoldSolo\./)).toBeInTheDocument();
        expect(screen.queryByRole('contentinfo', { name: 'Site footer' })).not.toBeInTheDocument();
    });
});

describe('Sign-up page', () => {
    it('offers Google, explains the password and links the terms', () => {
        render(<Register googleEnabled />);

        expect(screen.getByRole('heading', { name: 'Create your account' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Sign up with Google' })).toBeInTheDocument();
        expect(screen.getByText(/At least 8 characters/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'terms of use' })).toHaveAttribute('href', '/terms');
        expect(screen.getAllByRole('button', { name: 'Show password' })).toHaveLength(2);
    });
});
