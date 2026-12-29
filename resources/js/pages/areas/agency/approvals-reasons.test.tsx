import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ useForm: vi.fn(), usePage: () => ({ props: { flash: {} } }) }));

import { addReason } from './approvals';

describe('Send-back reasons in Approvals (Sprint 69.6)', () => {
    it('adds each common reason on its own line, once', () => {
        const one = addReason('', 'Photos are too dark or blurry.');
        expect(one).toBe('Photos are too dark or blurry.');
        const two = addReason(one, 'The price or price guide is missing.');
        expect(two).toBe('Photos are too dark or blurry.\nThe price or price guide is missing.');
        expect(addReason(two, 'Photos are too dark or blurry.')).toBe(two);
        expect(addReason('Please fix the title.  ', 'The description needs more detail.')).toBe(
            'Please fix the title.\nThe description needs more detail.',
        );
    });
});
