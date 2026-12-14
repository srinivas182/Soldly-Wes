import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { calculate, EXAMPLE, fromQuery, toQuery } from '@/lib/independent';

vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    usePage: () => ({ props: { auth: { user: null }, siteTheme: null, siteMenu: null, brand: { name: 'SoldSolo', houseUrl: '', mainPages: [] } } }),
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

import Independent from './independent';

const plans = [
    { slug: 'essentials', name: 'Essentials', monthly_price_cents: 27500 },
    { slug: 'growth', name: 'Growth', monthly_price_cents: 49500 },
];

describe('Go independent: the sums (Sprint 35.7)', () => {
    it('compares the share kept today with all commission less own costs and the plan', () => {
        // 20 sales × $850,000 × 2.2% = $374,000; today 50% less $500 a month; own: less ($275 + $800) a month.
        const r = calculate({ sales: 20, price: 850_000, rate: 2.2, share: 50, feesToday: 500, costsOwn: 800, planMonthly: 275 });
        expect(r).toEqual({ commission: 374_000, keepToday: 181_000, keepOwn: 361_100, difference: 180_100 });
    });

    it('ignores impossible numbers rather than showing nonsense', () => {
        const r = calculate({ sales: -5, price: Number.NaN, rate: 50, share: 150, feesToday: -1, costsOwn: 0, planMonthly: 0 });
        expect(r.commission).toBe(0);
        expect(calculate({ sales: 1, price: 100_000, rate: 50, share: 150, feesToday: 0, costsOwn: 0, planMonthly: 0 }).commission).toBe(10_000);
    });

    it('reads and writes the share link, falling back to the example', () => {
        expect(fromQuery('?sales=12&price=abc&plan=growth')).toEqual({ ...EXAMPLE, sales: 12, plan: 'growth' });
        const q = toQuery({ ...EXAMPLE, sales: 7 }, 'essentials');
        expect(fromQuery('?' + q)).toEqual({ ...EXAMPLE, sales: 7, plan: 'essentials' });
    });
});

describe('Go independent page', () => {
    it('starts from the example, updates as figures change and labels the result indicative', () => {
        window.history.replaceState(null, '', '/go-independent');
        render(
            <Independent
                plans={plans}
                bespoke={{ name: 'Bespoke', summary: 'Set up around your business.', book_url: 'https://calendly.com/mcs' }}
            />,
        );
        expect(screen.getByText('$374,000')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/^Sales a year/), { target: { value: '10' } });
        expect(screen.getByText('$187,000')).toBeInTheDocument();
        expect(screen.getByText(/Indicative only, not financial advice/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Book a call/ })).toHaveAttribute('href', 'https://calendly.com/mcs');
    });

    it('opens a shared link with its figures and plan', () => {
        window.history.replaceState(null, '', '/go-independent?sales=5&price=1000000&rate=2&share=60&feesToday=0&costsOwn=0&plan=growth');
        render(<Independent plans={plans} bespoke={null} />);
        expect(screen.getByLabelText('SoldSolo plan')).toHaveValue('growth');
        expect(screen.getByText('$100,000')).toBeInTheDocument(); // 5 × $1m × 2%
        expect(screen.getByRole('link', { name: 'Start a free trial' })).toHaveAttribute('href', '/agencies/join?plan=growth');
    });
});
