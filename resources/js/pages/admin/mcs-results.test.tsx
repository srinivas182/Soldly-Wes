import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const get = vi.fn();
const post = vi.fn();
let superAdmin = true;
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: (...a: unknown[]) => get(...a), delete: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                errors: {},
                processing: false,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(data, ...a),
                reset: vi.fn(),
            };
        },
        usePage: () => ({
            url: '/admin/mcs/results',
            props: {
                auth: { user: { name: 'Admin', email: 'a@example.com' }, isSuperAdmin: superAdmin },
                currentAgency: null,
                areas: [],
                brand: { name: 'SoldSolo' },
                flash: {},
            },
        }),
    };
});

import McsResults, { type McsResultsProps } from './mcs-results';

const props: McsResultsProps = {
    filters: { from: '2027-01-01', to: '2027-03-31', by: 'angle' },
    groupings: { angle: 'Theme', card: 'Card', kind: 'Agency or agent', size: 'Team size', region: 'State' },
    funnel: [
        {
            group: 'apps_saas',
            shown: 200,
            opened: 30,
            book_clicked: 12,
            booked: 4,
            later: 50,
            never: 3,
            referral_click: 2,
            referral_booked: 1,
            book_rate: 6,
            booked_rate: 2,
            later_rate: 25,
            never_rate: 1.5,
        },
    ],
    reach: [{ month: 'Mar 2027', accounts: 400, seen: 120, engaged: 9, seen_pct: 30, engaged_pct: 2.3 }],
    revenue: [{ group: 'apps_saas', projects: 2, value_cents: 4_500_000 }],
    projects: [
        { id: 1, title: 'Booking app', value_cents: 2_500_000, won_on: '2027-03-02', source: 'card', angle: 'apps_saas', client: 'Bay Realty' },
    ],
    tests: [{ id: 3, group: 'ab1', headline: 'Got a business idea?', active: true, retired: false, shown: 90, book_clicked: 6 }],
    cards: [{ id: 3, headline: 'Got a business idea?', angle: 'general' }],
    angles: { apps_saas: 'Apps and SaaS' },
    abMinShown: 200,
};

describe('MCS results', () => {
    it('shows reach toward the goal, the funnel with rates, revenue per theme and A/B tests', () => {
        render(<McsResults {...props} />);
        expect(screen.getByText('30%')).toBeInTheDocument();
        expect(screen.getByRole('table', { name: 'Card results by Theme' })).toBeInTheDocument();
        expect(screen.getByText('12 (6%)')).toBeInTheDocument();
        expect(screen.getByText('Apps and SaaS').closest('li')).toHaveTextContent('2 projects, $45,000');
        expect(screen.getByText(/shown 90, Book 6/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Download CSV' })).toHaveAttribute(
            'href',
            expect.stringContaining('/admin/mcs/results.csv?from=2027-01-01'),
        );
    });

    it('changes dates and grouping', () => {
        render(<McsResults {...props} />);
        fireEvent.change(screen.getByLabelText('Group by'), { target: { value: 'region' } });
        fireEvent.click(screen.getByRole('button', { name: 'Show' }));
        expect(get).toHaveBeenCalledWith('/admin/mcs/results', { from: '2027-01-01', to: '2027-03-31', by: 'region' }, expect.anything());
    });

    it('lets super admins record a project from a recommendation', () => {
        render(<McsResults {...props} />);
        fireEvent.change(screen.getByLabelText('What MCS is building'), { target: { value: 'Training app' } });
        fireEvent.change(screen.getByLabelText('It came from'), { target: { value: 'referral' } });
        expect(screen.getByLabelText(/Who recommended MCS/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Record project' }));
        expect(post).toHaveBeenCalledWith(
            expect.objectContaining({ title: 'Training app', source: 'referral' }),
            '/admin/mcs/projects',
            expect.anything(),
        );
    });

    it('support staff see results but cannot record projects', () => {
        superAdmin = false;
        render(<McsResults {...props} />);
        expect(screen.queryByRole('button', { name: 'Record project' })).not.toBeInTheDocument();
        superAdmin = true;
    });
});
