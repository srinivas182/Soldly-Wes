import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    router: { post: vi.fn() },
    usePage: () => ({ props: { demo: null } }),
    useForm: (data: Record<string, unknown>) => ({
        data,
        errors: {},
        processing: false,
        setData: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        delete: vi.fn(),
        transform: vi.fn(),
    }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));

import BuyerReady from './ready';

const profile = {
    name: 'Mia',
    email: 'mia@example.com',
    mobile: '',
    mobile_verified: false,
    conveyancer_name: '',
    conveyancer_email: '',
    open_to_contact: false,
    emails_stopped: false,
};

describe('Ready to buy checklist (Sprint 64.2)', () => {
    it('makes every unfinished item something you can tap', () => {
        Element.prototype.scrollIntoView = vi.fn();
        render(<BuyerReady profile={profile} badges={{ id: null, finance: null }} can_delete={false} />);
        expect(screen.getByText('0 of 4 done. Tap an item to finish it.')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Mobile confirmed.*Confirm my mobile/ }));
        expect(document.activeElement).toBe(screen.getByLabelText('Australian mobile'));

        fireEvent.click(screen.getByRole('button', { name: /Conveyancer chosen.*Add my conveyancer/ }));
        expect(document.activeElement).toBe(screen.getByLabelText('Conveyancer or solicitor'));

        const offers = screen.getAllByRole('link', { name: /Find a home to offer on/ });
        expect(offers).toHaveLength(2);
        offers.forEach((a) => expect(a).toHaveAttribute('href', '/buyer/search'));
    });

    it('shows finished items as done, not as actions', () => {
        render(
            <BuyerReady
                profile={{ ...profile, mobile: '0412 345 678', mobile_verified: true, conveyancer_name: 'Smith Law' }}
                badges={{ id: { label: 'Driver licence', until: '28 Dec 2027' }, finance: 'Pre-approved' }}
                can_delete={false}
            />,
        );
        expect(screen.getByText('All 4 done. Your offers are filled in for you.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Confirm my mobile/ })).not.toBeInTheDocument();
        expect(screen.getAllByText('Done')).toHaveLength(4);
    });
});
