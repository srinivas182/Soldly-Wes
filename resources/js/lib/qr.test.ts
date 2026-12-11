import { describe, expect, it } from 'vitest';

import { qrMatrix, qrSvg } from './qr';

// Decoding was checked with OpenCV's QR detector for versions 1, 5, 9 and 15 when this was written.
describe('qrMatrix', () => {
    it('picks the smallest size that fits', () => {
        expect(qrMatrix('HELLO')).toHaveLength(21); // version 1
        expect(qrMatrix('https://harbour-realty.stores.soldsolo.com.au/register?utm_source=qr')).toHaveLength(37); // version 5
        expect(qrMatrix(`https://a.b/${'y'.repeat(400)}`)).toHaveLength(77); // version 15, several blocks
    });

    it('draws the three finder patterns and the dark module', () => {
        const m = qrMatrix('https://example.com');
        const n = m.length;
        for (const [x, y] of [
            [0, 0],
            [n - 7, 0],
            [0, n - 7],
        ]) {
            expect(m[y][x]).toBe(true);
            expect(m[y + 1][x + 1]).toBe(false);
            expect(m[y + 3][x + 3]).toBe(true);
        }
        expect(m[n - 8][8]).toBe(true);
    });

    it('is deterministic and refuses text that cannot fit', () => {
        expect(qrMatrix('same')).toEqual(qrMatrix('same'));
        expect(() => qrMatrix('x'.repeat(2000))).toThrow();
    });
});

describe('qrSvg', () => {
    it('renders an accessible SVG with a quiet zone', () => {
        const svg = qrSvg('HELLO', 'QR code for <sign-up>');
        expect(svg).toContain('viewBox="0 0 29 29"');
        expect(svg).toContain('aria-label="QR code for sign-up"');
        expect(svg).toContain('role="img"');
    });
});
