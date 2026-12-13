import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        router: { delete: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T, value: unknown) => setState((d) => ({ ...d, [key]: value })),
                post: (...a: unknown[]) => post(...a, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import { SreAccountConsent } from './sre-account-consent';

const panel = {
    available: true,
    connected: false,
    created_by_soldly: false,
    account: null,
    details: { name: 'Alex Agent', email: 'alex@harbour.test', phone: null, licence: '20012345 NSW', photo_url: null, agency: 'Harbour Realty' },
    shared: { name: 'Name', email: 'Email', phone: 'Mobile', licence: 'Licence number', photo_url: 'Profile photo', agency: 'Agency' },
};

describe('SRE account consent (Sprint 31.3)', () => {
    it('shows what is shared and only sends after the agent agrees', () => {
        render(<SreAccountConsent sre={panel} action="/agent/socialrealestate/account" />);
        expect(screen.getByText('alex@harbour.test')).toBeInTheDocument();
        expect(screen.getAllByText('Not shared (not on your profile)')).toHaveLength(2);
        const button = screen.getByRole('button', { name: 'Create my account' });
        expect(button).toBeDisabled();
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(button);
        expect(post).toHaveBeenCalledWith('/agent/socialrealestate/account', { preserveScroll: true }, { agree: true });
    });

    it('shows a connected account', () => {
        render(<SreAccountConsent sre={{ ...panel, connected: true, created_by_soldly: true, account: 'Alex Agent' }} action="/x" disconnect="/x" />);
        expect(screen.getByText(/Connected as Alex Agent/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Disconnect' })).toBeInTheDocument();
    });
});
