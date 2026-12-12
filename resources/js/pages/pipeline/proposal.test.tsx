import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const setDefaults = vi.fn();
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn() },
        useForm: <T,>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                transform: vi.fn(),
                put: (_url: string, opts: { onSuccess?: () => void }) => opts.onSuccess?.(),
                setDefaults,
                isDirty: false,
                processing: false,
                errors: {},
            };
        },
    };
});

import ProposalEditor from './proposal';

describe('Proposal', () => {
    it('makes the saved values the new starting point, so Send is ready after saving', () => {
        render(
            <ProposalEditor
                area="agent"
                proposal={{
                    id: 1,
                    status: 'draft',
                    intro: 'Thanks',
                    about: null,
                    method_of_sale: 'private_treaty',
                    price_low: 930000,
                    price_high: 1020000,
                    comparables: [],
                    marketing: [],
                    commission_percent: '2.20',
                    fees_note: null,
                    demand: null,
                    url: null,
                    sent_at: null,
                    first_viewed_at: null,
                    view_count: 0,
                    accepted: null,
                    sections_read: [],
                }}
                deal={{ id: 1, name: 'Kim and Lee Park', email: 'kim@example.com', address: '12 Wren Street' } as never}
                suggestions={[]}
                problems={[]}
                methods={{ private_treaty: 'Private sale (a price guide)' }}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));
        expect(setDefaults).toHaveBeenCalled();
    });
});
