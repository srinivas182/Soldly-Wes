import { usePage } from '@inertiajs/react';
import { type CSSProperties } from 'react';

import { LOOKS, lookStyle } from '@/components/site/looks';
import { SiteSections, type SiteLive, type SiteSection } from '@/components/site/sections';
import { BrandFontFaces } from '@/components/soldly/brand-fonts';
import PlatformLayout from '@/layouts/platform-layout';
import StorefrontLayout from '@/layouts/storefront-layout';
import { readableTextOn } from '@/lib/brand';
import { type SharedData } from '@/types';

interface SitePageProps {
    page: { title: string; slug: string; home: boolean; sections: SiteSection[]; look?: string };
    live: SiteLive;
    preview: boolean;
    /** Sprint 51.11: a design previewed before signing up, to choose it from here. */
    design?: { key: string; name: string; agency: string } | null;
}

/** Sends the choice back to the sign-up page that opened this preview, or opens the sign-up with it. */
export function chooseDesign(key: string): void {
    const opener = window.opener as Window | null;
    if (opener && !opener.closed) {
        opener.postMessage({ type: 'soldsolo-design', key }, window.location.origin);
        window.close();
        return;
    }
    window.location.href = `/agencies/join?design=${encodeURIComponent(key)}`;
}

/**
 * A page made with the website builder (Sprint 19.4), in the site's own layout: SoldSolo's
 * platform site, SoldSolo's storefront or an agency storefront.
 */
export default function SitePage({ page, live, preview, design = null }: SitePageProps) {
    const { storefront, siteTheme } = usePage<SharedData>().props;
    // Storefronts use their own brand (Sprint 19.5); SoldSolo's platform site uses the builder theme.
    const primary = storefront ? (storefront.accent_color ?? storefront.primary_color) : (siteTheme?.primary ?? '#1f5c4a');
    const style = {
        '--site-primary': primary,
        '--site-primary-text': storefront ? readableTextOn(primary) : (siteTheme?.primary_text ?? readableTextOn(primary)),
        '--site-heading': storefront ? (storefront.fonts?.heading_css ?? 'inherit') : (siteTheme?.heading_css ?? 'inherit'),
        // The template's design (Sprint 30.7b): fonts, colours and shapes around the brand colour.
        ...lookStyle(page.look),
    } as CSSProperties;
    const look = page.look ? LOOKS[page.look] : undefined;

    const body = (
        <div style={style} data-look={page.look || undefined}>
            {look && <BrandFontFaces fonts={[look.heading]} />}
            {design ? (
                <div
                    role="region"
                    aria-label="Design preview"
                    className="bg-brand-ink sticky top-0 z-40 flex flex-wrap items-center justify-center gap-3 px-4 py-3 text-white"
                >
                    <p className="text-sm">
                        <strong>{design.name} design</strong>, filled in with {design.agency}. Your own homes, team, photos and words replace the
                        examples.
                    </p>
                    <a href="/agencies/join" className="min-h-10 rounded-full border border-white/40 px-4 py-2 text-sm font-semibold">
                        Back to sign-up
                    </a>
                    <button
                        type="button"
                        onClick={() => chooseDesign(design.key)}
                        className="text-brand-ink min-h-10 rounded-full bg-white px-4 text-sm font-semibold"
                    >
                        Choose this design
                    </button>
                </div>
            ) : (
                preview && (
                    <p role="status" className="sticky top-0 z-40 bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-950">
                        Preview of your draft. Visitors still see the published page.
                    </p>
                )
            )}
            <SiteSections sections={page.sections} live={live} editable={preview} />
        </div>
    );

    return storefront ? <StorefrontLayout title={page.title}>{body}</StorefrontLayout> : <PlatformLayout title={page.title}>{body}</PlatformLayout>;
}
