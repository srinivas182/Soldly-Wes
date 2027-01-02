/**
 * The pieces of the listing page (Sprint 51.4, owner 21 Dec 2026: "every section, like the big portals", and no
 * mosaic or placeholders). Our own design: a large photo with thumbnails and a full-screen viewer, a section menu,
 * grouped features, the person selling it and similar homes. Sections with nothing in them aren't shown.
 */
import { ChevronLeft, ChevronRight, MessageSquare, Phone, Share2, X } from 'lucide-react';
import { type CSSProperties, type KeyboardEvent, type ReactNode, useEffect, useRef, useState } from 'react';

import { LOOKS, lookStyle } from '@/components/site/looks';
import { BrandFontFaces } from '@/components/soldly/brand-fonts';
import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';
import { readableTextOn } from '@/lib/brand';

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
    useLockBodyScroll();
    useEffect(() => {
        ref.current?.focus();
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

/** Headings for listings saved before Sprint 71.1 sent them. */
const GROUPS: Record<string, string> = { indoor: 'Indoor', outdoor: 'Outdoor', eco: 'Energy and water', accessibility: 'Accessibility' };

export interface PageFeature {
    key: string;
    label: string;
    group: string;
    group_label?: string;
    meaning?: string | null;
}

/**
 * Features under socialrealestate.ai's headings (Sprint 71.1), with the seller's own highlights first. Accessibility
 * items say what they mean, and the seller's accessibility details follow them.
 */
export function FeatureGroups({
    features,
    highlights,
    accessibility,
}: {
    features: PageFeature[];
    highlights: string[];
    accessibility?: string | null;
}) {
    const groups = new Map<string, { label: string; meaning?: string | null }[]>();
    if (highlights.length > 0)
        groups.set(
            'Highlights',
            highlights.map((label) => ({ label })),
        );
    for (const f of features) {
        const name = f.group_label ?? GROUPS[f.group] ?? 'Other features';
        groups.set(name, [...(groups.get(name) ?? []), { label: f.label, meaning: f.meaning }]);
    }
    if (accessibility && !groups.has('Accessibility')) groups.set('Accessibility', []);
    return (
        <div className="grid gap-5 sm:grid-cols-2">
            {[...groups.entries()].map(([name, items]) => (
                <div key={name}>
                    <h3 className="font-semibold">{name}</h3>
                    <ul className="mt-2 space-y-1.5 text-sm">
                        {items.map((i) => (
                            <li key={i.label} className="flex gap-2">
                                <span className="bg-brand-green mt-2 size-1.5 shrink-0 rounded-full" aria-hidden="true" />
                                <span>
                                    <span className="block first-letter:uppercase">{i.label}</span>
                                    {i.meaning && <span className="text-brand-muted block text-xs">{i.meaning}</span>}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {name === 'Accessibility' && accessibility && (
                        <p className="text-brand-muted mt-2 text-sm whitespace-pre-line">{accessibility}</p>
                    )}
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
    /** Sprint 51.9: the agency's logo on the card. */
    agency_logo?: string | null;
}

/** Who buyers deal with: the agent (photo, agency, phone) or the private seller. */
export function ContactCard({
    contact,
    line = null,
}: {
    contact: ListingContact;
    /** Sprint 71.10: a private seller's private number (Wes's minutes, point 7). */
    line?: { number: string; tel: string; code: string | null; texts?: boolean; sms?: string } | null;
}) {
    const [shown, setShown] = useState(false);
    const initials = contact.name
        .split(/\s+/)
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-5">
            <div className="flex items-center justify-between gap-3">
                <p className="text-brand-muted text-xs font-semibold tracking-wide uppercase">
                    {contact.kind === 'seller' ? 'Sold by the owner' : 'Listed by'}
                </p>
                {contact.agency_logo && (
                    <img src={contact.agency_logo} alt={contact.agency ?? contact.name} className="h-8 max-w-32 object-contain" />
                )}
            </div>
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
                {line && (
                    <>
                        <a
                            href={`tel:${line.tel}`}
                            className="border-brand-line inline-flex min-h-11 items-center justify-center gap-2 rounded-full border font-semibold"
                        >
                            <Phone className="size-4" aria-hidden="true" /> Call {line.number}
                        </a>
                        {line.texts && (
                            <a
                                href={`sms:${line.sms ?? line.tel}`}
                                className="border-brand-line inline-flex min-h-11 items-center justify-center gap-2 rounded-full border font-semibold"
                            >
                                <MessageSquare className="size-4" aria-hidden="true" /> Text {line.number}
                            </a>
                        )}
                        <p className="text-brand-muted text-xs">
                            {line.code ? `Key in code ${line.code} when asked, or start your text with ${line.code}. ` : ''}Your call goes through to
                            the owner, whose own number stays private. If they can’t answer, an assistant takes your question.
                        </p>
                    </>
                )}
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

/**
 * The agency website's design around a listing (Sprint 51.4, owner 21 Dec 2026): the same heading font,
 * colours, background and corner shapes as the template the agency chose, here, in the approval preview
 * and from agents' sites. Without a template the page keeps the plain storefront design.
 */
export function ListingLook({ look, primary, children }: { look: string | null; primary: string | null; children: ReactNode }) {
    const design = look ? LOOKS[look] : undefined;
    if (!design) return <>{children}</>;
    const style = {
        ...(primary ? { '--site-primary': primary, '--site-primary-text': readableTextOn(primary) } : {}),
        ...lookStyle(look),
    } as CSSProperties;
    return (
        <div className="listing-look" data-look={look} style={style}>
            <BrandFontFaces fonts={[design.heading]} />
            {children}
        </div>
    );
}
