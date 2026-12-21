import { type CSSProperties } from 'react';

/**
 * Each ready-made template's design (Sprint 30.7b): fonts, colours, shapes and spacing. The
 * agency's brand colour still drives the main buttons; the look sets everything around it.
 */
export interface Look {
    heading: { key: string; css: string };
    body?: { key: string; css: string };
    accent: string;
    surface: string;
    dark: string;
    darkText: string;
    radius: string;
    eyebrowCase: 'none' | 'uppercase';
    headingWeight: number;
    headingTracking: string;
}

const serif = (key: string, name: string) => ({ key, css: `"Brand ${name}", ui-serif, Georgia, serif` });
const sans = (key: string, name: string) => ({ key, css: `"Brand ${name}", ui-sans-serif, system-ui, sans-serif` });

export const LOOKS: Record<string, Look> = {
    classic: {
        heading: serif('crimson-text', 'Crimson Text'),
        accent: '#b08d57',
        surface: '#f5f1ea',
        dark: '#14213d',
        darkText: '#ffffff',
        radius: '0.875rem',
        eyebrowCase: 'uppercase',
        headingWeight: 700,
        headingTracking: '-0.01em',
    },
    modern: {
        heading: sans('poppins', 'Poppins'),
        accent: '#ff5a36',
        surface: '#f4f4f5',
        dark: '#0b0b0f',
        darkText: '#ffffff',
        radius: '0.5rem',
        eyebrowCase: 'uppercase',
        headingWeight: 700,
        headingTracking: '-0.035em',
    },
    coastal: {
        heading: sans('poppins', 'Poppins'),
        accent: '#2a9d8f',
        surface: '#f3eee3',
        dark: '#0f3b57',
        darkText: '#ffffff',
        radius: '1.75rem',
        eyebrowCase: 'none',
        headingWeight: 600,
        headingTracking: '-0.02em',
    },
    prestige: {
        heading: serif('cardo', 'Cardo'),
        accent: '#c8a96a',
        surface: '#f7f4ee',
        dark: '#0d0d0d',
        darkText: '#f7f4ee',
        radius: '0rem',
        eyebrowCase: 'uppercase',
        headingWeight: 400,
        headingTracking: '0',
    },
    rural: {
        heading: sans('fira-sans', 'Fira Sans'),
        accent: '#b5813a',
        surface: '#f1eee4',
        dark: '#233a2a',
        darkText: '#f6f2e7',
        radius: '0.75rem',
        eyebrowCase: 'uppercase',
        headingWeight: 700,
        headingTracking: '-0.015em',
    },
    rentals: {
        heading: sans('poppins', 'Poppins'),
        accent: '#0fa3a3',
        surface: '#eef6f6',
        dark: '#123c46',
        darkText: '#ffffff',
        radius: '1.25rem',
        eyebrowCase: 'none',
        headingWeight: 600,
        headingTracking: '-0.02em',
    },
    // Sprint 51.7: four more agency designs.
    urban: {
        heading: { key: 'inter', css: 'Inter, ui-sans-serif, system-ui, sans-serif' },
        accent: '#7c3aed',
        surface: '#f2f2f0',
        dark: '#0a0a0a',
        darkText: '#ffffff',
        radius: '0rem',
        eyebrowCase: 'uppercase',
        headingWeight: 800,
        headingTracking: '-0.05em',
    },
    boutique: {
        heading: serif('crimson-text', 'Crimson Text'),
        accent: '#a8522f',
        surface: '#fbf5ee',
        dark: '#3b2a22',
        darkText: '#fbf5ee',
        radius: '1.25rem',
        eyebrowCase: 'none',
        headingWeight: 600,
        headingTracking: '-0.015em',
    },
    family: {
        heading: sans('poppins', 'Poppins'),
        accent: '#b45309',
        surface: '#fff8ec',
        dark: '#1e3a5f',
        darkText: '#ffffff',
        radius: '1.5rem',
        eyebrowCase: 'none',
        headingWeight: 700,
        headingTracking: '-0.03em',
    },
    newhomes: {
        heading: sans('fira-sans', 'Fira Sans'),
        accent: '#0e7490',
        surface: '#f0f4f8',
        dark: '#0b2545',
        darkText: '#ffffff',
        radius: '0.5rem',
        eyebrowCase: 'uppercase',
        headingWeight: 700,
        headingTracking: '-0.02em',
    },
    // Sprint 51.8: agents' own templates.
    'agent-curve': {
        heading: sans('poppins', 'Poppins'),
        accent: '#e76f51',
        surface: '#f7f2ec',
        dark: '#1d3557',
        darkText: '#ffffff',
        radius: '2rem',
        eyebrowCase: 'none',
        headingWeight: 600,
        headingTracking: '-0.03em',
    },
    'agent-split': {
        heading: sans('poppins', 'Poppins'),
        accent: '#2563eb',
        surface: '#f3f5f9',
        dark: '#0f172a',
        darkText: '#ffffff',
        radius: '0.75rem',
        eyebrowCase: 'uppercase',
        headingWeight: 700,
        headingTracking: '-0.04em',
    },
    'agent-editorial': {
        heading: serif('crimson-text', 'Crimson Text'),
        accent: '#9a6b3f',
        surface: '#f6f1e9',
        dark: '#2b2622',
        darkText: '#f6f1e9',
        radius: '0.25rem',
        eyebrowCase: 'uppercase',
        headingWeight: 600,
        headingTracking: '-0.01em',
    },
    'agent-dark': {
        heading: serif('cardo', 'Cardo'),
        accent: '#d4af6a',
        surface: '#f4f1ea',
        dark: '#0c0c0e',
        darkText: '#f4f1ea',
        radius: '0rem',
        eyebrowCase: 'uppercase',
        headingWeight: 400,
        headingTracking: '0.01em',
    },
    'agent-minimal': {
        heading: sans('fira-sans', 'Fira Sans'),
        accent: '#111827',
        surface: '#fafafa',
        dark: '#111827',
        darkText: '#ffffff',
        radius: '1rem',
        eyebrowCase: 'none',
        headingWeight: 600,
        headingTracking: '-0.025em',
    },
    'agent-card': {
        heading: sans('poppins', 'Poppins'),
        accent: '#0d9488',
        surface: '#eef7f5',
        dark: '#134e4a',
        darkText: '#ffffff',
        radius: '1.5rem',
        eyebrowCase: 'none',
        headingWeight: 700,
        headingTracking: '-0.03em',
    },
};

/** CSS variables for a page; the plain builder look when there is none. */
export function lookStyle(look: string | undefined | null): CSSProperties {
    const l = look ? LOOKS[look] : undefined;
    return {
        '--look-accent': l?.accent ?? 'var(--site-primary)',
        '--look-surface': l?.surface ?? '#f6f4ef',
        '--look-dark': l?.dark ?? 'var(--site-primary)',
        '--look-dark-text': l?.darkText ?? 'var(--site-primary-text)',
        '--look-radius': l?.radius ?? '1.5rem',
        '--look-eyebrow-case': l?.eyebrowCase ?? 'none',
        '--look-heading-weight': String(l?.headingWeight ?? 700),
        '--look-heading-tracking': l?.headingTracking ?? '-0.02em',
        ...(l ? { '--site-heading': l.heading.css } : {}),
    } as CSSProperties;
}
