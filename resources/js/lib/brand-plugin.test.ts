import { afterEach, describe, expect, it } from 'vitest';

declare const process: { env: Record<string, string | undefined> };

import brand from '../../../vite.brand.js';

type Plugin = { transform: (code: string, id: string) => { code: string } | null };

describe('Brand build plugin (Sprint 32.3)', () => {
    afterEach(() => {
        delete process.env.VITE_BRAND_NAME;
        delete process.env.VITE_BRAND_DOMAIN;
    });

    it('uses Soldly when no brand is set (Sprint 37.1), and changes nothing when the brand is the source name', () => {
        expect((brand() as Plugin).transform('const a = "SoldSolo";', '/app/resources/js/pages/x.tsx')?.code).toBe('const a = "Soldly";');
        process.env.VITE_BRAND_NAME = 'SoldSolo';
        expect((brand() as Plugin).transform('const a = "SoldSolo";', '/app/resources/js/pages/x.tsx')).toBeNull();
    });

    it('renames page code, but not tests or other files', () => {
        process.env.VITE_BRAND_NAME = 'Soldly';
        process.env.VITE_BRAND_DOMAIN = 'soldly.com.au';
        const plugin = brand() as Plugin;
        expect(plugin.transform('<p>Welcome to SoldSolo at soldsolo.com.au</p>', '/app/resources/js/pages/x.tsx')?.code).toBe(
            '<p>Welcome to Soldly at soldly.com.au</p>',
        );
        expect(plugin.transform('SoldSolo', '/app/resources/js/pages/x.test.tsx')).toBeNull();
        expect(plugin.transform('SoldSolo', '/app/node_modules/x/index.js')).toBeNull();
    });
});
