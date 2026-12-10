import { SVGAttributes } from 'react';

/** Soldly's mark (a house in a green tile) for sign-in pages. Replaces the starter kit's logo. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <rect width="32" height="32" rx="8" style={{ fill: 'var(--color-brand-green, #1f5a46)' }} />
            <path
                d="M9 14.5 16 9l7 5.5V23a1 1 0 0 1-1 1h-3.5v-5h-5v5H10a1 1 0 0 1-1-1z"
                style={{ fill: 'none', stroke: '#fff', strokeWidth: 1.8, strokeLinejoin: 'round' }}
            />
        </svg>
    );
}
