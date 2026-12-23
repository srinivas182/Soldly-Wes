import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const get = vi.fn();
const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a), delete: vi.fn() },
    useForm: (data: Record<string, unknown>) => ({ data, setData: vi.fn(), post: vi.fn(), reset: vi.fn(), processing: false, errors: {} }),
    usePage: () => ({
        url: '/admin/agencies',
        props: { auth: { user: { name: 'Wes', email: 'w@example.com' } }, areas: [], errors: {}, flash: {}, menuCounts: {} },
    }),
}));

import Agencies, { ago, type AgencyRow, type Panel } from './agencies';

const health = {
    score: 25,
    parts: { signed_in: true, listings_live: false, replies_on_time: false, paid_up: false },
    agents: 2,
    people: 3,
    listings: 0,
    last_active: new Date().toISOString(),
};
const row: AgencyRow = {
    id: 7,
    name: 'Harbour Homes',
    legal_name: 'Harbour Homes Pty Ltd',
    abn: null,
    abn_checked: false,
    gst_registered: true,
    email: null,
    phone: null,
    licence_number: 'NSW-12345',
    licence_state: 'NSW',
    licence_verified_at: null,
    plan: 'Pro',
    interval: 'month',
    subscription_status: 'trialing',
    subscription_label: 'Free trial',
    trial_days_left: 4,
    has_card: false,
    storefront_url: null,
    created_at: null,
    health,
};
const panel: Panel = {
    id: 7,
    name: 'Harbour Homes',
    legal_name: 'Harbour Homes Pty Ltd',
    state: 'NSW',
    since: '2026-12-21T00:00:00Z',
    licence: 'NSW NSW-12345',
    licence_verified: false,
    abn: null,
    plan: 'Pro',
    status: 'trialing',
    status_label: 'Free trial',
    monthly_cents: 71170,
    next_invoice: '2027-01-20T00:00:00Z',
    trial_days_left: 4,
    has_card: false,
    health,
    sold_this_month: 0,
    waiting_buyers: 2,
    ai_credits: { left: 997, included: 1000 },
    principal: { name: 'Priya Shah', email: 'priya@harbour.example', phone: null },
    website: null,
    support_grant: null,
    activity: [{ what: 'Listings published', at: '2026-12-22T00:00:00Z' }],
};

describe('HQ agencies (Sprint 59.4)', () => {
    it('says when someone last signed in', () => {
        expect(ago(new Date().toISOString())).toBe('Today');
        expect(ago(null)).toBe('Never');
    });

    it('lists agencies with health and opens the panel', () => {
        render(
            <Agencies
                agencies={{ data: [row], links: [], total: 1 }}
                filter="all"
                counts={{ all: 1, paying: 0, trial: 1, attention: 1, licence: 1, left: 0 }}
                panel={null}
            />,
        );
        expect(screen.getByText('25')).toBeInTheDocument();
        expect(screen.getByText('Free trial · 4 days')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Harbour Homes/ }));
        expect(get).toHaveBeenCalledWith('/admin/agencies', { agency: 7 }, expect.anything());
    });

    it('shows everything about the agency, with what HQ can do', () => {
        render(<Agencies agencies={{ data: [row], links: [], total: 1 }} filter="all" counts={{ all: 1 }} panel={panel} />);
        expect(screen.getByRole('heading', { name: 'Harbour Homes' })).toBeInTheDocument();
        expect(screen.getByText('997 of 1,000 left')).toBeInTheDocument();
        expect(screen.getByText(/✗ A listing is live/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Email the principal' })).toHaveAttribute('href', 'mailto:priya@harbour.example');
        expect(screen.getByText('Extend the trial')).toBeInTheDocument();
        expect(screen.getByText(/only when the agency turns on support access/)).toBeInTheDocument();
    });
});
