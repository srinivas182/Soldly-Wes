import { describe, expect, it } from 'vitest';

import { plural } from './plural';

describe('plural', () => {
    it('uses the singular for one and the plural otherwise', () => {
        expect(plural(1, 'licence')).toBe('1 licence');
        expect(plural(2, 'licence')).toBe('2 licences');
        expect(plural(0, 'agency', 'agencies')).toBe('0 agencies');
        expect(plural(1, 'agency', 'agencies')).toBe('1 agency');
    });
});
