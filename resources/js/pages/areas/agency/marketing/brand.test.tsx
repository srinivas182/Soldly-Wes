import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const get = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn(), get: (...a: unknown[]) => get(...a) },
        usePage: () => ({
            url: '/agency/marketing/brand',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T | ((d: T) => T), value?: unknown) =>
                    setState((d) => (typeof key === 'function' ? key(d) : { ...d, [key]: value })),
                post: (...args: unknown[]) => post(...args, data),
                processing: false,
                errors: {} as Record<string, string>,
            };
        },
    };
});

import { BrandFontFaces, familyFromCss, fontFiles } from '@/components/soldly/brand-fonts';

import BrandKitPage from './brand';

const brand = {
    name: 'Harbour Realty',
    primary: '#0B3D2E',
    secondary: null,
    accent: null,
    colour: '#0B3D2E',
    text_on: '#ffffff',
    logo_url: null,
    logo_reversed_url: null,
    icon_url: null,
    heading_font: 'inter',
    body_font: 'inter',
    heading_css: 'Inter, sans-serif',
    body_css: 'Inter, sans-serif',
    legal: ['Harbour Realty Pty Ltd'],
    disclaimer: null,
    tagline: null,
};

const kit = {
    id: 1,
    office_id: null,
    logo_url: null,
    logo_reversed_url: null,
    icon_url: null,
    hero_url: null,
    colours: { primary: '#0B3D2E', secondary: null, accent: null },
    heading_font: null,
    body_font: null,
    licensee_name: null,
    licence_number: null,
    abn: null,
    disclaimer: null,
    tone: null,
    avoid_words: null,
    tagline: null,
    locked: [] as string[],
    approve_headshots: false,
};

const fonts = [
    { key: 'inter', label: 'Inter', kind: 'Sans serif', css: 'Inter, sans-serif' },
    { key: 'poppins', label: 'Poppins', kind: 'Sans serif, geometric', css: '"Brand Poppins", sans-serif' },
];

function page(overrides: Record<string, unknown> = {}) {
    return render(
        <BrandKitPage
            kit={kit}
            brand={brand}
            office={null}
            offices={[]}
            officesAllowed={false}
            lockable={['logos', 'colours', 'fonts', 'legal', 'voice']}
            fonts={fonts}
            agency={{ name: 'Harbour Realty', phone: null, email: null }}
            pendingPhotos={[]}
            signatures={[{ user_id: 1, name: 'Pat Principal', html: '<table><tr><td>Pat Principal</td></tr></table>' }]}
            {...overrides}
        />,
    );
}

describe('brand kit page', () => {
    it('previews the kit live and saves it with files', () => {
        page();
        fireEvent.change(screen.getByLabelText('Body text'), { target: { value: 'poppins' } });
        fireEvent.change(screen.getByLabelText(/Disclaimer/), { target: { value: 'Believed accurate.' } });
        expect(screen.getAllByText('Believed accurate.').length).toBeGreaterThan(0);
        expect(screen.getByText('Brochure')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Save brand kit' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/marketing/brand',
            expect.objectContaining({ forceFormData: true }),
            expect.objectContaining({ body_font: 'poppins' }),
        );
    });

    it('says what logo files work best (Sprint 60.1)', () => {
        page();
        expect(screen.getByText('For the sharpest result')).toBeTruthy();
        expect(screen.getByText(/at least 600 pixels wide/)).toBeTruthy();
        expect(screen.getByText(/at least 512 × 512 pixels/)).toBeTruthy();
    });

    it('warns about colours that are hard to see', () => {
        page();
        fireEvent.change(screen.getAllByRole('textbox')[0], { target: { value: '#FFFF66' } });
        expect(screen.getByText(/hard to see against white or black|text in it uses/)).toBeTruthy();
    });

    it('greys out what head office has locked for an office', () => {
        page({
            office: { id: 4, name: 'Manly' },
            kit: { ...kit, office_id: 4, locked: ['legal'] },
            officesAllowed: true,
            offices: [{ id: 4, name: 'Manly' }],
        });
        expect(screen.getByText(/Locked by head office: legal details/)).toBeTruthy();
        expect((screen.getByLabelText('Licensee name') as HTMLInputElement).disabled).toBe(true);
        expect((screen.getByLabelText('Local tagline') as HTMLInputElement).disabled).toBe(false);
        fireEvent.change(screen.getByLabelText('Brand kit for'), { target: { value: '' } });
        expect(get).toHaveBeenCalledWith('/agency/marketing/brand', {});
    });

    it('shows every signature with a copy button', () => {
        page();
        expect(screen.getByRole('button', { name: 'Copy signature' })).toBeTruthy();
    });
});

describe('brand fonts', () => {
    it('loads font files only for bundled brand fonts', () => {
        expect(fontFiles('inter')).toBeNull();
        expect(fontFiles('../../x')).toBeNull();
        expect(fontFiles('poppins')?.bold).toBe('/brand-fonts/poppins-Bold.ttf');
        expect(familyFromCss('"Brand Poppins", ui-sans-serif')).toBe('Brand Poppins');
        const { container } = render(
            <BrandFontFaces
                fonts={[
                    { key: 'poppins', css: '"Brand Poppins", sans-serif' },
                    { key: 'inter', css: 'Inter' },
                ]}
            />,
        );
        expect(container.querySelector('style')?.textContent).toContain('font-family:"Brand Poppins"');
    });
});
