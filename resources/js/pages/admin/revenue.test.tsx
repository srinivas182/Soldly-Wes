import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const { put } = vi.hoisted(() => ({ put: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { get: vi.fn(), put } }));

import Revenue, { type MonthRow, pct } from './revenue';

const month = (m: string, over: Partial<MonthRow> = {}): MonthRow => ({
    month: m,
    subscriptions_cents: 0,
    packages_cents: 0,
    website_work_cents: 0,
    ai_credits_cents: 0,
    refunds_cents: 0,
    net_cents: 0,
    mrr_cents: null,
    paying_agencies: null,
    active_agencies: null,
    active_agents: null,
    new_agencies: 0,
    new_agents: 0,
    new_sellers: 0,
    new_listings: 0,
    sold: 0,
    withdrawn: 0,
    enquiries: 0,
    offers: 0,
    trials_ended: 0,
    trial_conversion: null,
    churned: 0,
    churn: null,
    ...over,
});

describe('Revenue and growth (Sprint 15A.2)', () => {
    it('shows totals, the latest MRR, each month, breakdowns and downloads, with dashes where nothing was recorded', () => {
        render(
            <Revenue
                months={3}
                choices={[3, 6, 12]}
                monthly={[
                    month('2026-10'),
                    month('2026-11', { packages_cents: 100000, net_cents: 100000, new_agencies: 2 }),
                    month('2026-12', { net_cents: 50000, mrr_cents: 160000, paying_agencies: 10, trials_ended: 4, trial_conversion: 0.5 }),
                ]}
                plans={[{ name: 'Pro', cents: 10000 }]}
                packages={[]}
                states={[{ name: 'VIC', cents: 14900 }]}
                now_since="2026-12-17"
                marketplace={{ sold: 3, median_days_to_sell: 24, enquiries_per_listing: 6.5, offers_per_sale: null }}
                top_agencies={[{ agency: 'Real Estate Geelong', listed: 12, sold: 3, paid_cents: 44900 }]}
                monthly_summary={true}
            />,
        );
        expect(screen.getByText('Net revenue, 3 months').nextSibling).toHaveTextContent('$1,500');
        expect(screen.getByText('Monthly recurring revenue').nextSibling).toHaveTextContent('$1,600');
        expect(screen.getByText(/recorded each night from 2026-12-17/)).toBeInTheDocument();
        expect(screen.getByRole('row', { name: /Nov 26/ })).toHaveTextContent('–'); // no MRR recorded then
        expect(screen.getByRole('row', { name: /Dec 26/ })).toHaveTextContent('50% of 4');
        expect(screen.getByText('No package sales in this period.')).toBeInTheDocument();
        expect(screen.getByText('VIC')).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Download CSV' }).map((a) => a.getAttribute('href'))).toContain(
            '/admin/revenue.csv?table=states&months=3',
        );
        expect(screen.getByLabelText('Dec 26: $500')).toBeInTheDocument();
        expect(screen.getByText('Median days to sell').nextSibling).toHaveTextContent('24 days');
        expect(screen.getByText('Offers per sale').nextSibling).toHaveTextContent('–');
        expect(screen.getByRole('row', { name: /Real Estate Geelong 12 3 \$449/ })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox', { name: /Email super admins/ }));
        expect(put).toHaveBeenCalledWith('/admin/revenue/summary', { on: false }, { preserveScroll: true });
    });

    it('shows where this month’s money came from and payments that need a hand (Sprint 59.5)', () => {
        render(
            <Revenue
                months={3}
                choices={[3]}
                monthly={[month('2026-12', { subscriptions_cents: 842000, ai_credits_cents: 59000, net_cents: 901000 })]}
                plans={[]}
                packages={[]}
                states={[]}
                now_since={null}
                marketplace={{ sold: 0, median_days_to_sell: null, enquiries_per_listing: null, offers_per_sale: null }}
                top_agencies={[]}
                monthly_summary={false}
                payment_problems={2}
            />,
        );
        expect(screen.getByText('Where it came from, Dec 26')).toBeInTheDocument();
        expect(screen.getByText('Agency plans')).toBeInTheDocument();
        expect(screen.getByText('AI credit packs')).toBeInTheDocument();
        expect(screen.queryByText('Website work')).toBeNull();
        expect(screen.getByText('2 agencies’ payments need a hand')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'See failed payments' })).toHaveAttribute(
            'href',
            '/admin/billing?view=subscriptions&filter=past_due',
        );
    });

    it('formats rates', () => {
        expect(pct(null)).toBe('–');
        expect(pct(0.125)).toBe('12.5%');
    });
});
