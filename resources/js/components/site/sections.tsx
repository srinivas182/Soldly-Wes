import { Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Camera,
    Check,
    CheckCircle2,
    Clock,
    FileText,
    Globe,
    House,
    MessageCircle,
    ShieldCheck,
    Sparkles,
    Tag,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { useState, type FormEventHandler, type ReactNode } from 'react';

import { AgentProfile, RecentSales, type AgentCardData } from '@/components/site/agent-sections';
import { HERO_STYLES, StyledHero } from '@/components/site/hero-styles';
import {
    AppraisalSplit,
    FeaturedListing,
    Gallery,
    HeroSearch,
    HomesGrid,
    ImageBand,
    ImageCards,
    Numbers,
    Reveal,
    SpotlightReviews,
    TeamPortraits,
    type NumbersData,
} from '@/components/site/sections-extra';
import { PackageChannels } from '@/components/soldly/package-channels';
import { type PropertyCardData } from '@/components/soldly/property-card';
import { TeamGrid, type TeamMember } from '@/components/soldly/team-grid';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

/** A section as stored by the website builder (Sprint 19.4). */
export interface SiteSection {
    id: string;
    type: string;
    hidden?: boolean;
    /** Not shown on phones (Sprint 30.5). */
    hide_mobile?: boolean;
    data: Record<string, unknown>;
}

interface Testimonial {
    name: string;
    role: string;
    rating: number | null;
    text: string;
}

interface SuburbFigures {
    name: string;
    for_sale: number;
    sold: number;
    search_url: string;
}

interface PlanItem {
    slug: string;
    name: string;
    summary: string | null;
    monthly_price_cents?: number;
    price_cents?: number;
    billing_note?: string | null;
    channels?: string[];
    features: string[] | null;
    highlighted: boolean;
}

interface ResultsData {
    ready: boolean;
    needed: number;
    count: number;
    median_days: number | null;
    price_vs_guide: number | null;
    reviews?: number;
    rating?: number | null;
}

/** Live figures the server worked out for this page. */
export interface SiteLive {
    pricing?: { kind: 'plans' | 'packages'; items: PlanItem[] };
    results?: ResultsData;
    listings?: PropertyCardData[];
    team?: TeamMember[];
    testimonials?: Testimonial[];
    suburbs?: Record<string, SuburbFigures>;
    numbers?: NumbersData;
    /** Sprint 33.2: on an agent's own site, messages go to the agent. */
    contact_url?: string;
    /** Example homes or figures in a template preview (Sprint 30.7b). */
    examples?: boolean;
    /** Sprint 51.8: the agent at the top of their own site, and their recent sales. */
    agent?: AgentCardData;
    sold?: PropertyCardData[];
}

const icons: Record<string, LucideIcon> = {
    sparkles: Sparkles,
    globe: Globe,
    shield: ShieldCheck,
    camera: Camera,
    message: MessageCircle,
    chart: BarChart3,
    file: FileText,
    users: Users,
    home: House,
    clock: Clock,
    tag: Tag,
    check: Check,
};

export const str = (v: unknown): string => (typeof v === 'string' ? v : '');
export const list = (v: unknown): Record<string, unknown>[] =>
    Array.isArray(v) ? (v.filter((i) => i && typeof i === 'object') as Record<string, unknown>[]) : [];

/** A link that stays in the app for pages on this site and leaves it for anything else. */
export function SmartLink({ href, className, children }: { href: string; className?: string; children: ReactNode }) {
    if (href.startsWith('/') && !href.startsWith('//')) {
        return (
            <Link href={href} className={className}>
                {children}
            </Link>
        );
    }
    return (
        <a href={href} className={className} {...(href.startsWith('https://') ? { rel: 'noopener' } : {})}>
            {children}
        </a>
    );
}

export function Button({
    href,
    label,
    variant = 'primary',
    onDark = false,
}: {
    href: string;
    label: string;
    variant?: 'primary' | 'secondary';
    onDark?: boolean;
}) {
    if (!href || !label) return null;
    return (
        <SmartLink
            href={href}
            className={cn(
                'inline-flex min-h-12 items-center justify-center rounded-full px-6 text-base font-semibold transition focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none',
                variant === 'primary'
                    ? onDark
                        ? // On a background in the main colour, the main button is white (Sprint 20.3).
                          'text-brand-ink bg-white shadow-sm hover:bg-white/90'
                        : 'bg-[var(--site-primary)] text-[var(--site-primary-text)] hover:brightness-110'
                    : onDark
                      ? 'border border-white/40 text-white hover:bg-white/10'
                      : 'border-brand-line text-brand-ink border bg-white hover:bg-black/[0.03]',
            )}
        >
            {label}
        </SmartLink>
    );
}

export function Heading({ text, sub, center = false }: { text: string; sub?: string; center?: boolean }) {
    if (!text && !sub) return null;
    return (
        <div className={cn('mb-10 max-w-2xl', center && 'mx-auto text-center')}>
            {text && (
                <h2
                    data-field="heading"
                    className="text-brand-ink font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-4xl"
                >
                    {text}
                </h2>
            )}
            {sub && (
                <p data-field="text" className="text-brand-muted mt-4 text-lg leading-relaxed">
                    {sub}
                </p>
            )}
        </div>
    );
}

/**
 * Plain text with a few marks: **bold**, [link](https://…) and lines starting with "- " as a list.
 * Built as React elements, so nothing typed in the editor is ever treated as HTML.
 */
export function RichText({ text }: { text: string }) {
    const inline = (line: string, key: string): ReactNode[] => {
        const out: ReactNode[] = [];
        const re = /\*\*([^*]+)\*\*|\[([^\]]+)\]\(((?:https:\/\/|\/|mailto:|tel:)[^)\s]+)\)/g;
        let last = 0;
        let m: RegExpExecArray | null;
        let i = 0;
        while ((m = re.exec(line)) !== null) {
            if (m.index > last) out.push(line.slice(last, m.index));
            if (m[1]) out.push(<strong key={`${key}-b${i++}`}>{m[1]}</strong>);
            else
                out.push(
                    <SmartLink key={`${key}-a${i++}`} href={m[3]} className="text-[var(--site-primary)] underline underline-offset-2">
                        {m[2]}
                    </SmartLink>,
                );
            last = m.index + m[0].length;
        }
        if (last < line.length) out.push(line.slice(last));
        return out;
    };

    const blocks = text.split(/\n{2,}/).filter((b) => b.trim() !== '');
    return (
        <div className="text-brand-ink/90 space-y-4 text-lg leading-relaxed">
            {blocks.map((block, b) => {
                const lines = block.split('\n');
                if (lines.every((l) => l.trim().startsWith('- '))) {
                    return (
                        <ul key={b} className="list-disc space-y-1.5 pl-6">
                            {lines.map((l, i) => (
                                <li key={i}>{inline(l.trim().slice(2), `${b}-${i}`)}</li>
                            ))}
                        </ul>
                    );
                }
                return (
                    <p key={b}>
                        {lines.map((l, i) => (
                            <span key={i}>
                                {i > 0 && <br />}
                                {inline(l, `${b}-${i}`)}
                            </span>
                        ))}
                    </p>
                );
            })}
        </div>
    );
}

export function Container({
    children,
    className,
    tone = 'plain',
    id,
}: {
    children: ReactNode;
    className?: string;
    tone?: 'plain' | 'soft';
    id?: string;
}) {
    return (
        <section id={id} className={cn(tone === 'soft' ? 'bg-[var(--look-surface)]' : 'bg-white', className)}>
            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-24">{children}</div>
        </section>
    );
}

/** A full-width photo with the headline over it, like the leading agency templates (Sprint 30.7). */
function BannerHero({ d }: { d: Record<string, unknown> }) {
    const image = str(d.image);
    return (
        <section className="relative isolate overflow-hidden bg-[var(--site-primary)] text-white">
            {image && <img src={image} alt="" className="absolute inset-0 -z-10 size-full object-cover" loading="eager" />}
            <div className="absolute inset-0 -z-10 bg-gradient-to-r from-black/70 via-black/45 to-black/10" aria-hidden="true" />
            <div className="mx-auto flex min-h-[78vh] max-w-6xl items-center px-4 py-28 sm:px-6 lg:py-36">
                <div className="max-w-3xl">
                    {str(d.eyebrow) && (
                        <p className="mb-6 inline-flex rounded-full bg-white/15 px-4 py-1.5 text-sm font-semibold tracking-[0.14em] [text-transform:var(--look-eyebrow-case)] backdrop-blur">
                            {str(d.eyebrow)}
                        </p>
                    )}
                    <h1
                        data-field="heading"
                        className="font-[family-name:var(--site-heading)] text-5xl leading-[1.03] font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-6xl lg:text-7xl"
                    >
                        {str(d.heading)}
                    </h1>
                    {str(d.text) && (
                        <p data-field="text" className="mt-6 max-w-2xl text-lg leading-relaxed opacity-95 sm:text-xl">
                            {str(d.text)}
                        </p>
                    )}
                    {d.show_search === true ? (
                        <HeroSearch initial={str(d.search_default) === 'rent' ? 'rent' : 'buy'} />
                    ) : (
                        <div className="mt-9 flex flex-wrap gap-3">
                            <Button href={str(d.primary_href)} label={str(d.primary_label)} onDark />
                            <Button href={str(d.secondary_href)} label={str(d.secondary_label)} variant="secondary" onDark />
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

function Hero({ d }: { d: Record<string, unknown> }) {
    const style = str(d.style) || 'split';
    if (style === 'banner') return <BannerHero d={d} />;
    if ((HERO_STYLES as readonly string[]).includes(style)) return <StyledHero d={d} />;
    const image = str(d.image);
    const dark = style === 'dark';
    const centered = style === 'centered' || (!image && style === 'split');
    return (
        <section
            className={cn('relative overflow-hidden', dark ? 'bg-[var(--site-primary)] text-[var(--site-primary-text)]' : 'bg-[var(--look-surface)]')}
        >
            <div
                className={cn(
                    'mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:px-6 lg:py-28',
                    !centered && image ? 'lg:grid-cols-[1.05fr_1fr]' : '',
                    centered && 'text-center',
                )}
            >
                <div className={cn(centered && 'mx-auto max-w-3xl')}>
                    {str(d.eyebrow) && (
                        <p
                            className={cn(
                                'mb-5 inline-flex rounded-full px-3.5 py-1 text-sm font-semibold',
                                dark ? 'bg-white/15' : 'bg-[var(--site-primary)]/10 text-[var(--site-primary)]',
                            )}
                        >
                            {str(d.eyebrow)}
                        </p>
                    )}
                    <h1
                        data-field="heading"
                        className={cn(
                            'font-[family-name:var(--site-heading)] text-4xl leading-[1.08] font-bold tracking-tight sm:text-5xl lg:text-6xl',
                            !dark && 'text-brand-ink',
                        )}
                    >
                        {str(d.heading)}
                    </h1>
                    {str(d.text) && (
                        <p data-field="text" className={cn('mt-6 text-lg leading-relaxed sm:text-xl', dark ? 'opacity-90' : 'text-brand-muted')}>
                            {str(d.text)}
                        </p>
                    )}
                    {d.show_search === true ? (
                        <div className={cn(centered && 'flex justify-center')}>
                            <HeroSearch initial={str(d.search_default) === 'rent' ? 'rent' : 'buy'} />
                        </div>
                    ) : (
                        <div className={cn('mt-9 flex flex-wrap gap-3', centered && 'justify-center')}>
                            <Button href={str(d.primary_href)} label={str(d.primary_label)} onDark={dark} />
                            <Button href={str(d.secondary_href)} label={str(d.secondary_label)} variant="secondary" onDark={dark} />
                        </div>
                    )}
                </div>
                {image && !centered && (
                    <div className="relative">
                        <div className="absolute -inset-4 rounded-[2rem] bg-[var(--site-primary)]/10 blur-2xl" aria-hidden="true" />
                        <img
                            src={image}
                            alt=""
                            className="relative aspect-[4/3] w-full rounded-[var(--look-radius)] object-cover shadow-xl"
                            loading="eager"
                        />
                    </div>
                )}
            </div>
        </section>
    );
}

function Features({ d }: { d: Record<string, unknown> }) {
    return (
        <Container>
            <Heading text={str(d.heading)} sub={str(d.text)} center />
            <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                {list(d.items).map((item, i) => {
                    const Icon = icons[str(item.icon)] ?? Sparkles;
                    return (
                        <li key={i} className="border-brand-line rounded-2xl border bg-white p-7 transition hover:-translate-y-0.5 hover:shadow-lg">
                            <span className="inline-flex size-12 items-center justify-center rounded-xl bg-[var(--site-primary)]/10 text-[var(--site-primary)]">
                                <Icon className="size-6" aria-hidden="true" />
                            </span>
                            <h3 className="text-brand-ink mt-5 text-lg font-semibold">{str(item.title)}</h3>
                            <p className="text-brand-muted mt-2 leading-relaxed">{str(item.text)}</p>
                        </li>
                    );
                })}
            </ul>
        </Container>
    );
}

function Steps({ d }: { d: Record<string, unknown> }) {
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} center />
            <ol className={cn('grid gap-8', list(d.items).length === 4 ? 'md:grid-cols-2 lg:grid-cols-4' : 'md:grid-cols-3')}>
                {list(d.items).map((item, i) => (
                    <li key={i} className="relative">
                        <span className="inline-flex size-11 items-center justify-center rounded-full bg-[var(--site-primary)] text-lg font-bold text-[var(--site-primary-text)]">
                            {i + 1}
                        </span>
                        <h3 className="text-brand-ink mt-4 text-lg font-semibold">{str(item.title)}</h3>
                        <p className="text-brand-muted mt-2 leading-relaxed">{str(item.text)}</p>
                    </li>
                ))}
            </ol>
        </Container>
    );
}

function ImageText({ d }: { d: Record<string, unknown> }) {
    const image = str(d.image);
    const left = str(d.image_side) === 'left';
    return (
        <Container>
            <div className={cn('grid items-center gap-12', image && 'lg:grid-cols-2')}>
                <div className={cn(left && image && 'lg:order-2')}>
                    <h2 className="text-brand-ink font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-4xl">
                        {str(d.heading)}
                    </h2>
                    <div className="mt-5">
                        <RichText text={str(d.text)} />
                    </div>
                    <div className="mt-8">
                        <Button href={str(d.button_href)} label={str(d.button_label)} />
                    </div>
                </div>
                {image && (
                    <img src={image} alt="" className="aspect-[4/3] w-full rounded-[var(--look-radius)] object-cover shadow-lg" loading="lazy" />
                )}
            </div>
        </Container>
    );
}

function Stats({ d }: { d: Record<string, unknown> }) {
    const items = list(d.items);
    return (
        <section className="bg-[var(--site-primary)] text-[var(--site-primary-text)]">
            <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
                {str(d.heading) && <h2 className="mb-8 text-center text-2xl font-semibold">{str(d.heading)}</h2>}
                <dl
                    className={cn(
                        'grid gap-8 text-center',
                        items.length >= 4 ? 'sm:grid-cols-4' : items.length === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2',
                    )}
                >
                    {items.map((item, i) => (
                        <div key={i}>
                            <dt className="sr-only">{str(item.label)}</dt>
                            <dd className="text-4xl font-bold tracking-tight sm:text-5xl">{str(item.value)}</dd>
                            <dd className="mt-2 opacity-85">{str(item.label)}</dd>
                        </div>
                    ))}
                </dl>
            </div>
        </section>
    );
}

function Comparison({ d }: { d: Record<string, unknown> }) {
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} center />
            <div className="border-brand-line mx-auto max-w-4xl overflow-hidden rounded-2xl border bg-white">
                <table className="w-full text-left">
                    <thead>
                        <tr className="bg-black/[0.02]">
                            <th scope="col" className="p-4 font-medium">
                                <span className="sr-only">Feature</span>
                            </th>
                            <th scope="col" className="p-4 font-semibold text-[var(--site-primary)]">
                                {str(d.ours_label) || 'Us'}
                            </th>
                            <th scope="col" className="text-brand-muted p-4 font-semibold">
                                {str(d.theirs_label) || 'Others'}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {list(d.items).map((row, i) => (
                            <tr key={i} className="border-brand-line border-t">
                                <th scope="row" className="text-brand-ink p-4 font-medium">
                                    {str(row.label)}
                                </th>
                                <td className="p-4 font-medium">
                                    <span className="inline-flex items-center gap-2">
                                        <Check className="size-4 text-[var(--site-primary)]" aria-hidden="true" />
                                        {str(row.ours)}
                                    </span>
                                </td>
                                <td className="text-brand-muted p-4">{str(row.theirs)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Container>
    );
}

function Pricing({ d, live }: { d: Record<string, unknown>; live?: SiteLive['pricing'] }) {
    const items = live?.items ?? [];
    return (
        <Container>
            <Heading text={str(d.heading)} sub={str(d.text)} center />
            {items.length === 0 ? (
                <p className="text-brand-muted text-center">Prices will show here once they are set up.</p>
            ) : (
                <ul className={cn('grid gap-6', items.length >= 3 ? 'lg:grid-cols-3' : 'md:grid-cols-2')}>
                    {items.map((item) => {
                        const cents = live?.kind === 'plans' ? item.monthly_price_cents : item.price_cents;
                        return (
                            <li
                                key={item.slug}
                                className={cn(
                                    'relative flex flex-col rounded-2xl border bg-white p-7',
                                    item.highlighted
                                        ? 'border-[var(--site-primary)] shadow-xl ring-1 ring-[var(--site-primary)]'
                                        : 'border-brand-line',
                                )}
                            >
                                {item.highlighted && (
                                    <span className="absolute -top-3 left-7 rounded-full bg-[var(--site-primary)] px-3 py-1 text-xs font-semibold text-[var(--site-primary-text)]">
                                        Most popular
                                    </span>
                                )}
                                <h3 className="text-brand-ink text-lg font-semibold">{item.name}</h3>
                                {item.summary && <p className="text-brand-muted mt-1 text-sm">{item.summary}</p>}
                                <p className="text-brand-ink mt-5 text-4xl font-bold tracking-tight">
                                    {cents === undefined || cents === null ? '' : cents === 0 ? 'Free' : formatCents(cents)}
                                    {live?.kind === 'plans' && cents ? (
                                        <span className="text-brand-muted text-base font-medium"> / month</span>
                                    ) : null}
                                </p>
                                {item.billing_note && <p className="text-brand-muted mt-1 text-xs">{item.billing_note}</p>}
                                {live?.kind === 'packages' && <PackageChannels channels={item.channels} className="mt-3" />}
                                <ul className="mt-6 flex-1 space-y-2.5 text-sm">
                                    {(item.features ?? []).map((f) => (
                                        <li key={f} className="flex gap-2.5">
                                            <Check className="mt-0.5 size-4 shrink-0 text-[var(--site-primary)]" aria-hidden="true" />
                                            {f}
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Container>
    );
}

function Faq({ d }: { d: Record<string, unknown> }) {
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} center />
            <div className="mx-auto max-w-3xl space-y-3">
                {list(d.items).map((item, i) => (
                    <details key={i} className="group border-brand-line rounded-xl border bg-white p-5 open:shadow-sm">
                        <summary className="text-brand-ink flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold">
                            {str(item.question)}
                            <span className="text-2xl text-[var(--site-primary)] transition group-open:rotate-45" aria-hidden="true">
                                +
                            </span>
                        </summary>
                        <div className="mt-3">
                            <RichText text={str(item.answer)} />
                        </div>
                    </details>
                ))}
            </div>
        </Container>
    );
}

function Cta({ d }: { d: Record<string, unknown> }) {
    return (
        <section className="bg-white px-4 py-16 sm:px-6">
            <div className="mx-auto max-w-5xl rounded-[var(--look-radius)] bg-[var(--site-primary)] px-6 py-14 text-center text-[var(--site-primary-text)] sm:px-12">
                <h2 className="font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-4xl">
                    {str(d.heading)}
                </h2>
                {str(d.text) && <p className="mx-auto mt-4 max-w-2xl text-lg opacity-90">{str(d.text)}</p>}
                {str(d.button_label) && str(d.button_href) && (
                    <SmartLink
                        href={str(d.button_href)}
                        className="text-brand-ink mt-8 inline-flex min-h-12 items-center rounded-full bg-white px-7 font-semibold hover:bg-white/90"
                    >
                        {str(d.button_label)}
                    </SmartLink>
                )}
            </div>
        </section>
    );
}

function TextSection({ d }: { d: Record<string, unknown> }) {
    return (
        <section className="bg-white">
            <div className="mx-auto max-w-3xl px-4 py-16 sm:px-6">
                {str(d.heading) && (
                    <h2 className="text-brand-ink mb-6 font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)]">
                        {str(d.heading)}
                    </h2>
                )}
                <RichText text={str(d.body)} />
            </div>
        </section>
    );
}

function Results({ d, live }: { d: Record<string, unknown>; live?: ResultsData }) {
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} center />
            {!live || !live.ready ? (
                <p className="text-brand-muted text-center">
                    Results appear here once there are {live?.needed ?? 5} settled sales, so every figure is real.
                </p>
            ) : (
                <dl className="mx-auto grid max-w-4xl gap-6 text-center sm:grid-cols-3">
                    <div className="border-brand-line rounded-2xl border bg-white p-6">
                        <dt className="text-brand-muted text-sm">Settled sales (12 months)</dt>
                        <dd className="text-brand-ink mt-2 text-4xl font-bold">{live.count}</dd>
                    </div>
                    {live.median_days !== null && (
                        <div className="border-brand-line rounded-2xl border bg-white p-6">
                            <dt className="text-brand-muted text-sm">Median days to sell</dt>
                            <dd className="text-brand-ink mt-2 text-4xl font-bold">{live.median_days}</dd>
                        </div>
                    )}
                    {live.price_vs_guide !== null && (
                        <div className="border-brand-line rounded-2xl border bg-white p-6">
                            <dt className="text-brand-muted text-sm">Sale price vs estimate</dt>
                            <dd className="text-brand-ink mt-2 text-4xl font-bold">{live.price_vs_guide}%</dd>
                        </div>
                    )}
                </dl>
            )}
        </Container>
    );
}

function Team({ d, live }: { d: Record<string, unknown>; live?: TeamMember[] }) {
    if (!live || live.length === 0) return null;
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} />
            <TeamGrid team={live} />
        </Container>
    );
}

function Estimate({ d }: { d: Record<string, unknown> }) {
    const [address, setAddress] = useState('');
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/estimate', address.trim() ? { address: address.trim() } : {});
    };
    return (
        <section className="bg-[var(--site-primary)] text-[var(--site-primary-text)]">
            <div className="mx-auto max-w-4xl px-4 py-16 text-center sm:px-6">
                <h2 className="font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-4xl">
                    {str(d.heading)}
                </h2>
                {str(d.text) && <p className="mt-3 text-lg opacity-90">{str(d.text)}</p>}
                <form
                    onSubmit={submit}
                    className="mx-auto mt-8 flex max-w-2xl flex-col gap-3 sm:flex-row"
                    role="search"
                    aria-label="Start a price estimate"
                >
                    <label htmlFor="site-estimate-address" className="sr-only">
                        Your address
                    </label>
                    <input
                        id="site-estimate-address"
                        value={address}
                        onChange={(e) => setAddress(e.target.value)}
                        placeholder="Start typing your address"
                        autoComplete="street-address"
                        className="text-brand-ink min-h-14 flex-1 rounded-full bg-white px-6 text-base outline-none focus-visible:ring-4 focus-visible:ring-white/40"
                    />
                    <button type="submit" className="bg-brand-ink min-h-14 rounded-full px-8 font-semibold text-white hover:brightness-125">
                        Get my estimate
                    </button>
                </form>
            </div>
        </section>
    );
}

/** A YouTube or Vimeo link as a privacy-friendly embed address, or null for anything else. */
export function videoEmbed(url: string): string | null {
    const yt = url.match(/^https:\/\/(?:www\.)?(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,20})/);
    if (yt) return `https://www.youtube-nocookie.com/embed/${yt[1]}`;
    const vimeo = url.match(/^https:\/\/(?:www\.)?vimeo\.com\/(\d{4,12})/);
    if (vimeo) return `https://player.vimeo.com/video/${vimeo[1]}?dnt=1`;
    return null;
}

function Testimonials({ d, live }: { d: Record<string, unknown>; live?: Testimonial[] }) {
    const items = (live ?? []).slice(0, Number(str(d.count) || '3'));
    if (items.length === 0) return null;
    return (
        <Container tone="soft">
            <Heading text={str(d.heading)} center />
            <ul className="grid gap-6 md:grid-cols-3">
                {items.map((t, i) => (
                    <li key={i} className="border-brand-line flex flex-col rounded-[var(--look-radius)] border bg-white p-6">
                        {t.rating !== null && (
                            <p className="text-[var(--site-primary)]" aria-label={`${t.rating} out of 5 stars`}>
                                {'★'.repeat(t.rating)}
                                <span className="text-brand-line">{'★'.repeat(Math.max(0, 5 - t.rating))}</span>
                            </p>
                        )}
                        <blockquote className="mt-3 flex-1 leading-relaxed">{t.text}</blockquote>
                        <p className="text-brand-muted mt-4 text-sm">
                            {t.name}, {t.role.toLowerCase()} · verified sale
                        </p>
                    </li>
                ))}
            </ul>
        </Container>
    );
}

function Video({ d }: { d: Record<string, unknown> }) {
    const embed = videoEmbed(str(d.url));
    if (!embed) return null;
    return (
        <Container>
            <Heading text={str(d.heading)} center />
            <div className="mx-auto aspect-video max-w-4xl overflow-hidden rounded-[var(--look-radius)] bg-black shadow-lg">
                <iframe
                    src={embed}
                    title={str(d.heading) || 'Video'}
                    className="size-full"
                    loading="lazy"
                    allow="accelerometer; encrypted-media; gyroscope; picture-in-picture"
                    allowFullScreen
                />
            </div>
            {str(d.caption) && <p className="text-brand-muted mx-auto mt-4 max-w-3xl text-center">{str(d.caption)}</p>}
        </Container>
    );
}

function SuburbProfile({ d, live }: { d: Record<string, unknown>; live?: SuburbFigures }) {
    const image = str(d.image);
    return (
        <Container>
            <div className={cn('grid items-center gap-12', image && 'lg:grid-cols-2')}>
                <div>
                    <h2
                        data-field="heading"
                        className="text-brand-ink font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-4xl"
                    >
                        {str(d.heading)}
                    </h2>
                    <div className="mt-5" data-field="text">
                        <RichText text={str(d.text)} />
                    </div>
                    {live && (
                        <dl className="mt-8 grid max-w-sm grid-cols-2 gap-4">
                            <div className="rounded-2xl bg-[var(--look-surface)] p-4">
                                <dt className="text-brand-muted text-sm">For sale now</dt>
                                <dd className="text-3xl font-bold">{live.for_sale}</dd>
                            </div>
                            <div className="rounded-2xl bg-[var(--look-surface)] p-4">
                                <dt className="text-brand-muted text-sm">Sold this year</dt>
                                <dd className="text-3xl font-bold">{live.sold}</dd>
                            </div>
                        </dl>
                    )}
                    {live && live.for_sale > 0 && (
                        <div className="mt-8">
                            <Button href={live.search_url} label={`Homes for sale in ${live.name}`} />
                        </div>
                    )}
                </div>
                {image && (
                    <img src={image} alt="" className="aspect-[4/3] w-full rounded-[var(--look-radius)] object-cover shadow-lg" loading="lazy" />
                )}
            </div>
        </Container>
    );
}

function MapSection({ d }: { d: Record<string, unknown> }) {
    const address = str(d.address);
    if (!address) return null;
    return (
        <Container tone="soft">
            <div className="grid gap-8 lg:grid-cols-[1fr_1.6fr] lg:items-center">
                <div>
                    <h2
                        data-field="heading"
                        className="text-brand-ink font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)]"
                    >
                        {str(d.heading)}
                    </h2>
                    <p className="mt-4 text-lg">{address}</p>
                    {str(d.text) && <p className="text-brand-muted mt-2">{str(d.text)}</p>}
                    <a
                        href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`}
                        className="mt-5 inline-flex min-h-11 items-center font-semibold text-[var(--site-primary)] underline"
                        rel="noopener"
                    >
                        Get directions
                    </a>
                </div>
                <iframe
                    title={`Map of ${address}`}
                    src={`https://maps.google.com/maps?q=${encodeURIComponent(address)}&output=embed`}
                    className="aspect-[4/3] w-full rounded-[var(--look-radius)] border-0 shadow-lg"
                    loading="lazy"
                    referrerPolicy="no-referrer-when-downgrade"
                />
            </div>
        </Container>
    );
}

/** Sprint 54.4 (owner, 23 Dec 2026): a proper thank-you after "Send us a message": who has it, what happens next, where to go. */
export function MessageSent({ name, email, message }: { name: string; email: string; message: string }) {
    const site = usePage<SharedData>().props.storefront;
    const agency = site?.name ?? 'our team';
    const first = name.trim().split(/\s+/)[0] ?? '';
    const phone = site?.contact?.phone;
    return (
        <div role="status" className="rounded-[var(--look-radius)] border border-[var(--site-primary)]/20 bg-white p-6 shadow-sm sm:p-8">
            <div className="flex items-start gap-4">
                <CheckCircle2 className="mt-1 size-8 shrink-0 text-[var(--site-primary)]" aria-hidden />
                <div className="min-w-0">
                    <h3 className="text-brand-ink font-[family-name:var(--site-heading)] text-2xl font-semibold">
                        Thank you{first ? `, ${first}` : ''}. Your message is with {agency}.
                    </h3>
                    <p className="text-brand-muted mt-2">
                        A member of the team will reply{email ? ` to ${email}` : ''}, usually within one business day.
                    </p>
                </div>
            </div>
            {message.trim() !== '' && (
                <div className="mt-6 rounded-xl bg-[var(--look-surface)] p-4">
                    <p className="text-brand-muted text-xs font-semibold">Your message</p>
                    <p className="mt-1 [overflow-wrap:anywhere] whitespace-pre-line">{message}</p>
                </div>
            )}
            <h4 className="mt-6 font-semibold">While you wait</h4>
            <div className="mt-3 flex flex-wrap gap-3">
                <Link
                    href="/properties"
                    className="inline-flex min-h-11 items-center rounded-[var(--look-radius)] bg-[var(--site-primary)] px-5 font-semibold text-white"
                >
                    See homes for sale
                </Link>
                <Link
                    href="/"
                    className="border-brand-line inline-flex min-h-11 items-center rounded-[var(--look-radius)] border bg-white px-5 font-semibold"
                >
                    Back to the home page
                </Link>
                {phone && (
                    <a href={`tel:${phone.replace(/\s+/g, '')}`} className="inline-flex min-h-11 items-center px-2 font-semibold underline">
                        Need us sooner? Call {phone}
                    </a>
                )}
            </div>
        </div>
    );
}

function ContactForm({ d, url }: { d: Record<string, unknown>; url?: string }) {
    const [data, setData] = useState({ name: '', email: '', phone: '', message: '', website: '' });
    const [state, setState] = useState<'idle' | 'sending' | 'sent'>('idle');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const field = 'border-brand-line mt-1 block min-h-11 w-full rounded-xl border bg-white px-4 py-2.5';
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(url ?? '/contact-us', url ? { ...data, kind: 'message' } : data, {
            preserveScroll: true,
            onStart: () => setState('sending'),
            onSuccess: () => setState('sent'),
            onError: (errs) => {
                setErrors(errs);
                setState('idle');
            },
        });
    };
    return (
        <Container id="contact">
            <div className="mx-auto max-w-2xl">
                <Heading text={str(d.heading)} sub={str(d.text)} center />
                {state === 'sent' ? (
                    <MessageSent name={data.name} email={data.email} message={data.message} />
                ) : (
                    <form onSubmit={submit} className="space-y-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Name
                                <input
                                    className={field}
                                    value={data.name}
                                    autoComplete="name"
                                    onChange={(e) => setData({ ...data, name: e.target.value })}
                                />
                                {errors.name && <span className="text-sm text-red-700">{errors.name}</span>}
                            </label>
                            <label className="block text-sm font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    value={data.email}
                                    autoComplete="email"
                                    onChange={(e) => setData({ ...data, email: e.target.value })}
                                />
                                {errors.email && <span className="text-sm text-red-700">{errors.email}</span>}
                            </label>
                        </div>
                        <label className="block text-sm font-medium">
                            Phone (optional)
                            <input
                                className={field}
                                value={data.phone}
                                autoComplete="tel"
                                onChange={(e) => setData({ ...data, phone: e.target.value })}
                            />
                            {errors.phone && <span className="text-sm text-red-700">{errors.phone}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Message
                            <textarea
                                className={field}
                                rows={5}
                                value={data.message}
                                onChange={(e) => setData({ ...data, message: e.target.value })}
                            />
                            {errors.message && <span className="text-sm text-red-700">{errors.message}</span>}
                        </label>
                        <input
                            type="text"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden="true"
                            className="hidden"
                            value={data.website}
                            onChange={(e) => setData({ ...data, website: e.target.value })}
                        />
                        <button
                            type="submit"
                            disabled={state === 'sending'}
                            className="inline-flex min-h-12 items-center rounded-full bg-[var(--site-primary)] px-6 font-semibold text-[var(--site-primary-text)] disabled:opacity-60"
                        >
                            {str(d.button_label) || 'Send'}
                        </button>
                    </form>
                )}
            </div>
        </Container>
    );
}

function LogoStrip({ d }: { d: Record<string, unknown> }) {
    const items = list(d.items).filter((i) => str(i.image));
    if (items.length === 0) return null;
    const logo = (item: Record<string, unknown>, i: number, hidden = false) => {
        const img = (
            <img
                src={str(item.image)}
                alt={hidden ? '' : str(item.name)}
                className="h-12 w-auto object-contain opacity-80 grayscale transition hover:opacity-100 hover:grayscale-0"
                loading="lazy"
            />
        );
        return (
            <li key={`${hidden ? 'b' : 'a'}${i}`} aria-hidden={hidden || undefined} className="shrink-0">
                {str(item.href) && !hidden ? <SmartLink href={str(item.href)}>{img}</SmartLink> : img}
            </li>
        );
    };
    return (
        <Container>
            <Heading text={str(d.heading)} center />
            {d.moving === true ? (
                <div className="overflow-hidden [mask-image:linear-gradient(to_right,transparent,black_10%,black_90%,transparent)]">
                    <ul className="flex w-max animate-[soldly-marquee_40s_linear_infinite] items-center gap-x-16 motion-reduce:animate-none">
                        {items.map((item, i) => logo(item, i))}
                        {items.map((item, i) => logo(item, i, true))}
                    </ul>
                </div>
            ) : (
                <ul className="flex flex-wrap items-center justify-center gap-x-10 gap-y-6">{items.map((item, i) => logo(item, i))}</ul>
            )}
        </Container>
    );
}

function TwoColumns({ d }: { d: Record<string, unknown> }) {
    return (
        <Container>
            <Heading text={str(d.heading)} />
            <div className="grid gap-10 md:grid-cols-2">
                {(['left', 'right'] as const).map((side) => (
                    <div key={side}>
                        {str(d[`${side}_heading`]) && (
                            <h3 className="text-brand-ink font-[family-name:var(--site-heading)] text-2xl font-bold">{str(d[`${side}_heading`])}</h3>
                        )}
                        <div className="mt-3">
                            <RichText text={str(d[`${side}_text`])} />
                        </div>
                    </div>
                ))}
            </div>
        </Container>
    );
}

/** One section, by type. Unknown types show nothing rather than breaking the page. */
export function SectionView({ section, live }: { section: SiteSection; live: SiteLive }) {
    const d = section.data ?? {};
    switch (section.type) {
        case 'hero':
            return <Hero d={d} />;
        case 'features':
            return <Features d={d} />;
        case 'steps':
            return <Steps d={d} />;
        case 'image_text':
            return <ImageText d={d} />;
        case 'stats':
            return <Stats d={d} />;
        case 'comparison':
            return <Comparison d={d} />;
        case 'pricing':
            return <Pricing d={d} live={live.pricing} />;
        case 'faq':
            return <Faq d={d} />;
        case 'cta':
            return <Cta d={d} />;
        case 'rich_text':
            return <TextSection d={d} />;
        case 'results':
            return <Results d={d} live={live.results} />;
        case 'listings':
            return <HomesGrid d={d} live={live.listings} />;
        case 'team':
            return str(d.style) === 'portraits' ? <TeamPortraits d={d} live={live.team} /> : <Team d={d} live={live.team} />;
        case 'estimate':
            return <Estimate d={d} />;
        case 'testimonials':
            return str(d.style) === 'spotlight' ? (
                <SpotlightReviews d={d} live={live.testimonials} examples={live.examples} />
            ) : (
                <Testimonials d={d} live={live.testimonials} />
            );
        case 'numbers':
            return <Numbers d={d} live={live.numbers} />;
        case 'featured_listing':
            return <FeaturedListing d={d} live={live.listings} />;
        case 'gallery':
            return <Gallery d={d} />;
        case 'image_cards':
            return <ImageCards d={d} />;
        case 'image_band':
            return <ImageBand d={d} />;
        case 'appraisal_split':
            return <AppraisalSplit d={d} />;
        case 'video':
            return <Video d={d} />;
        case 'suburb_profile':
            return <SuburbProfile d={d} live={live.suburbs?.[section.id]} />;
        case 'map':
            return <MapSection d={d} />;
        case 'contact_form':
            return <ContactForm d={d} url={live?.contact_url} />;
        case 'logo_strip':
            return <LogoStrip d={d} />;
        case 'two_columns':
            return <TwoColumns d={d} />;
        case 'agent_profile':
            return <AgentProfile d={d} agent={live.agent} />;
        case 'recent_sales':
            return <RecentSales d={d} live={live.sold} />;
        default:
            return null;
    }
}

/**
 * In the builder's preview (Sprint 30.5), a click on a section tells the editor which section and
 * which text was clicked, so it opens that field. Only the same site's editor hears it.
 */
function pickInEditor(e: React.MouseEvent<HTMLDivElement>, id: string) {
    if (typeof window === 'undefined' || window.parent === window) return;
    const target = e.target as HTMLElement;
    if (target.closest('a, button, input, textarea, select, iframe')) e.preventDefault();
    const field = target.closest<HTMLElement>('[data-field]')?.dataset.field ?? null;
    window.parent.postMessage({ source: 'soldly-builder', section: id, field }, window.location.origin);
}

export function SiteSections({ sections, live, editable = false }: { sections: SiteSection[]; live: SiteLive; editable?: boolean }) {
    return (
        <>
            {sections
                .filter((s) => !s.hidden)
                .map((section, i) => (
                    <div
                        key={section.id}
                        id={section.id}
                        className={cn(
                            'scroll-mt-6',
                            section.hide_mobile && 'max-md:hidden',
                            editable &&
                                'cursor-pointer outline-offset-[-3px] hover:outline-3 hover:outline-[var(--site-primary)] hover:outline-dashed',
                        )}
                        onClickCapture={editable ? (e) => pickInEditor(e, section.id) : undefined}
                    >
                        {i === 0 || section.type === 'numbers' ? (
                            <SectionView section={section} live={live} />
                        ) : (
                            <Reveal>
                                <SectionView section={section} live={live} />
                            </Reveal>
                        )}
                    </div>
                ))}
        </>
    );
}
