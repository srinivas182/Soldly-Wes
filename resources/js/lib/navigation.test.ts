import { describe, expect, it } from 'vitest';

import { isCurrent, navigation } from './navigation';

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

    it('gives every area a menu of at most 16 items (grouped menus more: agency 18, admin 20), each with a title and link', () => {
        for (const [area, groups] of Object.entries(navigation)) {
            const items = groups.flatMap((group) => group.items);
            // Grouped menus: admin's Platform group (28.1) and Website requests, agency's Website changes (30.4).
            expect(items.length).toBeLessThanOrEqual(area === 'admin' ? 20 : area === 'agency' ? 18 : 16);
            for (const item of items) {
                expect(item.title).not.toBe('');
                expect(item.href.startsWith('/')).toBe(true);
            }
        }
    });
});
