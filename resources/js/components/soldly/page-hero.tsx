import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

interface PageHeroProps {
    eyebrow?: string;
    title: string;
    intro?: ReactNode;
    actions?: ReactNode;
    /** Content that sits on the band's lower edge, e.g. a search box. */
    children?: ReactNode;
    className?: string;
}

/**
 * The top band of SoldSolo's marketing pages (Sprint 19.6): brand green, a short label, the page
 * title and one or two lines on what the page is for. Same on every page, so the site feels like one.
 */
export function PageHero({ eyebrow, title, intro, actions, children, className }: PageHeroProps) {
    return (
        <section className={cn('relative overflow-hidden bg-[var(--color-brand-green)] text-white', className)}>
            <div aria-hidden="true" className="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-white/5" />
            <div aria-hidden="true" className="pointer-events-none absolute -bottom-32 left-1/3 size-80 rounded-full bg-[#c8a24a]/10" />
            <div className="relative mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
                {eyebrow && <p className="mb-4 inline-flex rounded-full bg-white/15 px-3.5 py-1 text-sm font-semibold">{eyebrow}</p>}
                <h1 className="max-w-3xl text-4xl leading-tight font-bold tracking-tight sm:text-5xl">{title}</h1>
                {intro && <div className="mt-5 max-w-2xl text-lg leading-relaxed text-white/85">{intro}</div>}
                {actions && <div className="mt-8 flex flex-wrap gap-3">{actions}</div>}
                {children && <div className="mt-8">{children}</div>}
            </div>
        </section>
    );
}
