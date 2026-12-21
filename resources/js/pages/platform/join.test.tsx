import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        usePage: () => ({ props: { gstPercent: 10, auth: { user: null } } }),
        router: { get: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T, value: unknown) => setState((d) => ({ ...d, [key]: value })),
                post: (...args: unknown[]) => post(...args, data),
                processing: false,
                errors: {} as Record<string, string>,
            };
        },
    };
});
vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

import Join, { toAddress } from './join';

const plan = {
    slug: 'pro',
    name: 'Pro',
    summary: 'For a growing team.',
    monthly_price_cents: 5000,
    yearly_price_cents: 50000,
    trial_days: 14,
    max_offices: 3,
    max_members: null,
    features: ['Follow-up plans'],
    highlighted: true,
    pricing_model: 'per_agency' as const,
    included_agents: 0,
    extra_agent_monthly_cents: 14900,
    extra_agent_yearly_cents: 149000,
};
const templates = [
    { key: 'classic', name: 'Classic', description: 'Timeless.', image: '/c.jpg', plans: ['pro'] },
    { key: 'coastal', name: 'Coastal', description: 'Bright.', image: '/s.jpg', plans: ['pro'] },
];

describe('Agency sign-up (Sprint 51.6)', () => {
    beforeEach(() => {
        post.mockReset();
        globalThis.fetch = vi.fn(async (url: string) => ({
            json: async () =>
                url.includes('slug=northbank&')
                    ? { slug: 'northbank', available: false, reason: 'Another agency has it.', suggestion: 'northbank-2' }
                    : { slug: 'northbank-2', available: true, reason: null, suggestion: 'northbank-2' },
        })) as unknown as typeof fetch;
    });

    it('makes a web address from the agency name', () => {
        expect(toAddress('Smith & Co. Real Estate!')).toBe('smith-and-co-real-estate');
        expect(toAddress('  Café Homes ')).toBe('cafe-homes');
    });

    it('shows the total live, checks the address, picks a design and sends it all', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        render(
            <Join
                plans={[plan]}
                selectedPlan="pro"
                interval="month"
                states={['NSW']}
                abnLookup={false}
                signedIn
                templates={templates}
                addressBase="soldsolo.com.au"
            />,
        );

        // 1. Fees: $50 agency + 3 × $149 = $497, plus 10% GST = $546.70.
        fireEvent.change(screen.getByLabelText('How many agents?'), { target: { value: '3' } });
        expect(screen.getByText('Agents (3 × $149)')).toBeInTheDocument();
        expect(screen.getByText('$546.70')).toBeInTheDocument();
        expect(screen.getByText(/realestate.com.au and Domain listing fees/)).toBeInTheDocument();

        // 2. The address: taken, then the suggestion is used.
        fireEvent.click(screen.getByRole('button', { name: /Next: Your web address/ }));
        fireEvent.change(screen.getByLabelText('Agency name'), { target: { value: 'Northbank' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(400);
        });
        expect(await screen.findByText('Another agency has it.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Your website/ }));
        expect(screen.getByRole('alert')).toHaveTextContent('Choose a web address that is available.');
        fireEvent.click(screen.getByRole('button', { name: 'Use northbank-2.soldsolo.com.au' }));
        await act(async () => {
            await vi.advanceTimersByTimeAsync(400);
        });

        // 3. The website.
        expect(await screen.findByText(/northbank-2.soldsolo.com.au is available/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Your website/ }));
        fireEvent.click(screen.getByRole('radio', { name: /Coastal/ }));
        fireEvent.click(screen.getByRole('button', { name: /Next: Agency and you/ }));

        // 4. Start.
        fireEvent.click(screen.getByRole('button', { name: 'Start my free trial' }));
        expect(post).toHaveBeenCalledWith(
            '/agencies/join',
            expect.objectContaining({ agents: 3, slug: 'northbank-2', template: 'coastal', agency_name: 'Northbank' }),
        );
        vi.useRealTimers();
    });

    it('opens each design as a full page with the agency name, and a choice made there is picked here (Sprint 51.11)', async () => {
        render(
            <Join
                plans={[plan]}
                selectedPlan="pro"
                interval="month"
                states={['NSW']}
                abnLookup={false}
                signedIn
                templates={templates}
                selectedTemplate="coastal"
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Next: Your web address/ }));
        fireEvent.change(screen.getByLabelText('Agency name'), { target: { value: 'Northbank' } });
        // jump to the website step through a choice from a preview
        await act(async () => {
            window.dispatchEvent(new MessageEvent('message', { origin: window.location.origin, data: { type: 'soldsolo-design', key: 'classic' } }));
        });
        expect(screen.getByRole('radio', { name: /Classic/ })).toBeChecked();
        const link = screen.getByRole('link', { name: /Preview the full page of the Coastal design/ });
        expect(link).toHaveAttribute('href', '/agencies/join/designs/coastal?name=Northbank');
        expect(link).toHaveAttribute('target', '_blank');

        // A message from another site is ignored.
        await act(async () => {
            window.dispatchEvent(new MessageEvent('message', { origin: 'https://evil.example', data: { type: 'soldsolo-design', key: 'coastal' } }));
        });
        expect(screen.getByRole('radio', { name: /Classic/ })).toBeChecked();
    });
});
