import { describe, expect, it } from 'vitest';

import { formatCents, formatDollars } from './money';

describe('money', () => {
    it('formats whole Australian dollars', () => {
        expect(formatDollars(850000)).toBe('$850,000');
        expect(formatCents(14900)).toBe('$149');
        expect(formatCents(0)).toBe('$0');
    });
});
