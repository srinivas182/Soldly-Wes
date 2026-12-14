import { render } from '@testing-library/react';
import axe from 'axe-core';
import { type ReactElement } from 'react';
import { describe, expect, it, vi } from 'vitest';

import Agents from './agents';
import Appraisal from './appraisal';
import Pricing from './pricing';
import Search from './search';
import Sell from './sell';
import SellItYourself from './sell-it-yourself';
import SellWay from './sell-way';
import Start from './start';
import Websites from './websites';

vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    router: { get: vi.fn(), post: vi.fn() },
    usePage: () => ({
        props: {
            auth: { user: null },
            siteTheme: null,
            siteMenu: null,
            flash: {},
            turnstileSiteKey: null,
            brand: {
                name: 'SoldSolo',
                houseUrl: 'https://homes.soldsolo.com.au',
                platformUrl: 'https://soldsolo.com.au',
                mainPages: ['agents', 'sell', 'websites', 'pricing', 'join'],
            },
        },
    }),
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

const card = {
    id: 'a1',
    url: 'https://harbour.soldsolo.com.au/property/manly-a1?from=main',
    address: '12 Harbour St, Manly',
    suburb: 'Manly',
    headline: 'Sunny home',
    price: '$1,500,000',
    status: 'active',
    status_label: 'For sale',
    type: 'House',
    beds: 3,
    baths: 2,
    cars: 1,
    land: null,
    photo: null,
    photo_altered: false,
    listed_by: 'Harbour Realty',
};
const agent = {
    id: 1,
    url: '/agent/1-sam',
    name: 'Sam Reid',
    title: 'Sales agent',
    photo: null,
    agency: 'Harbour Realty',
    agency_url: '/agencies/harbour',
    licence_checked: true,
    areas: ['Manly'],
    for_sale: 2,
    sold: 4,
    rating: 4.8,
    reviews: 6,
};
const pkg = {
    slug: 'essentials',
    name: 'Essentials',
    summary: 'x',
    price_cents: 85000,
    is_addon: false,
    billing_note: '',
    features: ['Listed until sold'],
    highlighted: true,
};
const plan = {
    slug: 'pro',
    name: 'Pro',
    summary: 'x',
    monthly_price_cents: 22900,
    yearly_price_cents: 229000,
    features: ['Website'],
    highlighted: false,
};
const results = { data: [card], total: 1, current: 1, last: 1, prev: null, next: null };

const pages: [string, ReactElement][] = [
    [
        'buy',
        <Search key="buy" mode="buy" title="Homes for sale" filters={{}} results={results} propertyTypes={{ house: 'House' }} alertsUrl={null} />,
    ],
    ['find an agent', <Agents key="agents" filters={{ place: 'Manly', name: '' }} agents={[agent]} maxPicks={3} />],
    [
        'appraisal',
        <Appraisal
            key="appraisal"
            agents={[agent]}
            agency={null}
            timings={{ now: 'As soon as possible' }}
            propertyTypes={{ house: 'House' }}
            maxPicks={3}
            consent="Share my details."
            consentMatch="Share my details with three."
            places={3}
        />,
    ],
    ['sell', <Sell key="sell" privateFrom={850} houseUrl="https://homes.soldsolo.com.au" />],
    [
        'sell privately',
        <SellWay
            key="way"
            way="assisted"
            packages={[pkg]}
            tasks={[{ key: 'negotiate', label: 'Negotiate offers', help: 'x' }]}
            houseUrl="https://homes.soldsolo.com.au"
        />,
    ],
    [
        'pricing',
        <Pricing key="pricing" plans={[plan]} comparison={[{ area: 'For agents', title: 'Paid ads', ai: false, plans: { [plan.slug]: true } }]} />,
    ],
    ['sell it yourself', <SellItYourself key="sell-it-yourself" packages={[pkg]} houseUrl="https://homes.soldsolo.com.au" />],
    ['join', <Start key="join" houseUrl="https://homes.soldsolo.com.au" />],
    ['websites', <Websites key="websites" plans={[plan]} />],
];

describe('Main site accessibility (WCAG 2.2 AA checks axe can run without a browser)', () => {
    it.each(pages)('%s has no problems', async (_name, page) => {
        const { container } = render(page);
        const result = await axe.run(container, {
            runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] },
            rules: { 'color-contrast': { enabled: false } }, // needs a real browser to measure colours
        });
        expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
    });
});
