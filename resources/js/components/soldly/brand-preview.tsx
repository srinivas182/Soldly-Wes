import { Home, QrCode } from 'lucide-react';

import { readableTextOn } from '@/lib/brand';

import { BrandFontFaces } from './brand-fonts';

export type PreviewBrand = {
    name: string;
    colour: string;
    secondary: string | null;
    accent: string | null;
    logo: string | null;
    logoReversed: string | null;
    headingKey: string;
    headingCss: string;
    bodyKey: string;
    bodyCss: string;
    legal: string[];
    disclaimer: string | null;
    tagline: string | null;
};

const sample = {
    headline: 'Light-filled family home near the beach',
    price: '$1,150,000 – $1,250,000',
    suburb: 'Seaview NSW 2088',
    facts: '4 bed · 2 bath · 2 car',
};

function Logo({ brand, onColour, className }: { brand: PreviewBrand; onColour: boolean; className: string }) {
    const src = onColour ? (brand.logoReversed ?? brand.logo) : brand.logo;
    if (src) {
        return <img src={src} alt="" className={`${className} w-auto object-contain`} />;
    }
    return (
        <span className={`inline-flex items-center gap-1.5 font-bold`} style={{ fontFamily: brand.headingCss }}>
            <Home className="size-4" aria-hidden="true" />
            {brand.name || 'Your agency'}
        </span>
    );
}

function Photo({ className }: { className: string }) {
    return <div className={`${className} bg-gradient-to-br from-[#c9d6cf] via-[#e8e0d2] to-[#b8c4cc]`} aria-hidden="true" />;
}

/**
 * The brand kit on a brochure, a social post, a signboard, an email and the storefront, drawn
 * live in the browser before saving (Sprint 12.1). Each is a small likeness, not the real piece.
 */
export function BrandPreview({ brand, device }: { brand: PreviewBrand; device: 'phone' | 'desktop' }) {
    const on = readableTextOn(brand.colour);
    const accent = brand.accent ?? brand.colour;
    const body = { fontFamily: brand.bodyCss };
    const heading = { fontFamily: brand.headingCss };

    return (
        <div className="space-y-4" style={body}>
            <BrandFontFaces
                fonts={[
                    { key: brand.headingKey, css: brand.headingCss },
                    { key: brand.bodyKey, css: brand.bodyCss },
                ]}
            />
            <figure className="border-brand-line overflow-hidden rounded-xl border bg-white">
                <figcaption className="text-brand-muted border-brand-line border-b px-3 py-1.5 text-xs">Storefront</figcaption>
                <div className={device === 'phone' ? 'mx-auto w-[280px]' : ''}>
                    <div className="flex items-center gap-2 px-3 py-2">
                        <Logo brand={brand} onColour={false} className="h-6" />
                        <span className="ml-auto rounded-full px-3 py-1 text-[11px] font-semibold" style={{ background: brand.colour, color: on }}>
                            See what it's worth
                        </span>
                    </div>
                    <div className={`grid gap-3 px-3 pb-3 ${device === 'desktop' ? 'grid-cols-2 items-center' : ''}`}>
                        <p className="text-lg leading-tight font-bold" style={heading}>
                            {brand.tagline || 'Local agents who know your street'}
                        </p>
                        <Photo className="aspect-[4/3] w-full rounded-lg" />
                    </div>
                </div>
            </figure>

            <div className="grid grid-cols-2 gap-4">
                <figure className="border-brand-line overflow-hidden rounded-xl border bg-white">
                    <figcaption className="text-brand-muted border-brand-line border-b px-3 py-1.5 text-xs">Brochure</figcaption>
                    <div className="aspect-[1/1.414] text-[8px]">
                        <Photo className="h-[42%] w-full" />
                        <div className="space-y-1 p-2">
                            <p className="text-[10px] leading-tight font-bold" style={heading}>
                                {sample.headline}
                            </p>
                            <p className="font-bold" style={{ color: brand.colour }}>
                                {sample.price}
                            </p>
                            <p>{sample.facts}</p>
                            <div className="grid grid-cols-3 gap-1 pt-1">
                                <Photo className="aspect-[4/3]" />
                                <Photo className="aspect-[4/3]" />
                                <Photo className="aspect-[4/3]" />
                            </div>
                        </div>
                        <div className="mt-auto flex items-end justify-between px-2 py-1.5" style={{ background: brand.colour, color: on }}>
                            <span className="leading-tight">
                                {brand.legal[0] ?? brand.name}
                                {brand.disclaimer && <span className="block opacity-80">{brand.disclaimer.slice(0, 60)}</span>}
                            </span>
                            <QrCode className="size-5" aria-hidden="true" />
                        </div>
                    </div>
                </figure>

                <figure className="border-brand-line overflow-hidden rounded-xl border bg-white">
                    <figcaption className="text-brand-muted border-brand-line border-b px-3 py-1.5 text-xs">Social post</figcaption>
                    <div className="aspect-square text-[9px]" style={{ background: brand.colour, color: on }}>
                        <div className="relative h-[54%]">
                            <Photo className="h-full w-full" />
                            <span
                                className="absolute top-2 left-2 rounded px-1.5 py-0.5 text-[9px] font-bold"
                                style={{ background: accent, color: readableTextOn(accent) }}
                            >
                                JUST LISTED
                            </span>
                        </div>
                        <div className="space-y-0.5 p-2">
                            <p className="text-[11px] leading-tight font-bold" style={heading}>
                                {sample.suburb}
                            </p>
                            <p>{sample.facts}</p>
                            <p className="font-bold">{sample.price}</p>
                            <div className="pt-1">
                                <Logo brand={brand} onColour className="h-4" />
                            </div>
                        </div>
                    </div>
                </figure>
            </div>

            <figure className="border-brand-line overflow-hidden rounded-xl border bg-white">
                <figcaption className="text-brand-muted border-brand-line border-b px-3 py-1.5 text-xs">Signboard</figcaption>
                <div className="grid aspect-[4/3] grid-rows-[auto_1fr_auto] text-white" style={{ background: brand.colour, color: on }}>
                    <div className="p-3">
                        <Logo brand={brand} onColour className="h-7" />
                    </div>
                    <div className="grid grid-cols-[1.4fr_1fr] gap-2 px-3">
                        <Photo className="h-full rounded" />
                        <div className="self-center">
                            <p className="text-2xl leading-none font-bold" style={heading}>
                                FOR SALE
                            </p>
                            <p className="mt-1 text-xs">{sample.facts}</p>
                        </div>
                    </div>
                    <div
                        className="flex items-center justify-between p-3 text-xs"
                        style={brand.secondary ? { background: brand.secondary, color: readableTextOn(brand.secondary) } : undefined}
                    >
                        <span>Call 0400 000 000</span>
                        <QrCode className="size-6" aria-hidden="true" />
                    </div>
                </div>
            </figure>

            <figure className="border-brand-line overflow-hidden rounded-xl border bg-white">
                <figcaption className="text-brand-muted border-brand-line border-b px-3 py-1.5 text-xs">Email</figcaption>
                <div className="bg-[#F4F2EE] p-3 text-xs">
                    <div className="overflow-hidden rounded-lg bg-white">
                        <div className="px-3 py-2" style={{ background: brand.colour, color: on }}>
                            <Logo brand={brand} onColour className="h-5" />
                        </div>
                        <div className="space-y-2 p-3">
                            <p className="font-bold" style={heading}>
                                Hi Olive,
                            </p>
                            <p>Here is your weekly report for 12 Beach Road.</p>
                            <span className="inline-block rounded-md px-3 py-1.5 font-semibold" style={{ background: brand.colour, color: on }}>
                                See everything on your page
                            </span>
                        </div>
                        <div className="text-brand-muted border-t border-[#ECE9E3] px-3 py-2 text-[10px]">
                            {brand.legal.map((l) => (
                                <div key={l}>{l}</div>
                            ))}
                        </div>
                    </div>
                </div>
            </figure>
        </div>
    );
}
