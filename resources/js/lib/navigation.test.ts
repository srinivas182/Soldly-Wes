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

    it('gives every area a menu of at most 16 items, each with a title and link', () => {
        for (const groups of Object.values(navigation)) {
            const items = groups.flatMap((group) => group.items);
            expect(items.length).toBeLessThanOrEqual(16);
            for (const item of items) {
                expect(item.title).not.toBe('');
                expect(item.href.startsWith('/')).toBe(true);
            }
        }
    });
});
