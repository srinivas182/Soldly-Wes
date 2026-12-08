import { describe, expect, it } from 'vitest';

import { contrastRatio, readableTextOn } from './brand';

describe('brand colours', () => {
    it('calculates WCAG contrast', () => {
        expect(contrastRatio('#000000', '#ffffff')).toBeCloseTo(21, 0);
        expect(contrastRatio('#ffffff', '#ffffff')).toBeCloseTo(1, 5);
    });

    it('uses white text on dark brand colours and dark text on light ones', () => {
        expect(readableTextOn('#1E3A5F')).toBe('#ffffff');
        expect(readableTextOn('#1F5C4A')).toBe('#ffffff');
        expect(readableTextOn('#F5C518')).toBe('#10241f');
        expect(readableTextOn('#8FD3FE')).toBe('#10241f');
    });
});
