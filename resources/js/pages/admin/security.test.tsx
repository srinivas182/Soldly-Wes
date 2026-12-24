import { describe, expect, it } from 'vitest';

import { describe as describeRow, type SecurityRow } from './security';

const row = (details: Record<string, unknown>): SecurityRow => ({ id: 1, event: 'x', at: '2026-12-24T00:00:00Z', who: null, ip: null, details });

describe('HQ → Security (Sprint 62.2)', () => {
    it('reads each entry as a plain sentence', () => {
        expect(describeRow(row({ summary: '10 failed sign-ins to jess@example.com' }))).toBe('10 failed sign-ins to jess@example.com');
        expect(describeRow(row({ file: 'photo.php.jpg', detail: 'Files ending in .php can run as a program.' }))).toBe(
            'photo.php.jpg: Files ending in .php can run as a program.',
        );
        expect(describeRow(row({ device: 'Chrome on Mac' }))).toBe('Chrome on Mac');
        expect(describeRow(row({ email: 'kate@example.com' }))).toBe('kate@example.com');
        expect(describeRow(row({}))).toBe('');
    });
});
