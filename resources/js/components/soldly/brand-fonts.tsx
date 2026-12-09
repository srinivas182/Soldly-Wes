import { type CSSProperties } from 'react';

/** A brand resolved on the server (BrandKits::resolve → Brand::toArray). */
export type BrandData = {
    name: string;
    primary: string;
    secondary: string | null;
    accent: string | null;
    colour: string;
    text_on: string;
    logo_url: string | null;
    logo_reversed_url: string | null;
    icon_url: string | null;
    heading_font: string;
    body_font: string;
    heading_css: string;
    body_css: string;
    legal: string[];
    disclaimer: string | null;
    tagline: string | null;
};

/** The brand's heading and body fonts, for BrandFontFaces. */
export function brandFontList(brand: { heading_font: string; heading_css: string; body_font: string; body_css: string }) {
    return [
        { key: brand.heading_font, css: brand.heading_css },
        { key: brand.body_font, css: brand.body_css },
    ];
}

/** Page style in the brand's body font, with --brand-heading for headings. */
export function brandFontStyle(brand?: { heading_css: string; body_css: string } | null): CSSProperties | undefined {
    return brand ? ({ fontFamily: brand.body_css, '--brand-heading': brand.heading_css } as CSSProperties) : undefined;
}

/** "Brand Poppins" from '"Brand Poppins", ui-sans-serif, sans-serif'. */
export function familyFromCss(css: string): string {
    return css.split(',')[0].trim().replace(/^"|"$/g, '');
}

/** The web font files for a font key; Inter is the site's own font and needs none. */
export function fontFiles(key: string): { regular: string; bold: string } | null {
    if (!key || key === 'inter' || !/^[a-z-]+$/.test(key)) {
        return null;
    }
    return { regular: `/brand-fonts/${key}-Regular.ttf`, bold: `/brand-fonts/${key}-Bold.ttf` };
}

/** @font-face rules for the brand's fonts, so pages and previews show them. */
export function BrandFontFaces({ fonts }: { fonts: { key: string; css: string }[] }) {
    const seen = new Set<string>();
    const rules = fonts
        .filter((f) => {
            if (seen.has(f.key)) {
                return false;
            }
            seen.add(f.key);
            return fontFiles(f.key) !== null;
        })
        .map((f) => {
            const files = fontFiles(f.key)!;
            const family = familyFromCss(f.css);
            return (
                `@font-face{font-family:"${family}";src:url(${files.regular}) format("truetype");font-weight:400;font-display:swap}` +
                `@font-face{font-family:"${family}";src:url(${files.bold}) format("truetype");font-weight:700;font-display:swap}`
            );
        })
        .join('');

    return rules ? <style>{rules}</style> : null;
}
