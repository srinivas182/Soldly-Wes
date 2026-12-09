import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        usePage: () => ({ url: '/sign/x', props: { auth: { user: null }, errors: {}, flash: { status: null } } }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import SignShow, { type SignShowProps } from './show';

const token = 's'.repeat(40);
const props = (over: Partial<SignShowProps> = {}): SignShowProps => ({
    token,
    title: 'Contract of sale',
    address: '12 Harbour St, Manly NSW 2095',
    name: 'Bea Buyer',
    role: 'Buyer',
    mobile: '••• ••• 678',
    verified: true,
    status: 'sent',
    signed_at: null,
    declined: false,
    turn: true,
    viewed: false,
    consent: 'I agree to sign this document electronically.',
    kind: 'contract',
    initial_pages: true,
    signers: [
        { name: 'Bea Buyer', role: 'Buyer', signed: false, me: true },
        { name: 'Sam Seller', role: 'Seller', signed: false, me: false },
    ],
    signed_copy: false,
    ...over,
});

describe('Signing page', () => {
    it('needs the code first', () => {
        render(<SignShow {...props({ verified: false })} />);

        fireEvent.click(screen.getByRole('button', { name: 'Send me a code' }));
        expect(post).toHaveBeenCalledWith(`/sign/${token}/code`, expect.anything(), {});
        expect(screen.queryByText('Who signs, in order')).not.toBeInTheDocument();
    });

    it('asks the signer to open the document, agree and sign', () => {
        render(<SignShow {...props()} />);

        const sign = screen.getByRole('button', { name: 'Sign Contract of sale' });
        expect(sign).toBeDisabled();
        expect(screen.getByText('Open the document first.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('link', { name: /Open Contract of sale/ }));
        expect(sign).not.toBeDisabled();

        fireEvent.change(screen.getByLabelText('Your full name'), { target: { value: 'Bea Buyer' } });
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(sign);
        expect(post).toHaveBeenCalledWith(`/sign/${token}`, expect.anything(), { consent: true, type: 'typed', text: 'Bea Buyer', image: null });

        fireEvent.click(screen.getByRole('radio', { name: /Draw my signature/ }));
        expect(screen.getByLabelText('Draw your signature here')).toBeInTheDocument();
    });

    it('waits for its turn, and offers the signed copy at the end', () => {
        const { rerender } = render(<SignShow {...props({ turn: false })} />);
        expect(screen.getByText(/isn't your turn yet/)).toBeInTheDocument();

        rerender(<SignShow {...props({ status: 'completed', signed_copy: true, signed_at: '2026-12-09T00:00:00Z' })} />);
        expect(screen.getByRole('link', { name: 'Download the signed copy' })).toHaveAttribute('href', `/sign/${token}/signed.pdf`);
    });

    it('lets the signer decline with a reason', () => {
        render(<SignShow {...props()} />);

        fireEvent.click(screen.getByRole('button', { name: "I don't want to sign" }));
        fireEvent.change(screen.getByLabelText(/Why\? They will see this/), { target: { value: 'Wrong price' } });
        fireEvent.click(screen.getByRole('button', { name: 'Decline to sign' }));
        expect(post).toHaveBeenCalledWith(`/sign/${token}/decline`, expect.anything(), { reason: 'Wrong price' });
    });
});
