/**
 * The top of a listing page in each website design (Sprint 51.4, owner 21 Dec 2026: "every listing looks the
 * same; each template should have its own variant, at least the first section"). Ten layouts for the photos and
 * the price and address, one per agency template. Never a mosaic and never an empty box: a large photo, its
 * thumbnails and the full-screen viewer, arranged differently for each design.
 */
import { Camera, ChevronLeft, ChevronRight, Grid2x2, LayoutPanelTop, Video } from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useCallback, useEffect, useRef, useState } from 'react';

import { type PagePhoto, PhotoViewer } from '@/components/soldly/listing-page';
import { cn } from '@/lib/utils';

export type ListingTopVariant = 'gallery' | 'split' | 'wide' | 'cinema' | 'card' | 'side' | 'stacked' | 'framed' | 'rail' | 'project';

/** Which top each template uses; a site without a template gets the classic gallery. */
export const LISTING_TOPS: Record<string, ListingTopVariant> = {
    classic: 'gallery',
    modern: 'split',
    coastal: 'wide',
    prestige: 'cinema',
    rural: 'card',
    rentals: 'side',
    urban: 'stacked',
    boutique: 'framed',
    family: 'rail',
    newhomes: 'project',
};

/** Tops that show the price and address themselves; the others leave them for under the photos. */
export const TOPS_WITH_OVERVIEW: ListingTopVariant[] = ['split', 'cinema', 'card', 'side', 'stacked', 'framed', 'project'];

export function listingTop(look: string | null | undefined): ListingTopVariant {
    return (look && LISTING_TOPS[look]) || 'gallery';
}

interface TopProps {
    variant: ListingTopVariant;
    photos: PagePhoto[];
    hasFloorPlan: boolean;
    hasVideo: boolean;
    /** The full-size photos page (Sprint 68.1); null keeps the photo viewer, as in a preview. */
    photosUrl?: string | null;
    /** Breadcrumb, share and save. */
    toolbar: ReactNode;
    /** Status, price, address and key facts. */
    overview: ReactNode;
}

function useGallery(photos: PagePhoto[]) {
    const [index, setIndex] = useState(0);
    const [open, setOpen] = useState<number | null>(null);
    const go = (step: number) => setIndex((i) => (i + step + photos.length) % photos.length);
    return { index, setIndex, open, setOpen, go };
}
type Gallery = ReturnType<typeof useGallery>;

const chip = 'inline-flex min-h-10 items-center gap-1.5 rounded-full bg-white/95 px-3 text-sm font-semibold text-black shadow';

/** The large photo with arrows, the counter and the buttons for all photos, the floor plan and the video. */
function MainPhoto({
    g,
    photos,
    hasFloorPlan,
    hasVideo,
    photosUrl,
    className,
    imgClassName,
    sizes = '100vw',
    buttonsTop = false,
}: {
    g: Gallery;
    photos: PagePhoto[];
    hasFloorPlan: boolean;
    hasVideo: boolean;
    photosUrl: string | null;
    className?: string;
    imgClassName: string;
    sizes?: string;
    /** Put the photo buttons at the top, where a card over the photo's lower edge can't cover them. */
    buttonsTop?: boolean;
}) {
    const startX = useRef<number | null>(null);
    const photo = photos[g.index];
    return (
        <div
            className={cn('relative overflow-hidden bg-gray-100', className)}
            onTouchStart={(e) => (startX.current = e.touches[0].clientX)}
            onTouchEnd={(e) => {
                if (startX.current !== null) {
                    const dx = e.changedTouches[0].clientX - startX.current;
                    if (Math.abs(dx) > 40) g.go(dx < 0 ? 1 : -1);
                    startX.current = null;
                }
            }}
        >
            <button type="button" className="block size-full" onClick={() => g.setOpen(g.index)} aria-label={`Open photo full screen: ${photo.alt}`}>
                <img
                    src={photo.src}
                    srcSet={photo.srcset}
                    sizes={sizes}
                    alt={photo.alt}
                    className={cn('w-full object-cover', imgClassName)}
                    fetchPriority={g.index === 0 ? 'high' : undefined}
                />
            </button>
            {photo.altered && (
                <span className="absolute bottom-3 left-3 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-black">
                    Digitally altered
                </span>
            )}
            {photos.length > 1 && (
                <>
                    <button
                        type="button"
                        onClick={() => g.go(-1)}
                        aria-label="Previous photo"
                        className="absolute top-1/2 left-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-black shadow"
                    >
                        <ChevronLeft className="size-5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        onClick={() => g.go(1)}
                        aria-label="Next photo"
                        className="absolute top-1/2 right-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-black shadow"
                    >
                        <ChevronRight className="size-5" aria-hidden="true" />
                    </button>
                </>
            )}
            <p aria-live="polite" className="absolute top-3 right-3 rounded-full bg-black/60 px-2.5 py-0.5 text-xs font-semibold text-white">
                <Camera className="mr-1 inline size-3" aria-hidden="true" />
                {g.index + 1} of {photos.length}
            </p>
            <div className={cn('absolute flex flex-wrap gap-2', buttonsTop ? 'top-3 left-3' : 'right-3 bottom-3 justify-end')}>
                {photosUrl ? (
                    // Sprint 68.1 (owner): every photo at full size on its own page, in a new tab.
                    <a href={photosUrl} target="_blank" rel="noopener" className={chip}>
                        <Grid2x2 className="size-4" aria-hidden="true" /> All {photos.length} photos
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                ) : (
                    <button type="button" onClick={() => g.setOpen(g.index)} className={chip}>
                        <Grid2x2 className="size-4" aria-hidden="true" /> All {photos.length} photos
                    </button>
                )}
                {hasFloorPlan && (
                    <a
                        href={photosUrl ? `${photosUrl}#floor-plans` : '#floor-plan'}
                        target={photosUrl ? '_blank' : undefined}
                        rel={photosUrl ? 'noopener' : undefined}
                        className={chip}
                    >
                        <LayoutPanelTop className="size-4" aria-hidden="true" /> Floor plan
                        {photosUrl && <span className="sr-only"> (opens in a new tab)</span>}
                    </a>
                )}
                {hasVideo && (
                    <a href="#video" className={chip}>
                        <Video className="size-4" aria-hidden="true" /> Video
                    </a>
                )}
            </div>
        </div>
    );
}

/**
 * Thumbnails to pick a photo: a row, or a column beside the photo on large screens. The row scrolls smoothly, snaps to
 * each photo, keeps the chosen photo in view and has arrows at either end when it doesn't fit (Sprint 67.1, Wes).
 */
function Thumbs({
    g,
    photos,
    vertical = false,
    onDark = false,
    className,
}: {
    g: Gallery;
    photos: PagePhoto[];
    vertical?: boolean;
    onDark?: boolean;
    className?: string;
}) {
    const list = useRef<HTMLUListElement>(null);
    const [ends, setEnds] = useState({ start: true, end: true });

    const measure = useCallback(() => {
        const el = list.current;
        if (!el) return;
        setEnds({ start: el.scrollLeft <= 2, end: el.scrollLeft + el.clientWidth >= el.scrollWidth - 2 });
    }, []);

    useEffect(() => {
        measure();
        const el = list.current;
        if (!el) return;
        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
        observer?.observe(el);
        return () => observer?.disconnect();
    }, [measure, photos.length]);

    // Keep the chosen photo in view, gliding to it rather than jumping.
    useEffect(() => {
        const item = list.current?.children[g.index] as HTMLElement | undefined;
        item?.scrollIntoView?.({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
    }, [g.index]);

    if (photos.length < 2) return null;

    const scrollBy = (dir: 1 | -1) => {
        const el = list.current;
        el?.scrollBy({ left: dir * Math.max(160, el.clientWidth * 0.8), behavior: 'smooth' });
    };
    const arrow = (dir: 1 | -1) => (
        <button
            type="button"
            onClick={() => scrollBy(dir)}
            aria-label={dir === 1 ? 'More photos' : 'Earlier photos'}
            className={cn(
                'text-brand-ink absolute top-1/2 z-10 hidden size-9 -translate-y-1/2 place-items-center rounded-full bg-white shadow-md sm:grid',
                dir === 1 ? 'right-1' : 'left-1',
                vertical && 'lg:hidden',
            )}
        >
            {dir === 1 ? <ChevronRight className="size-5" aria-hidden="true" /> : <ChevronLeft className="size-5" aria-hidden="true" />}
        </button>
    );

    return (
        <div className={cn('relative min-w-0', vertical && 'lg:h-full')}>
            {!ends.start && arrow(-1)}
            <ul
                ref={list}
                onScroll={measure}
                className={cn(
                    'flex snap-x snap-mandatory scroll-px-1 [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain scroll-smooth p-1 [&::-webkit-scrollbar]:hidden',
                    vertical && 'lg:max-h-full lg:snap-y lg:flex-col lg:overflow-x-visible lg:overflow-y-auto',
                    className,
                )}
                aria-label="Choose a photo"
            >
                {photos.map((p, i) => (
                    <li key={p.id} className="shrink-0 snap-start">
                        <button
                            type="button"
                            onClick={() => g.setIndex(i)}
                            aria-label={`Show photo ${i + 1}`}
                            aria-current={i === g.index ? 'true' : undefined}
                            className={cn(
                                'block overflow-hidden rounded-[calc(var(--look-radius,1rem)/2)] ring-2 ring-offset-1 transition-opacity',
                                onDark ? 'ring-offset-transparent' : '',
                                i === g.index ? (onDark ? 'ring-white' : 'ring-brand-ink') : 'opacity-75 ring-transparent hover:opacity-100',
                            )}
                        >
                            <img
                                src={p.src}
                                alt=""
                                className={cn('h-16 w-24 object-cover sm:h-20 sm:w-28', vertical && 'lg:h-24 lg:w-36')}
                                loading="lazy"
                            />
                        </button>
                    </li>
                ))}
            </ul>
            {!ends.end && arrow(1)}
        </div>
    );
}

const wrap = 'mx-auto max-w-6xl px-4 sm:px-6';

export function ListingTop({ variant, photos, hasFloorPlan, hasVideo, photosUrl = null, toolbar, overview }: TopProps) {
    const g = useGallery(photos);
    const onKey = (e: KeyboardEvent) => {
        if (e.key === 'ArrowRight') g.go(1);
        if (e.key === 'ArrowLeft') g.go(-1);
    };
    const bar = <div className={cn(wrap, 'pt-4 sm:pt-6')}>{toolbar}</div>;
    const viewer = g.open !== null && <PhotoViewer photos={photos} start={g.open} onClose={() => g.setOpen(null)} />;
    const main = (imgClassName: string, className?: string, sizes?: string, buttonsTop = false) =>
        photos.length > 0 && (
            <MainPhoto
                g={g}
                photos={photos}
                hasFloorPlan={hasFloorPlan}
                photosUrl={photosUrl}
                hasVideo={hasVideo}
                imgClassName={imgClassName}
                className={className}
                sizes={sizes}
                buttonsTop={buttonsTop}
            />
        );

    let body: ReactNode;
    switch (variant) {
        case 'split':
            // Modern: the price and address on the dark colour beside a tall photo.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-4')}>
                        <div className="grid overflow-hidden rounded-[var(--look-radius,1rem)] bg-[var(--look-dark,#111)] lg:grid-cols-[2fr_3fr]">
                            <div className="listing-on-dark order-2 flex flex-col justify-center gap-6 p-6 sm:p-10 lg:order-1">
                                {overview}
                                <Thumbs g={g} photos={photos} onDark />
                            </div>
                            <div className="order-1 lg:order-2">{main('aspect-[4/3] h-full lg:min-h-[32rem]', 'h-full')}</div>
                        </div>
                    </div>
                </>
            );
            break;
        case 'wide':
            // Coastal: the photo across the whole screen, the thumbnails floating over its lower edge.
            body = (
                <>
                    {bar}
                    <div className="mt-4">
                        {main('h-[58vh] min-h-80')}
                        <div className={cn(wrap, 'relative z-10 -mt-12 flex justify-center')}>
                            <div className="max-w-full rounded-[calc(var(--look-radius,1rem)/2+0.5rem)] bg-white/95 p-2 shadow-xl">
                                <Thumbs g={g} photos={photos} />
                            </div>
                        </div>
                    </div>
                </>
            );
            break;
        case 'cinema':
            // Prestige: a wide, cinematic photo, then the price and address centred like a title page.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-4')}>
                        {main('aspect-[4/3] sm:aspect-[21/9]', 'rounded-none')}
                        <Thumbs g={g} photos={photos} className="mt-3 justify-center" />
                        <div className="mx-auto mt-10 max-w-3xl text-center [&_.flex]:justify-center">
                            <div className="mx-auto mb-6 h-px w-16 bg-[var(--look-accent,#999)]" aria-hidden="true" />
                            {overview}
                        </div>
                    </div>
                </>
            );
            break;
        case 'card':
            // Rural: a wide landscape photo and a card with the price and address over its lower edge.
            body = (
                <>
                    {bar}
                    <div className="mt-4">
                        {main('h-[56vh] min-h-80', undefined, undefined, true)}
                        <div className={cn(wrap, 'relative z-10 -mt-24')}>
                            <div className="grid gap-6 rounded-[var(--look-radius,1rem)] bg-white p-6 shadow-2xl sm:p-8 lg:grid-cols-[1.3fr_1fr] lg:items-center">
                                <div>{overview}</div>
                                <Thumbs g={g} photos={photos} className="lg:justify-end" />
                            </div>
                        </div>
                    </div>
                </>
            );
            break;
        case 'side':
            // Rentals first: the photo beside a card with the rent, the address and the key facts.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-4 grid gap-4 lg:grid-cols-[2fr_1fr]')}>
                        <div>
                            {main('aspect-[4/3]', 'rounded-[var(--look-radius,1rem)]')}
                            <Thumbs g={g} photos={photos} className="mt-2" />
                        </div>
                        <div className="self-start rounded-[var(--look-radius,1rem)] border-t-4 border-[var(--look-accent,#0fa3a3)] bg-white p-6 shadow-sm sm:p-8">
                            {overview}
                        </div>
                    </div>
                </>
            );
            break;
        case 'stacked':
            // Urban: the address in very large words on black, then the photo edge to edge.
            body = (
                <div className="bg-[var(--look-dark,#0a0a0a)] pb-6">
                    <div className="listing-on-dark">{bar}</div>
                    <div className={cn(wrap, 'listing-on-dark listing-big-title pt-8 pb-10')}>{overview}</div>
                    {main('h-[60vh] min-h-80')}
                    <div className={cn(wrap, 'mt-4')}>
                        <Thumbs g={g} photos={photos} onDark />
                    </div>
                </div>
            );
            break;
        case 'framed':
            // Boutique: the words on the left, the photo framed in a soft arch on the right.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-6 grid items-center gap-10 lg:grid-cols-[1fr_1.2fr]')}>
                        <div className="order-2 lg:order-1">{overview}</div>
                        <div className="relative order-1 lg:order-2">
                            <div className="absolute -top-5 -right-5 size-32 rounded-full bg-[var(--look-accent,#c0663e)]/25" aria-hidden="true" />
                            {main('aspect-[4/3] sm:aspect-[5/4]', 'relative rounded-t-[12rem] rounded-b-[var(--look-radius,1rem)] shadow-2xl')}
                            <Thumbs g={g} photos={photos} className="mt-3" />
                        </div>
                    </div>
                </>
            );
            break;
        case 'rail':
            // Family: a big photo with the thumbnails in a column beside it.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-4 grid gap-3 lg:h-[34rem] lg:grid-cols-[1fr_auto]')}>
                        {main('aspect-[4/3] lg:aspect-auto lg:h-full', 'rounded-[var(--look-radius,1.5rem)] lg:h-full')}
                        <Thumbs g={g} photos={photos} vertical />
                    </div>
                </>
            );
            break;
        case 'project':
            // New homes: a big photo, then a bar of the facts that matter for a new home.
            body = (
                <>
                    {bar}
                    <div className="mt-4">
                        {main('h-[60vh] min-h-80')}
                        <div className="listing-on-dark bg-[var(--look-dark,#0b2545)]">
                            <div className={cn(wrap, 'grid gap-6 py-8 lg:grid-cols-[1.4fr_1fr] lg:items-center')}>
                                <div>{overview}</div>
                                <Thumbs g={g} photos={photos} onDark className="lg:justify-end" />
                            </div>
                        </div>
                    </div>
                </>
            );
            break;
        default:
            // Classic: one large photo and the thumbnails under it.
            body = (
                <>
                    {bar}
                    <div className={cn(wrap, 'mt-3')}>
                        {main('aspect-[4/3] sm:aspect-[16/9]', 'sm:rounded-2xl', '(min-width: 1152px) 1152px, 100vw')}
                        <Thumbs g={g} photos={photos} className="mt-2" />
                    </div>
                </>
            );
    }

    return (
        <section aria-roledescription="carousel" aria-label="Photos" onKeyDown={onKey} data-top={variant}>
            {body}
            {viewer}
        </section>
    );
}
