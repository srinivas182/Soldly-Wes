import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

import { Button, str } from './sections';
import { HeroSearch } from './sections-extra';

/**
 * The top-of-page designs that make each agency template its own (Sprint 51.7). Every style keeps the
 * same fields (eyebrow, headline, text, two buttons or a search, a photo), so an agency can switch style
 * in the builder without losing anything.
 */
export const HERO_STYLES = ['split_photo', 'fullscreen', 'magazine', 'card', 'stacked', 'arch', 'project'] as const;

type D = Record<string, unknown>;

const searchType = (d: D): 'buy' | 'rent' => (str(d.search_default) === 'rent' ? 'rent' : 'buy');

function Eyebrow({ d, onDark = false, className }: { d: D; onDark?: boolean; className?: string }) {
    if (!str(d.eyebrow)) return null;
    return (
        <p
            className={cn(
                'text-sm font-semibold tracking-[0.16em] [text-transform:var(--look-eyebrow-case)]',
                onDark ? 'text-white/85' : 'text-[var(--look-accent)]',
                className,
            )}
        >
            {str(d.eyebrow)}
        </p>
    );
}

function Title({ d, className }: { d: D; className?: string }) {
    return (
        <h1
            data-field="heading"
            className={cn(
                'font-[family-name:var(--site-heading)] font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)]',
                className,
            )}
        >
            {str(d.heading)}
        </h1>
    );
}

function Text({ d, className }: { d: D; className?: string }) {
    if (!str(d.text)) return null;
    return (
        <p data-field="text" className={cn('text-lg leading-relaxed sm:text-xl', className)}>
            {str(d.text)}
        </p>
    );
}

function Actions({ d, onDark = false, center = false }: { d: D; onDark?: boolean; center?: boolean }) {
    if (d.show_search === true) {
        return (
            <div className={cn(center && 'flex justify-center')}>
                <HeroSearch initial={searchType(d)} />
            </div>
        );
    }
    return (
        <div className={cn('mt-9 flex flex-wrap gap-3', center && 'justify-center')}>
            <Button href={str(d.primary_href)} label={str(d.primary_label)} onDark={onDark} />
            <Button href={str(d.secondary_href)} label={str(d.secondary_label)} variant="secondary" onDark={onDark} />
        </div>
    );
}

function Photo({ src, className }: { src: string; className?: string }) {
    if (!src) return null;
    return <img src={src} alt="" loading="eager" className={cn('object-cover', className)} />;
}

/** Text on the dark colour, the photo filling the other half to the edge of the screen. */
function SplitPhoto({ d }: { d: D }) {
    return (
        <section className="grid bg-[var(--look-dark)] text-[var(--look-dark-text)] lg:min-h-[80vh] lg:grid-cols-2">
            <div className="flex items-center px-4 py-20 sm:px-10 lg:py-28 lg:pl-[max(1.5rem,calc((100vw-72rem)/2+1.5rem))]">
                <div className="max-w-xl">
                    <Eyebrow d={d} onDark />
                    <Title d={d} className="mt-5 text-5xl leading-[1.02] sm:text-6xl xl:text-7xl" />
                    <Text d={d} className="mt-6 opacity-85" />
                    <Actions d={d} onDark />
                </div>
            </div>
            <Photo src={str(d.image)} className="h-80 w-full sm:h-[28rem] lg:h-full" />
        </section>
    );
}

/** A full-screen photo with the words centred on it. */
function Fullscreen({ d }: { d: D }) {
    return (
        <section className="relative isolate flex min-h-[92vh] items-center justify-center overflow-hidden bg-[var(--look-dark)] text-white">
            <Photo src={str(d.image)} className="absolute inset-0 -z-10 size-full" />
            <div className="absolute inset-0 -z-10 bg-gradient-to-b from-black/45 via-black/25 to-black/60" aria-hidden="true" />
            <div className="mx-auto max-w-4xl px-4 py-28 text-center sm:px-6">
                <Eyebrow d={d} onDark />
                <Title d={d} className="mt-5 text-5xl leading-[1.02] sm:text-7xl" />
                <Text d={d} className="mx-auto mt-6 max-w-2xl opacity-95" />
                <Actions d={d} onDark center />
            </div>
        </section>
    );
}

/** Like a magazine cover: a large headline, a fine rule, and the photo in a frame below. */
function Magazine({ d }: { d: D }) {
    return (
        <section className="bg-[var(--look-surface)]">
            <div className="mx-auto max-w-6xl px-4 pt-20 pb-16 sm:px-6 lg:pt-28">
                <div className="grid gap-10 lg:grid-cols-[1.4fr_1fr] lg:items-end">
                    <div>
                        <Eyebrow d={d} />
                        <Title d={d} className="text-brand-ink mt-6 text-5xl leading-[1.02] sm:text-7xl" />
                    </div>
                    <div className="lg:pb-3">
                        <div className="mb-6 h-px w-16 bg-[var(--look-accent)]" aria-hidden="true" />
                        <Text d={d} className="text-brand-muted" />
                        <Actions d={d} />
                    </div>
                </div>
                <div className="relative mt-14">
                    <div className="absolute -inset-3 border border-[var(--look-accent)]/50" aria-hidden="true" />
                    <Photo src={str(d.image)} className="relative aspect-[21/9] w-full" />
                </div>
            </div>
        </section>
    );
}

/** A wide landscape with a card of words and the search over its lower edge. */
function Card({ d }: { d: D }) {
    return (
        <section className="bg-[var(--look-surface)] pb-16">
            <Photo src={str(d.image)} className="h-[52vh] min-h-80 w-full" />
            <div className="mx-auto -mt-36 max-w-5xl px-4 sm:px-6">
                <div className="relative rounded-[var(--look-radius)] bg-white p-8 shadow-2xl sm:p-12">
                    <Eyebrow d={d} />
                    <Title d={d} className="text-brand-ink mt-4 text-4xl leading-[1.05] sm:text-6xl" />
                    <Text d={d} className="text-brand-muted mt-5 max-w-2xl" />
                    <Actions d={d} />
                </div>
            </div>
        </section>
    );
}

/** Very large words across the page, then the photo edge to edge. */
function Stacked({ d }: { d: D }) {
    return (
        <section className="bg-[var(--look-dark)] text-[var(--look-dark-text)]">
            <div className="mx-auto max-w-7xl px-4 pt-20 pb-12 sm:px-6 lg:pt-28">
                <Eyebrow d={d} onDark />
                <Title d={d} className="mt-5 text-6xl leading-[0.95] uppercase sm:text-8xl lg:text-[8.5rem]" />
                <div className="mt-10 grid gap-8 lg:grid-cols-[1fr_1.2fr] lg:items-end">
                    <Text d={d} className="max-w-xl opacity-85" />
                    <div className="lg:justify-self-end">
                        <Actions d={d} onDark />
                    </div>
                </div>
            </div>
            <Photo src={str(d.image)} className="h-[56vh] min-h-80 w-full" />
        </section>
    );
}

/** Warm and personal: words on the left, the photo in a tall arch on the right. */
function Arch({ d }: { d: D }) {
    return (
        <section className="overflow-hidden bg-[var(--look-surface)]">
            <div className="mx-auto grid max-w-6xl items-center gap-14 px-4 py-20 sm:px-6 lg:grid-cols-[1.1fr_1fr] lg:py-24">
                <div>
                    <Eyebrow d={d} />
                    <Title d={d} className="text-brand-ink mt-5 text-5xl leading-[1.04] sm:text-6xl" />
                    <Text d={d} className="text-brand-muted mt-6" />
                    <Actions d={d} />
                </div>
                <div className="relative mx-auto w-full max-w-md">
                    <div className="absolute -top-6 -right-6 size-40 rounded-full bg-[var(--look-accent)]/25" aria-hidden="true" />
                    <Photo src={str(d.image)} className="relative aspect-[4/5] w-full rounded-t-full rounded-b-[var(--look-radius)] shadow-2xl" />
                </div>
            </div>
        </section>
    );
}

/** For new homes and projects: a big photo, then the headline and the details side by side. */
function Project({ d }: { d: D }) {
    return (
        <section className="bg-white">
            <div className="relative">
                <Photo src={str(d.image)} className="h-[62vh] min-h-80 w-full" />
                {str(d.eyebrow) && (
                    <span className="absolute bottom-6 left-4 rounded-full bg-[var(--look-accent)] px-4 py-2 text-sm font-semibold text-white shadow-lg sm:left-10">
                        {str(d.eyebrow)}
                    </span>
                )}
            </div>
            <div className="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:py-20">
                <Title d={d} className="text-brand-ink text-5xl leading-[1.04] sm:text-6xl" />
                <div>
                    <Text d={d} className="text-brand-muted" />
                    <Actions d={d} />
                </div>
            </div>
        </section>
    );
}

const VIEWS: Record<(typeof HERO_STYLES)[number], (p: { d: D }) => ReactNode> = {
    split_photo: SplitPhoto,
    fullscreen: Fullscreen,
    magazine: Magazine,
    card: Card,
    stacked: Stacked,
    arch: Arch,
    project: Project,
};

/** The hero for one of the template styles, or null for the older styles drawn in sections.tsx. */
export function StyledHero({ d }: { d: D }) {
    const style = str(d.style) as (typeof HERO_STYLES)[number];
    const View = VIEWS[style];
    return View ? <View d={d} /> : null;
}
