/**
 * The brand people read (Sprint 32.3). Pages are written with "SoldSolo" and "soldsolo.com.au";
 * at build time they become the brand set for this deployment (VITE_BRAND_NAME and
 * VITE_BRAND_DOMAIN, which the deploy workflow reads from the server's .env since Sprint 37.1).
 * The default name is Soldly (owner, 14 December 2026). Only page code is touched,
 * so code names, config keys and "Soldly" identifiers stay as they are.
 */
/* global process */
export default function brand() {
    const name = process.env.VITE_BRAND_NAME || 'Soldly';
    const domain = process.env.VITE_BRAND_DOMAIN || 'soldsolo.com.au';
    const active = name !== 'SoldSolo' || domain !== 'soldsolo.com.au';

    return {
        name: 'soldly-brand',
        enforce: 'pre',
        transform(code, id) {
            if (!active || !/\/resources\/js\/.*\.(tsx?|jsx?)$/.test(id) || /\.test\.tsx?$/.test(id)) {
                return null;
            }
            if (!code.includes('SoldSolo') && !code.includes('soldsolo.com.au')) {
                return null;
            }

            return { code: code.replaceAll('soldsolo.com.au', domain).replaceAll('SoldSolo', name), map: null };
        },
    };
}
