/**
 * The pieces of the listing page (Sprint 51.4, owner 21 Dec 2026: "every section, like the big portals", and no
 * mosaic or placeholders). Our own design: a large photo with thumbnails and a full-screen viewer, a section menu,
 * grouped features, the person selling it and similar homes. Sections with nothing in them aren't shown.
 */
import { Camera, ChevronLeft, ChevronRight, Grid2x2, LayoutPanelTop, Share2, Video, X } from 'lucide-react';
import { type KeyboardEvent, useEffect, useRef, useState } from 'react';

export interface PagePhoto {
    id: number;
    src: string;
    srcset: string;
    alt: string;
    altered: boolean;
}

/** The full-screen photo viewer, opened from the mosaic. */
export function PhotoViewer({ photos, start, onClose }: { photos: PagePhoto[]; start: number; onClose: () => void }) {
    const [index, setIndex] = useState(start);
    const ref = useRef<HTMLDivElement>(null);
    const startX = useRef<number | null>(null);
    useEffect(() => {
        ref.current?.focus();
        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = previous;
        };
    }, []);
    const go = (step: number) => setIndex((i) => (i + step + photos.length) % photos.length);
    const onKey = (e: KeyboardEvent) => {
        if (e.key === 'ArrowRight') go(1);
        if (e.key === 'ArrowLeft') go(-1);
        if (e.key === 'Escape') onClose();
    };
    const photo = photos[index];

    return (
        <div
            ref={ref}
            role="dialog"
            aria-modal="true"
            aria-label="All photos"
            tabIndex={-1}
            onKeyDown={onKey}
            className="fixed inset-0 z-[150] flex flex-col bg-black/95 text-white outline-none"
        >
            <div className="flex items-center justify-between px-4 py-3">
                <p aria-live="polite" className="text-sm font-semibold">
                    {index + 1} of {photos.length}
                </p>
                <button
                    type="button"
                    onClick={onClose}
                    className="inline-flex size-11 items-center justify-center rounded-full hover:bg-white/10"
                    aria-label="Close photos"
                >
                    <X className="size-6" aria-hidden="true" />
                </button>
            </div>
            <div
                className="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-16"
                onTouchStart={(e) => (startX.current = e.touches[0].clientX)}
                onTouchEnd={(e) => {
                    if (startX.current !== null) {
                        const dx = e.changedTouches[0].clientX - startX.current;
                        if (Math.abs(dx) > 40) go(dx < 0 ? 1 : -1);
                        startX.current = null;
                    }
                }}
            >
                <img src={photo.src} srcSet={photo.srcset} sizes="100vw" alt={photo.alt} className="max-h-full max-w-full object-contain" />
                {photo.altered && (
                    <span className="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-black">
                        Digitally altered
                    </span>
                )}
                {photos.length > 1 && (
                    <>
                        <button
                            type="button"
                            onClick={() => go(-1)}
                            aria-label="Previous photo"
                            className="absolute top-1/2 left-2 inline-flex size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/15 hover:bg-white/25"
                        >
                            <ChevronLeft className="size-6" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            onClick={() => go(1)}
                            aria-label="Next photo"
                            className="absolute top-1/2 right-2 inline-flex size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/15 hover:bg-white/25"
                        >
                            <ChevronRight className="size-6" aria-hidden="true" />
                        </button>
                    </>
                )}
            </div>
            <ul className="flex gap-2 overflow-x-auto px-4 py-3" aria-label="Choose a photo">
                {photos.map((p, i) => (
                    <li key={p.id} className="shrink-0">
                        <button
                            type="button"
                            onClick={() => setIndex(i)}
                            aria-label={`Photo ${i + 1}`}
                            aria-current={i === index ? 'true' : undefined}
                            className={`block overflow-hidden rounded-md ring-2 ${i === index ? 'ring-white' : 'opacity-70 ring-transparent'}`}
                        >
                            <img src={p.src} alt="" className="h-14 w-20 object-cover" loading="lazy" />
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/**
 * The photos: one large photo with arrows and a counter, and a row of thumbnails under it (owner 21 Dec 2026:
 * no mosaic, no placeholders). Buttons open all photos full screen and jump to the floor plan and the video.
 */
export function PhotoGallery({ photos, hasFloorPlan, hasVideo }: { photos: PagePhoto[]; hasFloorPlan: boolean; hasVideo: boolean }) {
    const [open, setOpen] = useState<number | null>(null);
    const [index, setIndex] = useState(0);
    const startX = useRef<number | null>(null);
    if (photos.length === 0) return null;
    const go = (step: number) => setIndex((i) => (i + step + photos.length) % photos.length);
    const photo = photos[index];
    const onKey = (e: KeyboardEvent) => {
        if (e.key === 'ArrowRight') go(1);
        if (e.key === 'ArrowLeft') go(-1);
    };
    const chip = 'inline-flex min-h-10 items-center gap-1.5 rounded-full bg-white/95 px-3 text-sm font-semibold text-black shadow';

    return (
        <section aria-roledescription="carousel" aria-label="Photos" onKeyDown={onKey}>
            <div
                className="relative overflow-hidden bg-gray-100 sm:rounded-2xl"
                onTouchStart={(e) => (startX.current = e.touches[0].clientX)}
                onTouchEnd={(e) => {
                    if (startX.current !== null) {
                        const dx = e.changedTouches[0].clientX - startX.current;
                        if (Math.abs(dx) > 40) go(dx < 0 ? 1 : -1);
                        startX.current = null;
                    }
                }}
            >
                <button type="button" className="block w-full" onClick={() => setOpen(index)} aria-label={`Open photo full screen: ${photo.alt}`}>
                    <img
                        src={photo.src}
                        srcSet={photo.srcset}
                        sizes="(min-width: 1152px) 1152px, 100vw"
                        alt={photo.alt}
                        className="aspect-[4/3] w-full object-cover sm:aspect-[16/9]"
                        fetchPriority={index === 0 ? 'high' : undefined}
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
                            onClick={() => go(-1)}
                            aria-label="Previous photo"
                            className="absolute top-1/2 left-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-black shadow"
                        >
                            <ChevronLeft className="size-5" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            onClick={() => go(1)}
                            aria-label="Next photo"
                            className="absolute top-1/2 right-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-black shadow"
                        >
                            <ChevronRight className="size-5" aria-hidden="true" />
                        </button>
                    </>
                )}
                <p aria-live="polite" className="absolute top-3 right-3 rounded-full bg-black/60 px-2.5 py-0.5 text-xs font-semibold text-white">
                    <Camera className="mr-1 inline size-3" aria-hidden="true" />
                    {index + 1} of {photos.length}
                </p>
                <div className="absolute right-3 bottom-3 flex flex-wrap justify-end gap-2">
                    <button type="button" onClick={() => setOpen(index)} className={chip}>
                        <Grid2x2 className="size-4" aria-hidden="true" /> All {photos.length} photos
                    </button>
                    {hasFloorPlan && (
                        <a href="#floor-plan" className={chip}>
                            <LayoutPanelTop className="size-4" aria-hidden="true" /> Floor plan
                        </a>
                    )}
                    {hasVideo && (
                        <a href="#video" className={chip}>
                            <Video className="size-4" aria-hidden="true" /> Video
                        </a>
                    )}
                </div>
            </div>
            {photos.length > 1 && (
                <ul className="mt-2 flex gap-2 overflow-x-auto px-4 pb-1 sm:px-0" aria-label="Choose a photo">
                    {photos.map((p, i) => (
                        <li key={p.id} className="shrink-0">
                            <button
                                type="button"
                                onClick={() => setIndex(i)}
                                aria-label={`Show photo ${i + 1}`}
                                aria-current={i === index ? 'true' : undefined}
                                className={`block overflow-hidden rounded-lg ring-2 ring-offset-1 ${i === index ? 'ring-brand-ink' : 'opacity-80 ring-transparent hover:opacity-100'}`}
                            >
                                <img src={p.src} alt="" className="h-16 w-24 object-cover sm:h-20 sm:w-28" loading="lazy" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {open !== null && <PhotoViewer photos={photos} start={open} onClose={() => setOpen(null)} />}
        </section>
    );
}

export interface SectionLink {
    id: string;
    label: string;
}

/** The menu of the page's sections, kept at the top while scrolling. */
export function SectionMenu({ sections }: { sections: SectionLink[] }) {
    if (sections.length < 2) return null;
    return (
        <nav
            aria-label="On this page"
            className="border-brand-line bg-brand-cream/95 sticky top-0 z-20 -mx-4 border-b px-4 backdrop-blur sm:mx-0 sm:px-0"
        >
            <ul className="flex gap-1 overflow-x-auto py-2 text-sm">
                {sections.map((s) => (
                    <li key={s.id} className="shrink-0">
                        <a href={`#${s.id}`} className="hover:bg-brand-mint inline-flex min-h-10 items-center rounded-full px-3 font-medium">
                            {s.label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

/** A section with a heading the menu links to. */
export function PageSection({ id, title, children }: { id: string; title: string; children: React.ReactNode }) {
    return (
        <section id={id} aria-labelledby={`${id}-title`} className="border-brand-line scroll-mt-16 border-t pt-6">
            <h2 id={`${id}-title`} className="text-xl font-bold tracking-tight">
                {title}
            </h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

/** The description, folded after a few paragraphs with Read more. */
export function Description({ text, lang }: { text: string; lang?: string }) {
    const [open, setOpen] = useState(false);
    const paragraphs = text.split(/\n\s*\n/);
    const long = text.length > 700 || paragraphs.length > 4;
    return (
        <div lang={lang}>
            <div className={`relative space-y-4 leading-relaxed ${long && !open ? 'max-h-64 overflow-hidden' : ''}`}>
                {paragraphs.map((p, i) => (
                    <p key={i}>{p}</p>
                ))}
                {long && !open && <div className="from-brand-cream pointer-events-none absolute inset-x-0 bottom-0 h-20 bg-gradient-to-t" />}
            </div>
            {long && (
                <button
                    type="button"
                    onClick={() => setOpen((o) => !o)}
                    aria-expanded={open}
                    className="text-brand-green mt-2 min-h-10 font-semibold underline underline-offset-4"
                >
                    {open ? 'Show less' : 'Read more'}
                </button>
            )}
        </div>
    );
}

const GROUPS: Record<string, string> = { indoor: 'Inside', outdoor: 'Outside', eco: 'Energy and comfort', accessibility: 'Accessibility' };

/** Features under plain group names, with the seller's own highlights first. */
export function FeatureGroups({ features, highlights }: { features: { key: string; label: string; group: string }[]; highlights: string[] }) {
    const groups = new Map<string, string[]>();
    if (highlights.length > 0) groups.set('Highlights', highlights);
    for (const f of features) {
        const name = GROUPS[f.group] ?? 'Other features';
        groups.set(name, [...(groups.get(name) ?? []), f.label]);
    }
    return (
        <div className="grid gap-5 sm:grid-cols-2">
            {[...groups.entries()].map(([name, labels]) => (
                <div key={name}>
                    <h3 className="font-semibold">{name}</h3>
                    <ul className="mt-2 space-y-1.5 text-sm">
                        {labels.map((l) => (
                            <li key={l} className="flex gap-2 first-letter:uppercase">
                                <span className="bg-brand-green mt-2 size-1.5 shrink-0 rounded-full" aria-hidden="true" />
                                {l}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}

export interface ListingContact {
    kind: 'agent' | 'agency' | 'seller';
    name: string;
    title: string | null;
    agency: string | null;
    photo: string | null;
    phone: string | null;
}

/** Who buyers deal with: the agent (photo, agency, phone) or the private seller. */
export function ContactCard({ contact }: { contact: ListingContact }) {
    const [shown, setShown] = useState(false);
    const initials = contact.name
        .split(/\s+/)
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-5">
            <p className="text-brand-muted text-xs font-semibold tracking-wide uppercase">
                {contact.kind === 'seller' ? 'Sold by the owner' : 'Listed by'}
            </p>
            <div className="mt-3 flex items-center gap-3">
                {contact.photo ? (
                    <img src={contact.photo} alt="" className="size-14 rounded-full object-cover" />
                ) : (
                    <span
                        className="bg-brand-mint text-brand-ink inline-flex size-14 items-center justify-center rounded-full text-lg font-bold"
                        aria-hidden="true"
                    >
                        {initials}
                    </span>
                )}
                <div className="min-w-0">
                    <p className="font-semibold">{contact.name}</p>
                    {contact.title && <p className="text-brand-muted text-sm">{contact.title}</p>}
                    {contact.agency && <p className="text-brand-muted text-sm">{contact.agency}</p>}
                </div>
            </div>
            <div className="mt-4 grid gap-2">
                {contact.phone &&
                    (shown ? (
                        <a
                            href={`tel:${contact.phone.replace(/\s/g, '')}`}
                            className="border-brand-line inline-flex min-h-11 items-center justify-center rounded-full border font-semibold"
                        >
                            {contact.phone}
                        </a>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setShown(true)}
                            className="border-brand-line inline-flex min-h-11 items-center justify-center rounded-full border font-semibold"
                        >
                            Show phone number
                        </button>
                    ))}
                <a href="#enquire" className="bg-brand-ink inline-flex min-h-11 items-center justify-center rounded-full font-semibold text-white">
                    Email {contact.kind === 'seller' ? 'the owner' : contact.kind === 'agent' ? contact.name.split(' ')[0] : 'the agency'}
                </a>
            </div>
        </div>
    );
}

/** Share the listing: the phone's share sheet, or copy the link. */
export function ShareButton({ title, url }: { title: string; url: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <button
            type="button"
            onClick={async () => {
                const full = new URL(url, window.location.origin).toString();
                if (navigator.share) {
                    try {
                        await navigator.share({ title, url: full });
                        return;
                    } catch {
                        // fall back to copying
                    }
                }
                try {
                    await navigator.clipboard.writeText(full);
                    setCopied(true);
                    window.setTimeout(() => setCopied(false), 2500);
                } catch {
                    setCopied(false);
                }
            }}
            className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold"
        >
            <Share2 className="size-4" aria-hidden="true" /> {copied ? 'Link copied' : 'Share'}
        </button>
    );
}
