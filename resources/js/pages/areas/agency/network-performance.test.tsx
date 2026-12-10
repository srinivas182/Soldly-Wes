import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ useForm: vi.fn(), usePage: vi.fn(() => ({ props: {} })), router: {} }));

import { responseTime } from './network-performance';

describe('Network performance', () => {
    it('shows reply times plainly', () => {
        expect(responseTime(null)).toBe('not enough yet');
        expect(responseTime(42)).toBe('42 min');
        expect(responseTime(150)).toBe('3 h');
        expect(responseTime(60 * 24 * 2)).toBe('2 days');
    });
});
