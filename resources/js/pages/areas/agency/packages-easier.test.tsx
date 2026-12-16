import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router, postJson } = vi.hoisted(() => ({ router: { post: vi.fn(), put: vi.fn(), delete: vi.fn() }, postJson: vi.fn() }));

vi.mock('@/lib/post-json', () => ({ postJson }));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router,
    usePage: () => ({ url: '/agency/packages', props: { flash: { status: null }, errors: {} } }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        processing: false,
        errors: {},
    }),
}));

import Packages, { PackagePreview } from './packages';

const row = (id: number, name: string) => ({
    id,
    slug: name.toLowerCase(),
    name,
    summary: 'x',
    price_cents: 99500,
    is_addon: false,
    billing_note: 'Until sold',
    features: [],
    highlighted: false,
    active: true,
    sort_order: id * 10,
});

describe('Easier packages (Sprint 15C.5)', () => {
    it('offers starters, shows sales, duplicates and moves packages', () => {
        render(
            <Packages
                packages={[row(1, 'Basic'), row(2, 'Helping')]}
                missingTemplates={0}
                signupUrl="https://g.example/register"
                storefrontUrl="https://g.example"
                sales={{ 2: { count: 3, cents: 298500 } }}
                starters={[{ level: 'full', name: 'Full service', level_label: 'Agent sells it' }]}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Full service (Agent sells it)' }));
        expect(router.post).toHaveBeenCalledWith('/agency/packages/starters', { level: 'full' }, { preserveScroll: true });
        expect(screen.getByText('Sold this month: 3 ($2,985.00)')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Move Basic up' })).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Move Basic down' }));
        expect(router.put).toHaveBeenCalledWith('/agency/packages/order', { ids: [2, 1] }, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Duplicate Helping' }));
        expect(router.post).toHaveBeenCalledWith('/agency/packages/2/duplicate', {}, { preserveScroll: true });
    });

    it('previews the card from the server as sellers will see it', async () => {
        vi.useFakeTimers();
        postJson.mockResolvedValue({
            package: {
                slug: 'preview',
                name: 'Helping hand',
                summary: 'We help',
                price_cents: 249500,
                is_addon: false,
                billing_note: 'Until sold',
                features: [],
                highlighted: false,
                included: ['Your agent hosts the open homes'],
            },
        });
        render(<PackagePreview data={{ name: 'Helping hand', price: '2495', features: '' }} />);
        expect(screen.getByText(/Fill in a name/)).toBeInTheDocument();
        await act(async () => {
            vi.advanceTimersByTime(500);
        });
        vi.useRealTimers();
        expect(postJson).toHaveBeenCalledWith('/agency/packages/preview', expect.objectContaining({ name: 'Helping hand', features: [] }));
        expect(await screen.findByText('Your agent hosts the open homes')).toBeInTheDocument();
    });
});
