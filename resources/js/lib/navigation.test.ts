import { describe, expect, it } from 'vitest';

import { collapsibleAreas, currentHref, isCurrent, navigation } from './navigation';

describe('navigation', () => {
    it('marks the area home as current only on an exact match', () => {
        expect(isCurrent('/agency', '/agency')).toBe(true);
        expect(isCurrent('/agency', '/agency?tab=1')).toBe(true);
        expect(isCurrent('/agency', '/agency/listings')).toBe(false);
    });

    it('marks sub-pages as current inside their section', () => {
        expect(isCurrent('/agency/listings', '/agency/listings/abc')).toBe(true);
        expect(isCurrent('/admin/design-system', '/admin/design-system')).toBe(true);
    });

    it('gives every area a menu of at most 16 items (grouped menus more: agency 24, agent 23, admin 38 with Private selling, Sprint 69.5), each with a title and link', () => {
        for (const [area, groups] of Object.entries(navigation)) {
            const items = groups.flatMap((group) => group.items);
            // Grouped menus: admin's Platform group (28.1) and Website requests, agency's Website changes (30.4).
            // 19 Dec 2026: every head office page is in the admin menu, in five groups (testers could not find them).
            // Sprint 48.12: agency items can be for some roles only, so count what each role sees.
            for (const role of area === 'agency' ? ['principal', 'admin', 'assistant'] : ['any']) {
                const seen = items.filter((item) => !item.roles || item.roles.includes(role));
                expect(seen.length).toBeLessThanOrEqual(area === 'admin' ? 38 : area === 'agency' ? 24 : area === 'agent' ? 23 : 16); // Sprint 63.2: socialrealestate.ai for agents; Sprint 50.4: New leads for agents and agencies; 51.5: My plan for agents; 53.3: Help and learning moved into the menu
            }
            for (const item of items) {
                expect(item.title).not.toBe('');
                expect(item.href.startsWith('/')).toBe(true);
            }
        }
    });

    it('groups HQ into eight groups that open and close (Sprint 59.1; Private selling, Sprint 69.5)', () => {
        expect(navigation.admin.map((g) => g.title)).toEqual([
            'Today',
            'Customers',
            'Private selling',
            'Money',
            'Trust',
            'Product',
            'Website and growth',
            'Platform',
        ]);
        const selling = navigation.admin.find((g) => g.title === 'Private selling')!.items;
        expect(selling.filter((i) => i.count).map((i) => i.count)).toEqual([
            'privateListings',
            'privateAssisted',
            'privateQuestions',
            'privateFollowUp',
            'privatePortals',
        ]);
        expect(selling.filter((i) => i.superAdminOnly).map((i) => i.title)).toEqual(['Orders and refunds', 'Packages and lead fee']);
        expect(collapsibleAreas).toContain('admin');
    });

    it('links every head office page from the admin menu or the Billing and payments tabs', async () => {
        const { ADMIN_MONEY_TABS } = await import('@/components/soldly/admin-money-tabs');
        const hrefs = [...navigation.admin.flatMap((g) => g.items.map((i) => i.href)), ...ADMIN_MONEY_TABS.map((t) => t.href)];
        for (const page of [
            '/admin/agent-tools',
            '/admin/academy',
            '/admin/rewards',
            '/admin/developers',
            '/admin/cells',
            '/admin/phone-apps',
            '/admin/revenue',
            '/admin/ai-assistants',
            '/admin/payments-report',
            '/admin/pay-later',
            '/admin/sre-statement',
            '/admin/partner-statements',
            '/admin/partners',
            '/admin/ads',
        ]) {
            expect(hrefs).toContain(page);
        }
    });

    it('has no private-sale pages in the HQ menu, as Soldly sells to agencies only (Sprint 52.1)', () => {
        const hrefs = navigation.admin.flatMap((g) => g.items.map((i) => i.href));
        expect(hrefs).not.toContain('/admin/approvals');
        expect(hrefs).not.toContain('/admin/listings');
        expect(hrefs).not.toContain('/admin/storefront');
    });
});

describe('Solo agents (Sprint 69.2)', () => {
    it('marks the team pages so a solo agent, who has no team, does not see them', () => {
        const items = navigation.agency.flatMap((g) => g.items);
        expect(items.filter((i) => i.teamOnly).map((i) => i.href)).toEqual(['/agency/approvals', '/agency/team']);
    });
});

describe('The lit menu item (retest 31 Dec 2026)', () => {
    const agency = navigation.agency.flatMap((g) => g.items);
    const lit = (path: string) => agency.find((i) => i.href === currentHref(agency, path))?.title;

    it('keeps Brand and marketing lit on its tabs at other addresses', () => {
        expect(lit('/agency/appraisal-qr')).toBe('Brand and marketing');
        expect(lit('/agency/newsletters')).toBe('Brand and marketing');
        expect(lit('/agency/ads')).toBe('Brand and marketing');
        expect(lit('/agency/marketing/social')).toBe('Brand and marketing');
    });

    it('does the same for Portals, Website, Team, Get Help, Pipeline and Settings', () => {
        expect(lit('/agency/portal-health')).toBe('Portals and integrations');
        expect(lit('/agency/import')).toBe('Portals and integrations');
        expect(lit('/agency/website-builder')).toBe('Website');
        expect(lit('/agency/earnings')).toBe('Team');
        expect(lit('/agency/reviews')).toBe('Get Help');
        expect(lit('/agency/listings')).toBe('Pipeline and listings');
        expect(lit('/settings/password')).toBe('Settings');
    });

    it('lights only the nearer item when two could claim a page', () => {
        expect(lit('/agency/website/requests')).toBe('Website changes');
        expect(lit('/agency/website')).toBe('Website');
        expect(currentHref(agency, '/agency/nothing-here')).toBeNull();
    });

    it('covers every tab of every tab bar, so a new tab cannot lose its menu item', async () => {
        const { marketingTabs } = await import('@/components/soldly/marketing-tabs');
        const { TEAM_TABS } = await import('@/components/soldly/team-tabs');
        const { helpTabs } = await import('@/components/soldly/link-tabs');
        const integration = [
            '/agency/connect-socialrealestate',
            '/agency/portals',
            '/agency/portal-health',
            '/agency/feeds',
            '/agency/crm',
            '/agency/api',
            '/agency/import',
        ];
        for (const href of [
            ...marketingTabs.map((t) => t.href),
            ...TEAM_TABS.map((t) => t.href),
            ...helpTabs(true).map((t) => t.href),
            ...integration,
        ]) {
            expect(currentHref(agency, href), href).not.toBeNull();
        }
    });

    it('lights Listing Studio for a listing open in the Studio, and Legal for its documents (Sprint 71.8)', () => {
        const items = navigation.seller.flatMap((g) => g.items);
        expect(currentHref(items, '/seller/listings/01mb3f4ep7dend64x3651pnccy/edit')).toBe('/seller/studio');
        expect(currentHref(items, '/seller/listings/01mb3f4ep7dend64x3651pnccy/legal')).toBe('/seller/documents');
        expect(currentHref(items, '/seller')).toBe('/seller');
        expect(isCurrent('/seller/listings/*/edit', '/seller/listings/abc/editor')).toBe(false);
    });
});
