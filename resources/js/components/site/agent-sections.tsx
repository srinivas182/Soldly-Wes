/**
 * The agent's own sections (Sprint 51.8, owner 21 Dec 2026: "modern, the agent's photo, their rating, how to
 * connect, each template its own design"). The top section has six designs; all of them show the agent's photo,
 * name and title, star rating with the number of verified reviews, their numbers, and Call, Email and Book a
 * time. Everything comes from the agent's profile and real sales; nothing is made up outside a preview.
 */
import { CalendarDays, Mail, MapPin, Phone, Star } from 'lucide-react';
import { type ReactNode } from 'react';

import { type PropertyCardData } from '@/components/soldly/property-card';
import { cn } from '@/lib/utils';

import { str } from './sections';
import { Eyebrow, HomeCard, Title } from './sections-extra';

export interface AgentCardData {
    name: string;
    first: string;
    title: string | null;
    agency: string;
    photo: string | null;
    phone: string | null;
    licence: string | null;
    areas: string[];
    languages: string[];
    booking_url: string | null;
    numbers: { for_sale: number; sold: number; median_days: number | null; rating: number | null; reviews: number; examples: boolean };
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

/** The agent's photo; their initials in the brand colour when they haven't added one yet. */
function Portrait({ agent, className }: { agent: AgentCardData; className?: string }) {
    return agent.photo ? (
        <img src={agent.photo} alt={`${agent.name}, ${agent.title ?? 'real estate agent'}`} className={cn('object-cover', className)} />
    ) : (
        <span
            role="img"
            aria-label={agent.name}
            className={cn('flex items-center justify-center bg-[var(--site-primary)] font-bold text-[var(--site-primary-text)]', className)}
        >
            <span className="text-[min(8rem,30%)]">{initials(agent.name)}</span>
        </span>
    );
}

function Rating({ agent, onDark = false, size = 'size-5' }: { agent: AgentCardData; onDark?: boolean; size?: string }) {
    const n = agent.numbers;
    if (n.rating === null || n.reviews === 0) return null;
    return (
        <p className={cn('flex flex-wrap items-center gap-2', onDark ? 'text-white' : 'text-brand-ink')}>
            <span className="inline-flex" role="img" aria-label={`${n.rating} out of 5 stars`}>
                {[1, 2, 3, 4, 5].map((i) => (
                    <Star
                        key={i}
                        className={cn(
                            size,
                            i <= Math.round(n.rating ?? 0) ? 'fill-amber-400 text-amber-400' : onDark ? 'text-white/30' : 'text-black/15',
                        )}
                        aria-hidden="true"
                    />
                ))}
            </span>
            <span className="font-semibold">{n.rating.toFixed(1)}</span>
            <span className={onDark ? 'text-white/75' : 'text-brand-muted'}>
                from {n.reviews} verified {n.reviews === 1 ? 'review' : 'reviews'}
            </span>
        </p>
    );
}

/** Sold, days on market and homes for sale, only the ones there are. */
function figures(agent: AgentCardData): { value: string; label: string }[] {
    const n = agent.numbers;
    return [
        n.sold > 0 ? { value: String(n.sold), label: 'Homes sold this year' } : null,
        n.median_days !== null ? { value: String(n.median_days), label: 'Median days to sell' } : null,
        n.for_sale > 0 ? { value: String(n.for_sale), label: 'For sale now' } : null,
        n.rating !== null && n.reviews > 0 ? { value: `${n.rating.toFixed(1)}★`, label: `${n.reviews} reviews` } : null,
    ].filter(Boolean) as { value: string; label: string }[];
}

function Figures({ agent, onDark = false, className }: { agent: AgentCardData; onDark?: boolean; className?: string }) {
    const items = figures(agent);
    if (items.length === 0) return null;
    return (
        <div className={className}>
            <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                {items.map((f) => (
                    <div key={f.label}>
                        <dt className={cn('text-sm', onDark ? 'text-white/70' : 'text-brand-muted')}>{f.label}</dt>
                        <dd
                            className={cn(
                                'order-first font-[family-name:var(--site-heading)] text-3xl font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)]',
                                onDark ? 'text-white' : 'text-[var(--look-dark)]',
                            )}
                        >
                            {f.value}
                        </dd>
                    </div>
                ))}
            </dl>
            {agent.numbers.examples && (
                <p className={cn('mt-2 text-xs', onDark ? 'text-white/60' : 'text-brand-muted')}>
                    Example figures in this preview. Yours appear here.
                </p>
            )}
        </div>
    );
}

/** Call, Email and Book a time. */
function Actions({ agent, tone }: { agent: AgentCardData; tone: 'light' | 'dark' | 'brand' }) {
    const primary = tone === 'dark' ? 'bg-[var(--look-accent)] text-black' : 'bg-[var(--site-primary)] text-[var(--site-primary-text)]';
    const secondary = tone === 'dark' ? 'border-white/40 text-white hover:bg-white/10' : 'border-black/15 bg-white text-brand-ink hover:bg-black/5';
    const btn = 'inline-flex min-h-12 items-center gap-2 rounded-[min(var(--look-radius),9999px)] px-5 font-semibold transition';
    return (
        <div className="flex flex-wrap gap-3">
            {agent.phone && (
                <a href={`tel:${agent.phone.replace(/\s/g, '')}`} className={cn(btn, primary)}>
                    <Phone className="size-4" aria-hidden="true" /> Call {agent.first}
                </a>
            )}
            <a href="#contact" className={cn(btn, 'border', agent.phone ? secondary : primary)}>
                <Mail className="size-4" aria-hidden="true" /> Email {agent.first}
            </a>
            {agent.booking_url && (
                <a href={agent.booking_url} className={cn(btn, 'border', secondary)}>
                    <CalendarDays className="size-4" aria-hidden="true" /> Book a time
                </a>
            )}
        </div>
    );
}

function Areas({ agent, onDark = false }: { agent: AgentCardData; onDark?: boolean }) {
    if (agent.areas.length === 0) return null;
    return (
        <p className={cn('flex items-start gap-2 text-sm', onDark ? 'text-white/80' : 'text-brand-muted')}>
            <MapPin className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>
                {agent.areas.join(' · ')}
                {agent.languages.length > 1 && ` · Speaks ${agent.languages.join(', ')}`}
            </span>
        </p>
    );
}

function Name({ agent, onDark = false, className }: { agent: AgentCardData; onDark?: boolean; className?: string }) {
    return (
        <h1
            className={cn(
                'font-[family-name:var(--site-heading)] leading-[1.02] font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)]',
                onDark ? 'text-white' : 'text-brand-ink',
                className,
            )}
        >
            {agent.name}
        </h1>
    );
}

function Role({ agent, onDark = false }: { agent: AgentCardData; onDark?: boolean }) {
    return (
        <p className={cn('text-lg font-medium', onDark ? 'text-white/85' : 'text-brand-muted')}>
            {[agent.title ?? 'Real estate agent', agent.agency].filter(Boolean).join(' · ')}
        </p>
    );
}

/** The top of an agent's website, in one of six designs. */
export function AgentProfile({ d, agent }: { d: Record<string, unknown>; agent?: AgentCardData }) {
    if (!agent) return null;
    const style = str(d.style) || 'curve';
    const image = str(d.image);
    const eyebrow = str(d.eyebrow);
    const text = str(d.text);
    const showNumbers = d.show_numbers !== false;
    const intro = text ? (
        <p data-field="text" className="max-w-xl text-lg leading-relaxed">
            {text}
        </p>
    ) : null;

    switch (style) {
        case 'split':
            return (
                <section className="bg-white">
                    <div className="grid lg:min-h-[86vh] lg:grid-cols-2">
                        <div className="relative min-h-[420px] overflow-hidden bg-[var(--look-surface)]">
                            <Portrait agent={agent} className="absolute inset-0 size-full" />
                            <div className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-6 pt-24">
                                <Rating agent={agent} onDark />
                            </div>
                        </div>
                        <div className="flex flex-col justify-center gap-6 px-6 py-14 sm:px-12 lg:px-16">
                            {eyebrow && <Eyebrow>{eyebrow}</Eyebrow>}
                            <Name agent={agent} className="text-5xl sm:text-7xl" />
                            <Role agent={agent} />
                            {intro}
                            <Actions agent={agent} tone="brand" />
                            {showNumbers && <Figures agent={agent} className="border-t border-black/10 pt-6" />}
                            <Areas agent={agent} />
                        </div>
                    </div>
                </section>
            );
        case 'editorial':
            return (
                <section className="bg-[var(--look-surface)]">
                    <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-24">
                        <div className="grid items-end gap-10 lg:grid-cols-[1.1fr_1fr]">
                            <div>
                                {eyebrow && <Eyebrow>{eyebrow}</Eyebrow>}
                                <Name agent={agent} className="text-6xl italic sm:text-8xl" />
                                <div className="mt-6 h-px w-24 bg-[var(--look-accent)]" aria-hidden="true" />
                                <div className="mt-6 space-y-5">
                                    <Role agent={agent} />
                                    {intro}
                                    <Rating agent={agent} />
                                    <Actions agent={agent} tone="brand" />
                                </div>
                            </div>
                            <figure className="relative">
                                <Portrait agent={agent} className="aspect-[4/5] w-full rounded-[var(--look-radius)] shadow-xl" />
                                {image && (
                                    <img
                                        src={image}
                                        alt=""
                                        className="absolute -bottom-10 -left-10 hidden aspect-square w-44 rounded-[var(--look-radius)] border-8 border-[var(--look-surface)] object-cover shadow-lg md:block"
                                    />
                                )}
                            </figure>
                        </div>
                        {showNumbers && <Figures agent={agent} className="mt-16 border-y border-black/10 py-8" />}
                        <div className="mt-6">
                            <Areas agent={agent} />
                        </div>
                    </div>
                </section>
            );
        case 'dark':
            return (
                <section className="relative isolate overflow-hidden bg-[var(--look-dark)] text-white">
                    {image && <img src={image} alt="" className="absolute inset-0 -z-10 size-full object-cover opacity-35" />}
                    <div className="absolute inset-0 -z-10 bg-gradient-to-r from-black via-black/85 to-black/40" aria-hidden="true" />
                    <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:px-6 lg:min-h-[84vh] lg:grid-cols-[1fr_0.8fr]">
                        <div className="space-y-6">
                            {eyebrow && <Eyebrow onDark>{eyebrow}</Eyebrow>}
                            <Name agent={agent} onDark className="text-5xl sm:text-7xl" />
                            <div className="h-px w-20 bg-[var(--look-accent)]" aria-hidden="true" />
                            <Role agent={agent} onDark />
                            {text && <p className="max-w-xl text-lg leading-relaxed text-white/80">{text}</p>}
                            <Rating agent={agent} onDark />
                            <Actions agent={agent} tone="dark" />
                            {showNumbers && <Figures agent={agent} onDark className="border-t border-white/15 pt-6" />}
                            <Areas agent={agent} onDark />
                        </div>
                        <div className="relative mx-auto w-full max-w-sm">
                            <div className="absolute -inset-3 border border-[var(--look-accent)]/60" aria-hidden="true" />
                            <Portrait agent={agent} className="relative aspect-[4/5] w-full" />
                        </div>
                    </div>
                </section>
            );
        case 'minimal':
            return (
                <section className="bg-white">
                    <div className="mx-auto max-w-4xl px-4 py-20 text-center sm:px-6 lg:py-28">
                        <Portrait agent={agent} className="mx-auto size-40 rounded-full ring-8 ring-[var(--look-surface)]" />
                        {eyebrow && (
                            <div className="mt-8">
                                <Eyebrow>{eyebrow}</Eyebrow>
                            </div>
                        )}
                        <Name agent={agent} className={cn('text-5xl sm:text-6xl', eyebrow ? '' : 'mt-8')} />
                        <div className="mt-3">
                            <Role agent={agent} />
                        </div>
                        {text && <p className="text-brand-muted mx-auto mt-6 max-w-xl text-lg leading-relaxed">{text}</p>}
                        <div className="mt-6 flex justify-center">
                            <Rating agent={agent} />
                        </div>
                        <div className="mt-8 flex justify-center">
                            <Actions agent={agent} tone="brand" />
                        </div>
                        {showNumbers && (
                            <Figures agent={agent} className="mx-auto mt-14 max-w-3xl border-t border-black/10 pt-8 text-left sm:text-center" />
                        )}
                        <div className="mt-6 flex justify-center">
                            <Areas agent={agent} />
                        </div>
                    </div>
                </section>
            );
        case 'card':
            return (
                <section className="relative bg-[var(--look-surface)]">
                    <div className="h-72 overflow-hidden sm:h-96">{image && <img src={image} alt="" className="size-full object-cover" />}</div>
                    <div className="relative z-10 mx-auto -mt-40 max-w-5xl px-4 pb-16 sm:px-6">
                        <div className="rounded-[var(--look-radius)] bg-white p-6 shadow-2xl sm:p-10">
                            <div className="flex flex-col gap-8 md:flex-row md:items-center">
                                <Portrait agent={agent} className="size-36 shrink-0 rounded-[var(--look-radius)] sm:size-44" />
                                <div className="min-w-0 flex-1 space-y-3">
                                    {eyebrow && <Eyebrow>{eyebrow}</Eyebrow>}
                                    <Name agent={agent} className="text-4xl sm:text-5xl" />
                                    <Role agent={agent} />
                                    <Rating agent={agent} />
                                </div>
                            </div>
                            {text && <p className="text-brand-muted mt-6 text-lg leading-relaxed">{text}</p>}
                            <div className="mt-6">
                                <Actions agent={agent} tone="brand" />
                            </div>
                            {showNumbers && <Figures agent={agent} className="mt-8 rounded-[var(--look-radius)] bg-[var(--look-surface)] p-6" />}
                            <div className="mt-5">
                                <Areas agent={agent} />
                            </div>
                        </div>
                    </div>
                </section>
            );
        default:
            // Curve: the photo in an arch, a soft wave under the top.
            return (
                <section className="relative overflow-hidden bg-[var(--look-surface)]">
                    {image && (
                        <img
                            src={image}
                            alt=""
                            className="absolute inset-y-0 right-0 hidden w-1/2 object-cover opacity-20 lg:block"
                            aria-hidden="true"
                        />
                    )}
                    <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pt-16 pb-28 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:pt-24">
                        <div className="space-y-6">
                            {eyebrow && (
                                <p className="inline-flex rounded-full bg-white px-4 py-1.5 text-sm font-semibold text-[var(--look-accent)] shadow-sm">
                                    {eyebrow}
                                </p>
                            )}
                            <Name agent={agent} className="text-5xl sm:text-7xl" />
                            <Role agent={agent} />
                            {intro}
                            <Rating agent={agent} />
                            <Actions agent={agent} tone="brand" />
                            <Areas agent={agent} />
                        </div>
                        <div className="relative mx-auto w-full max-w-md">
                            <div className="absolute -top-6 -left-6 size-40 rounded-full bg-[var(--look-accent)] opacity-90" aria-hidden="true" />
                            <div
                                className="absolute -right-4 -bottom-4 size-24 rounded-full border-[10px] border-[var(--site-primary)] opacity-80"
                                aria-hidden="true"
                            />
                            <Portrait agent={agent} className="relative aspect-[4/5] w-full rounded-t-full rounded-b-[2.5rem] shadow-2xl" />
                        </div>
                    </div>
                    {showNumbers && figures(agent).length > 0 && (
                        <div className="relative mx-auto -mb-12 max-w-5xl px-4 sm:px-6">
                            <Figures agent={agent} className="rounded-[2rem] bg-white p-6 shadow-xl sm:p-8" />
                        </div>
                    )}
                    <svg viewBox="0 0 1440 80" className="relative block w-full text-white" preserveAspectRatio="none" aria-hidden="true">
                        <path fill="currentColor" d="M0,48 C320,96 640,0 960,24 C1180,40 1320,72 1440,56 L1440,80 L0,80 Z" />
                    </svg>
                </section>
            );
    }
}

/** Homes the agent sold in the last year. Hidden until there is one. */
export function RecentSales({ d, live }: { d: Record<string, unknown>; live?: PropertyCardData[] }): ReactNode {
    const items = live ?? [];
    if (items.length === 0) return null;
    return (
        <section className="bg-[var(--look-surface)]">
            <div className="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:py-24">
                <Eyebrow>Sold</Eyebrow>
                <Title>{str(d.heading) || 'Recently sold'}</Title>
                {str(d.text) && <p className="text-brand-muted mt-4 max-w-2xl text-lg">{str(d.text)}</p>}
                <ul className="mt-12 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                    {items.map((p) => (
                        <li key={p.id}>
                            <HomeCard home={p} />
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
