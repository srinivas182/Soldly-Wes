import { describe, expect, it } from 'vitest';

import { type StorefrontInfo } from '@/types';

import { navFor, siteNav } from './storefront-layout';

const storefront = { has_results: false, has_team: true, is_house: false } as unknown as StorefrontInfo;

describe('agency website menu (Sprint 54.1, QA 22 Dec 2026)', () => {
    it('leaves out the old home page sections when the site is made in the website builder', () => {
        const built = navFor(storefront, true).map((i) => i.label);
        expect(built).toEqual(['Properties', 'Our team']);
        expect(navFor(storefront, false).map((i) => i.href)).toContain('/#pricing');
    });

    it('keeps one link per address and per name', () => {
        const nav = siteNav([
            { label: 'Properties', href: '/properties' },
            { label: 'Get in touch', href: '/contact-us' },
            { label: 'Contact', href: '/contact-us/' },
            { label: 'properties', href: '/homes' },
            { label: 'Selling', href: '/selling' },
        ]);
        expect(nav.map((i) => i.label)).toEqual(['Properties', 'Get in touch', 'Selling']);
    });
});
