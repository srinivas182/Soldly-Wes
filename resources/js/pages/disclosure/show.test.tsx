import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        usePage: () => ({ url: '/disclosure/x', props: { auth: { user: null }, errors: {}, flash: { status: null } } }),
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

import DisclosureShow, { type DisclosureShowProps } from './show';

const props = (over: Partial<DisclosureShowProps> = {}): DisclosureShowProps => ({
    token: 't'.repeat(40),
    address: '12 Harbour St, Manly NSW 2095',
    name: 'Bea Buyer',
    mobile: '••• ••• 678',
    verified: false,
    documents: [],
    to_acknowledge: 0,
    state: 'QLD',
    ...over,
});

describe('Disclosure page', () => {
    it('asks for a code to the mobile before showing anything', () => {
        render(<DisclosureShow {...props()} />);

        expect(screen.getByText(/mobile ending 678/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Send me a code' }));
        expect(post).toHaveBeenCalledWith(`/disclosure/${'t'.repeat(40)}/code`, expect.anything(), {});
        fireEvent.change(screen.getByLabelText('Code'), { target: { value: '123456' } });
        fireEvent.click(screen.getByRole('button', { name: 'Open the documents' }));
        expect(post).toHaveBeenCalledWith(`/disclosure/${'t'.repeat(40)}/verify`, expect.anything(), { code: '123456' });
    });

    it('lists documents to download and confirms receipt', () => {
        render(
            <DisclosureShow
                {...props({
                    verified: true,
                    to_acknowledge: 1,
                    documents: [
                        {
                            id: 2,
                            title: 'Form 2',
                            kind: 'Form 2',
                            version: 2,
                            given_at: '2026-12-09T00:00:00Z',
                            downloaded_at: null,
                            acknowledged_at: null,
                            superseded: false,
                            sha256: 'ab',
                        },
                        {
                            id: 1,
                            title: 'Form 2',
                            kind: 'Form 2',
                            version: 1,
                            given_at: '2026-12-08T00:00:00Z',
                            downloaded_at: null,
                            acknowledged_at: null,
                            superseded: true,
                            sha256: 'cd',
                        },
                    ],
                })}
            />,
        );

        expect(screen.getByRole('link', { name: /Download Form 2/ })).toHaveAttribute('href', `/disclosure/${'t'.repeat(40)}/documents/2`);
        expect(screen.getByText(/Replaced by newer versions: Form 2 version 1/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(screen.getByRole('button', { name: 'Confirm receipt' }));
        expect(post).toHaveBeenCalledWith(`/disclosure/${'t'.repeat(40)}/acknowledge`, expect.anything(), { confirm: true });
    });
});
