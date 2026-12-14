import { Check } from 'lucide-react';

import { Rich } from '@/components/soldly/listed-on';

/** One feature, as described in FeatureCatalogue (Sprint 36.2). */
export interface ShowcaseItem {
    title: string;
    body: string;
    sprint: string;
    top?: boolean;
}

export interface ShowcaseArea {
    title: string;
    intro: string;
    groups: { name: string; items: ShowcaseItem[] }[];
}

export type ShowcaseAreas = Record<string, ShowcaseArea>;

export const allItems = (area: ShowcaseArea): ShowcaseItem[] => area.groups.flatMap((g) => g.items);

/** The highlights of one audience, with a link to the rest (home page). */
export function AreaHighlights({ id, area }: { id: string; area: ShowcaseArea }) {
    const items = allItems(area);
    const top = items.filter((i) => i.top);

    return (
        <div id={id} className="border-brand-line scroll-mt-6 rounded-2xl border bg-white p-6">
            <h3 className="text-xl font-bold">{area.title}</h3>
            <p className="text-brand-muted mt-1">{area.intro}</p>
            <ul className="mt-4 space-y-3">
                {top.map((i) => (
                    <li key={i.title} className="flex gap-2.5">
                        <Check className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden="true" />
                        <span>
                            <span className="font-semibold">{i.title}.</span>{' '}
                            <span className="text-brand-muted">
                                <Rich text={i.body} />
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
            {items.length > top.length && (
                <a href={`/features#${id}`} className="text-brand-green mt-4 inline-block font-semibold underline">
                    See all {items.length}
                    <span className="sr-only"> {area.title.toLowerCase()}</span>
                </a>
            )}
        </div>
    );
}

/** Every feature of one audience, by group (/features). */
export function AreaFull({ id, area }: { id: string; area: ShowcaseArea }) {
    return (
        <section id={id} aria-labelledby={`${id}-title`} className="scroll-mt-6">
            <h2 id={`${id}-title`} className="text-2xl font-bold tracking-tight sm:text-3xl">
                {area.title}
            </h2>
            <p className="text-brand-muted mt-2 text-lg">{area.intro}</p>
            {area.groups.map((g) => (
                <div key={g.name} className="mt-6">
                    <h3 className="text-lg font-semibold">{g.name}</h3>
                    <ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {g.items.map((i) => (
                            <li key={i.title} className="border-brand-line rounded-2xl border bg-white p-5">
                                <p className="font-semibold">{i.title}</p>
                                <p className="text-brand-muted mt-1 text-sm leading-relaxed">
                                    <Rich text={i.body} />
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </section>
    );
}

/** "Recently added": the latest releases HQ published, so the site keeps up by itself. */
export function RecentlyAdded({ items }: { items: { id: number; title: string; body: string; date: string | null }[] }) {
    if (items.length === 0) return null;

    return (
        <section aria-labelledby="recent-title" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 id="recent-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                Recently added
            </h2>
            <p className="text-brand-muted mt-3 text-lg">Added as they ship. Many start as ideas sent in by agents and agencies.</p>
            <ul className="mt-8 grid gap-4 sm:grid-cols-2">
                {items.map((r) => (
                    <li key={r.id} className="border-brand-line rounded-2xl border bg-white p-5">
                        {r.date && (
                            <p className="text-brand-muted text-xs">
                                {new Date(r.date).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}
                            </p>
                        )}
                        <p className="mt-1 font-semibold">{r.title}</p>
                        <p className="text-brand-muted mt-1 text-sm">{r.body}</p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
