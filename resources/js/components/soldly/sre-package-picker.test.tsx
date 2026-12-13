import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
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

import { SrePackagePicker } from './sre-package-picker';

describe('SRE packages on a listing (Sprint 31.2)', () => {
    it('shows orders and orders the chosen package', () => {
        render(
            <SrePackagePicker
                base="/agency/listings/abc"
                sre={{
                    packages: [
                        { id: 'sre-flex', name: 'FlexSale', price_cents: 19900, summary: 'Until sold' },
                        { id: 'sre-boost', name: 'FlexSale Boost', price_cents: 39900, summary: 'More reach' },
                    ],
                    orders: [{ id: 1, name: 'FlexSale', price_cents: 19900, status: 'active', at: null }],
                    default: 'sre-flex',
                    feed: true,
                }}
            />,
        );
        expect(screen.getByText('FlexSale · $199 · Active')).toBeInTheDocument();
        expect(screen.getByText("(your agency's default)")).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: /FlexSale Boost/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Order package' }));
        expect(post).toHaveBeenCalledWith('/agency/listings/abc/sre-order', { preserveScroll: true }, { package: 'sre-boost' });
    });
});
