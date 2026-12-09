import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

(window as unknown as { __soldlyTest: boolean }).__soldlyTest = true;

const { SoldlyWidget, facts } = await import('./soldly-widget');

const config = {
    agency: 'Harbour Realty',
    brand: { colour: '#0B3D2E', accent: null, text_on: '#FFFFFF', font: 'Inter, sans-serif', font_url: null, logo_url: null },
    legal: ['Harbour Realty Pty Ltd · Licence 123456'],
    consent: 'Yes, Harbour Realty can email me about other homes I might like.',
    turnstile_site_key: null,
};
const cards = {
    data: [
        {
            id: 'l1',
            status: 'active',
            headline: '<b>Sunny</b>',
            address: '12 Harbour St, Manly',
            price: '$1,500,000',
            bedrooms: 3,
            bathrooms: 2,
            car_spaces: 1,
            photo: null,
            next_inspection: null,
        },
    ],
    page: 1,
    pages: 1,
    total: 1,
};
const listing = {
    data: {
        id: 'l1',
        status: 'active',
        headline: 'Sunny home',
        description: 'Timber floors.',
        price: { display: '$1,500,000' },
        address: { display: '12 Harbour St, Manly', latitude: -33.8, longitude: 151.28 },
        photos: [],
        documents_on_request: true,
        inspections: [{ id: '9', starts_at: '2027-02-01T00:00:00Z', ends_at: '2027-02-01T00:30:00Z', cancelled: false, places_left: 4 }],
    },
};

let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
        const u = new URL(url);
        expect(u.searchParams.get('key')).toBe('pk_live_x');
        const json =
            init?.method === 'POST'
                ? { message: 'Thanks. Your enquiry has gone to the agent.' }
                : u.pathname.endsWith('/config')
                  ? { data: config }
                  : u.pathname.endsWith('/listings')
                    ? cards
                    : listing;
        return { ok: true, status: 200, json: async () => json } as Response;
    });
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

const flush = () => new Promise((r) => setTimeout(r, 0));

describe('website widget', () => {
    it('lists homes in a shadow root, as text, with the licensee lines', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        await new SoldlyWidget(host, 'https://soldly.test/api/widget/v1', 'pk_live_x', 'listings', null).start();
        await flush();
        const root = host.shadowRoot as ShadowRoot;
        expect(root.textContent).toContain('$1,500,000');
        expect(root.textContent).toContain('3 bed · 2 bath · 1 car');
        expect(root.querySelector('b')).toBeNull();
        expect(root.textContent).toContain('Licence 123456');
        expect(root.querySelector('[role=search]')).not.toBeNull();
        expect(facts({ bedrooms: 2 })).toBe('2 bed');
    });

    it('opens a listing and sends an enquiry with the consent wording the agency set', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        const w = new SoldlyWidget(host, 'https://soldly.test/api/widget/v1', 'pk_live_x', 'listing', 'l1');
        await w.start();
        const root = host.shadowRoot as ShadowRoot;
        expect(root.textContent).toContain('Sunny home');
        expect(root.textContent).toContain(config.consent);
        expect(root.textContent).toContain('Send me the contract and documents');
        const form = root.querySelector('form[aria-label="Ask the agent"]') as HTMLFormElement;
        (form.querySelector('[name=name]') as HTMLInputElement).value = 'Bea';
        (form.querySelector('[name=email]') as HTMLInputElement).value = 'bea@buyer.test';
        (form.querySelector('[name=mkt]') as HTMLInputElement).checked = true;
        form.dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();
        await flush();
        const post = fetchMock.mock.calls.find((c) => (c[1] as RequestInit | undefined)?.method === 'POST');
        expect(post?.[0]).toContain('/enquiries?key=pk_live_x');
        expect(JSON.parse(String((post?.[1] as RequestInit).body))).toMatchObject({
            listing_id: 'l1',
            name: 'Bea',
            marketing: true,
            wants_documents: false,
        });
        expect(form.querySelector('[role=status]')?.textContent).toContain('Thanks');
    });
});
