import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Appraisal from './appraisal';

const post = vi.fn();
const state: { data: Record<string, unknown> } = { data: {} };
vi.mock('@inertiajs/react', async (orig) => {
    const react = await import('react');
    return {
        ...(await orig<typeof import('@inertiajs/react')>()),
        useForm: (initial: Record<string, unknown>) => {
            const [data, set] = react.useState(initial);
            state.data = data;
            return {
                data,
                errors: {},
                processing: false,
                setData: (key: string, value: unknown) => set((d) => ({ ...d, [key]: value })),
                post: (url: string) => post(url, state.data),
            };
        },
        usePage: () => ({
            props: {
                auth: { user: null },
                siteTheme: null,
                siteMenu: null,
                brand: { name: 'SoldSolo', houseUrl: '', mainPages: [] },
                turnstileSiteKey: null,
            },
        }),
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    };
});
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

const agent = (id: number, name: string) => ({
    id,
    url: '',
    name,
    title: null,
    photo: null,
    agency: 'Harbour Realty',
    agency_url: null,
    licence_checked: false,
    areas: [],
    for_sale: 0,
    sold: 0,
    rating: null,
    reviews: 0,
});
const props = {
    agents: [agent(1, 'Sam'), agent(2, 'Aisha')],
    agency: null,
    timings: { now: 'As soon as possible' },
    propertyTypes: { house: 'House' },
    maxPicks: 3,
    consent: 'Share my details with the agents (or agency) I picked.',
    consentMatch: 'Share my details with up to three agents who cover my suburb and accept my request first.',
    places: 3,
};

describe('Appraisal request', () => {
    it('sends to the agents still picked, with the owner’s consent', () => {
        render(<Appraisal {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Remove Aisha' }));
        expect(screen.getByRole('link', { name: 'Add another agent (up to 3)' })).toHaveAttribute('href', '/agents?picked=1');
        fireEvent.change(screen.getByLabelText('Street address'), { target: { value: '7 Elm Court' } });
        fireEvent.change(screen.getByLabelText('Suburb and postcode'), { target: { value: 'Manly 2095' } });
        fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Kate' } });
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'kate@example.com' } });
        fireEvent.click(screen.getByLabelText(/Share my details/));
        fireEvent.click(screen.getByRole('button', { name: 'Send my request' }));
        expect(post).toHaveBeenCalledWith('/appraisal', expect.objectContaining({ agents: [1], address: '7 Elm Court', consent: true }));
    });

    it('with nobody picked, the owner chooses agents who cover the suburb (Sprint 71.6)', () => {
        render(<Appraisal {...props} agents={[]} />);
        expect(screen.getByText('Choose local agents who cover your suburb')).toBeInTheDocument();
        expect(screen.getByText(/choose up to 3 agents\. Only the agents you choose are told\./)).toBeInTheDocument();
        expect(screen.getByText(/The first 3 to accept get your details/)).toBeInTheDocument();
        expect(screen.getByLabelText(/accept my request first/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Send my request' })).not.toBeDisabled();
        expect(screen.getByRole('link', { name: 'Or pick agents yourself' })).toHaveAttribute('href', '/agents');
    });

    it("fills in a signed-in seller's home and mobile (Sprint 71.7)", () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(JSON.stringify({ suburb: 'Manly NSW 2095', agents: [] })));
        render(
            <Appraisal
                {...props}
                agents={[]}
                prefill={{ address: '7 Elm Court', suburb: 'Manly NSW 2095', property_type: 'house', phone: '0412 600 700' }}
            />,
        );
        expect(screen.getByLabelText('Street address')).toHaveValue('7 Elm Court');
        expect(screen.getByLabelText('Phone (optional)')).toHaveValue('0412 600 700');
        expect(screen.queryByText('Start typing and pick your address, or fill in the boxes below.')).not.toBeInTheDocument();
    });
});
