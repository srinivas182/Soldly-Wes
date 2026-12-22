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
                setError: vi.fn(),
                clearErrors: vi.fn(),
            };
        },
    };
});
vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

import Join, { toAddress } from './join';

/** The agency details every sign-up needs (Sprint 53.2). */
function fillAgency() {
    fireEvent.change(screen.getByLabelText(/^ABN/), { target: { value: '51 824 753 556' } });
    fireEvent.change(screen.getByLabelText(/^Agency licence number/), { target: { value: 'ABC-12345' } });
    fireEvent.change(screen.getByLabelText(/^State/), { target: { value: 'NSW' } });
    fireEvent.change(screen.getByLabelText(/^Office phone/), { target: { value: '02 9000 0000' } });
    fireEvent.click(screen.getByLabelText(/terms/i));
}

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
        expect(screen.getAllByText('$546.70').length).toBeGreaterThan(0);
        expect(screen.getByText('Before GST')).toBeInTheDocument(); // the summary shows each part (Sprint 53.2)
        expect(screen.getByText(/realestate.com.au and Domain listing fees/)).toBeInTheDocument();

        // 2. The address: taken, then the suggestion is used.
        fireEvent.click(screen.getByRole('button', { name: /Next: Your web address/ }));
        fireEvent.change(screen.getByLabelText(/^Agency name/), { target: { value: 'Northbank' } });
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

        // 4. Start: nothing is sent until the required fields are filled (Sprint 53.2).
        fireEvent.click(screen.getByRole('button', { name: 'Start my free trial' }));
        expect(post).not.toHaveBeenCalled();
        fillAgency();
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
        fireEvent.change(screen.getByLabelText(/^Agency name/), { target: { value: 'Northbank' } });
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

    it('emails a code before the account is made, and sends it with the form (Sprint 53.2)', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const fetchMock = vi.fn(async (url: string) =>
            url === '/agencies/join/email-code'
                ? { ok: true, json: async () => ({ sent: true, minutes: 15, test_code: true }) }
                : { ok: true, json: async () => ({ slug: 'northbank-2', available: true, reason: null, suggestion: 'northbank-2' }) },
        );
        globalThis.fetch = fetchMock as unknown as typeof fetch;
        render(
            <Join
                plans={[plan]}
                selectedPlan="pro"
                interval="month"
                states={['NSW']}
                abnLookup={false}
                signedIn={false}
                templates={templates}
                addressBase="soldsolo.com.au"
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Next: Your web address/ }));
        fireEvent.change(screen.getByLabelText(/^Agency name/), { target: { value: 'Northbank 2' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(400);
        });
        expect(await screen.findByText(/northbank-2.soldsolo.com.au is available/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Your website/ }));
        fireEvent.click(screen.getByRole('radio', { name: /Coastal/ }));
        fireEvent.click(screen.getByRole('button', { name: /Next: Agency and you/ }));

        fillAgency();
        fireEvent.change(screen.getByLabelText(/^Your name/), { target: { value: 'Pat' } });
        fireEvent.change(screen.getByLabelText(/^Work email/), { target: { value: 'pat@northbank.com.au' } });
        fireEvent.change(screen.getByLabelText(/^Password/), { target: { value: 'a-long-Passw0rd!' } });
        fireEvent.change(screen.getByLabelText(/^Confirm password/), { target: { value: 'a-long-Passw0rd!' } });

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Email me a code' }));
        });
        expect(fetchMock).toHaveBeenCalledWith('/agencies/join/email-code', expect.objectContaining({ method: 'POST' }));
        expect(await screen.findByText('Test site: you can also enter 123456.')).toBeInTheDocument();
        expect(post).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText(/^6-digit code/), { target: { value: '123456' } });
        fireEvent.click(screen.getByRole('button', { name: 'Start my free trial' }));
        expect(post).toHaveBeenCalledWith('/agencies/join', expect.objectContaining({ email: 'pat@northbank.com.au', email_code: '123456' }));
        vi.useRealTimers();
    });

    it('lets the agency choose that each agent pays their own, with the agency fee alone in the total (Sprint 53.6)', () => {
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
        fireEvent.change(screen.getByLabelText('How many agents?'), { target: { value: '3' } });
        fireEvent.click(screen.getByRole('radio', { name: /Each agent pays their own/ }));
        expect(screen.queryByLabelText('How many agents?')).toBeNull();
        // $50 agency fee + 10% GST = $55; each agent pays $149 + GST themselves.
        expect(screen.getAllByText('$55').length).toBeGreaterThan(0);
        expect(screen.getByText(/agents pay their own/)).toBeInTheDocument();
        expect(screen.getByText(/Each agent pays \$149/)).toBeInTheDocument();
    });
});
