import { describe, expect, it, vi } from 'vitest';

import { handleInvalidResponse, TOO_MANY_TRIES } from './too-many-tries';

describe('too many tries (Sprint 26.3)', () => {
    it('replaces the 429 error page with a plain notice', () => {
        const preventDefault = vi.fn();

        expect(handleInvalidResponse({ preventDefault, detail: { response: { status: 429 } } })).toBe(true);
        expect(preventDefault).toHaveBeenCalled();
        expect(document.getElementById('too-many-tries')).toHaveTextContent(TOO_MANY_TRIES);
        expect(document.getElementById('too-many-tries')).toHaveAttribute('role', 'alert');
    });

    it('leaves other errors alone', () => {
        const preventDefault = vi.fn();

        expect(handleInvalidResponse({ preventDefault, detail: { response: { status: 500 } } })).toBe(false);
        expect(preventDefault).not.toHaveBeenCalled();
    });
});
