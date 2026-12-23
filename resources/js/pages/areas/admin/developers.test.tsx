import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() }, usePage: () => ({ props: { flash: {}, errors: {} } }) }));

import AdminDevelopers from './developers';

const app = (over: Record<string, unknown>) => ({
    id: 1,
    name: 'Listing sync',
    description: 'Copies listings',
    website: null,
    developer: 'Ada',
    email: 'ada@example.com',
    country: 'AU',
    abn: null,
    privacy_email: null,
    scopes: [],
    review_status: 'pending',
    review_note: null,
    suspended: false,
    suspended_reason: null,
    agencies: 0,
    created_at: null,
    ...over,
});

describe('Apps and developers (Sprint 60.2)', () => {
    it('counts what is waiting, approved and suspended', () => {
        render(
            <AdminDevelopers
                apps={[app({}), app({ id: 2, review_status: 'approved' }), app({ id: 3, review_status: 'approved', suspended: true })]}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Apps and developers' })).toBeInTheDocument();
        expect(screen.getByText('Waiting for review').nextSibling).toHaveTextContent('1');
        expect(screen.getByText('Approved').nextSibling).toHaveTextContent('1');
        expect(screen.getByText('Suspended').nextSibling).toHaveTextContent('1');
    });
});
