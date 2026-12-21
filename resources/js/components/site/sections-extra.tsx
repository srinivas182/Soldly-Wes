import { Link, router } from '@inertiajs/react';
import { ArrowRight, Bath, BedDouble, Car, Check, Quote, Search, Star } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useEffect, useRef, useState } from 'react';

import { type PropertyCardData } from '@/components/soldly/property-card';
import { type TeamMember } from '@/components/soldly/team-grid';
import { cn } from '@/lib/utils';

import { Button, Heading, list, SmartLink, str } from './sections';

/** Sprint 30.7b: the sections that make the redesigned templates. */

export interface NumbersData {
    for_sale: number;
    sold: number;
    median_days: number | null;
    rating: number | null;
    reviews: number;
}

export interface Testimonial {
    name: string;
    role: string;
    rating: number | null;
    text: string;
}

type Card = PropertyCardData & { example?: boolean };

/** Fades a section in as it scrolls into view. Nothing moves for people who ask for less motion. */
export function Reveal({ children, className }: { children: ReactNode; className?: string }) {
    const ref = useRef<HTMLDivElement>(null);
    const [shown, setShown] = useState(true);
    useEffect(() => {
        const el = ref.current;
        if (!el || typeof IntersectionObserver === 'undefined' || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;
        const rect = el.getBoundingClientRect();
        if (rect.top < window.innerHeight) return; // already on screen: never hide it
        setShown(false);
        const io = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    setShown(true);
                    io.disconnect();
                }
            },
            { rootMargin: '0px 0px -10% 0px' },
        );
        io.observe(el);
        return () => io.disconnect();
    }, []);
    return (
        <div
            ref={ref}
            className={cn(
                'transition-all duration-700 ease-out motion-reduce:transition-none',
                shown ? 'translate-y-0 opacity-100' : 'translate-y-8 opacity-0',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function Eyebrow({ children, onDark = false }: { children: ReactNode; onDark?: boolean }) {
    return (
        <p
            className={cn(
                'mb-4 text-sm font-semibold tracking-[0.18em] [text-transform:var(--look-eyebrow-case)]',
                onDark ? 'text-white/80' : 'text-[var(--look-accent)]',
            )}
        >
            {children}
        </p>
    );
}

export function Title({ children, className, onDark = false }: { children: ReactNode; className?: string; onDark?: boolean }) {
    return (
        <h2
            data-field="heading"
            className={cn(
                'font-[family-name:var(--site-heading)] text-3xl leading-tight font-[number:var(--look-heading-weight)] tracking-[var(--look-heading-tracking)] sm:text-5xl',
                onDark ? 'text-white' : 'text-brand-ink',
                className,
            )}
        >
            {children}
        </h2>
    );
}

/** Buy, rent or sold, and a suburb: the search box on a photo banner. */
export function HeroSearch({ initial = 'buy' }: { initial?: 'buy' | 'rent' } = {}) {
    const [type, setType] = useState<'buy' | 'rent' | 'sold'>(initial);
    const [suburb, setSuburb] = useState('');
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/properties', { type, ...(suburb.trim() ? { suburb: suburb.trim() } : {}) });
    };
    return (
        <form
            onSubmit={submit}
            role="search"
            aria-label="Search homes"
            className="mt-10 max-w-2xl rounded-[calc(var(--look-radius)+0.25rem)] bg-white p-2 shadow-2xl"
        >
            <div role="radiogroup" aria-label="Looking to" className="flex gap-1 px-2 pt-1">
                {(['buy', 'rent', 'sold'] as const).map((t) => (
                    <button
                        key={t}
                        type="button"
                        role="radio"
                        aria-checked={type === t}
                        onClick={() => setType(t)}
                        className={cn(
                            'min-h-10 rounded-full px-4 text-sm font-semibold capitalize transition',
                            type === t ? 'bg-[var(--look-dark)] text-[var(--look-dark-text)]' : 'text-brand-muted hover:text-brand-ink',
                        )}
                    >
                        {t}
                    </button>
                ))}
            </div>
            <div className="flex flex-col gap-2 p-2 sm:flex-row">
                <label htmlFor="hero-suburb" className="sr-only">
                    Suburb or postcode
                </label>
                <input
                    id="hero-suburb"
                    value={suburb}
                    onChange={(e) => setSuburb(e.target.value)}
                    placeholder="Suburb or postcode"
                    className="text-brand-ink min-h-14 flex-1 rounded-[var(--look-radius)] bg-[var(--look-surface)] px-5 text-base outline-none focus-visible:ring-2 focus-visible:ring-[var(--look-accent)]"
                />
                <button
                    type="submit"
                    className="inline-flex min-h-14 items-center justify-center gap-2 rounded-[var(--look-radius)] bg-[var(--site-primary)] px-7 font-semibold text-[var(--site-primary-text)] transition hover:brightness-110"
                >
                    <Search className="size-5" aria-hidden="true" /> Search
                </button>
            </div>
        </form>
    );
}

/** The live numbers in a bold band; in the overlap style it sits over the section above. */
export function Numbers({ d, live }: { d: Record<string, unknown>; live?: NumbersData }) {
    if (!live) return null;
    const items = [
        live.for_sale > 0 && { value: String(live.for_sale), label: 'Homes for sale now' },
        live.sold > 0 && { value: String(live.sold), label: 'Sold in the last 12 months' },
        live.median_days !== null && { value: `${live.median_days}`, label: 'Typical days on market' },
        live.rating !== null && live.reviews > 0 && { value: `${live.rating.toFixed(1)}★`, label: `From ${live.reviews} verified reviews` },
    ].filter(Boolean) as { value: string; label: string }[];
    if (items.length === 0) return null;
    const overlap = str(d.style) !== 'band';
    return (
        <section
            className={cn('relative z-10', overlap ? '-mt-16 bg-transparent px-4 sm:px-6' : 'bg-[var(--look-dark)] text-[var(--look-dark-text)]')}
        >
            <div
                className={cn(
                    'mx-auto max-w-6xl',
                    overlap
                        ? 'rounded-[var(--look-radius)] bg-[var(--look-dark)] px-6 py-10 text-[var(--look-dark-text)] shadow-2xl sm:px-10'
                        : 'px-4 py-14 sm:px-6',
                )}
            >
                {str(d.heading) && <p className="mb-6 text-center text-lg opacity-80">{str(d.heading)}</p>}
                <dl
                    className={cn(
                        'grid gap-8 text-center',
                        (
                            { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-1 sm:grid-cols-3', 4: 'grid-cols-2 lg:grid-cols-4' } as Record<
                                number,
                                string
                            >
                        )[items.length],
                    )}
                >
                    {items.map((i) => (
                        <div key={i.label}>
                            <dt className="order-2 mt-1 text-sm opacity-75">{i.label}</dt>
                            <dd className="font-[family-name:var(--site-heading)] text-4xl font-[number:var(--look-heading-weight)] text-[var(--look-accent)] sm:text-5xl">
                                {i.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
        </section>
    );
}

/** A home card with a large photo that zooms gently on hover. */
export function HomeCard({ home }: { home: Card }) {
    const body = (
        <>
            <div className="relative aspect-[4/3] overflow-hidden rounded-[var(--look-radius)] bg-[var(--look-surface)]">
                {home.photo && (
                    <img src={home.photo} alt="" loading="lazy" className="size-full object-cover transition duration-700 group-hover:scale-105" />
                )}
                <span className="absolute top-3 left-3 rounded-full bg-white/95 px-3 py-1 text-xs font-semibold text-[var(--look-dark)] shadow">
                    {home.status_label}
                </span>
                <span className="absolute right-3 bottom-3 left-3 truncate rounded-[calc(var(--look-radius)*0.6)] bg-black/55 px-3 py-2 text-lg font-semibold text-white backdrop-blur">
                    {home.price}
                </span>
            </div>
            <div className="px-1 pt-4">
                <p className="text-brand-ink truncate text-lg font-semibold">{home.address}</p>
                {home.headline && <p className="text-brand-muted mt-0.5 truncate text-sm">{home.headline}</p>}
                <ul className="text-brand-muted mt-3 flex gap-5 text-sm" aria-label="Key features">
                    {home.beds ? (
                        <li className="flex items-center gap-1.5">
                            <BedDouble className="size-4" aria-hidden="true" /> {home.beds} bed{home.beds === 1 ? '' : 's'}
                        </li>
                    ) : null}
                    {home.baths ? (
                        <li className="flex items-center gap-1.5">
                            <Bath className="size-4" aria-hidden="true" /> {home.baths} bath{home.baths === 1 ? '' : 's'}
                        </li>
                    ) : null}
                    {home.cars ? (
                        <li className="flex items-center gap-1.5">
                            <Car className="size-4" aria-hidden="true" /> {home.cars} car{home.cars === 1 ? '' : 's'}
                        </li>
                    ) : null}
                </ul>
            </div>
        </>
    );
    return home.example ? (
        <div className="group">{body}</div>
    ) : (
        <Link href={home.url} className="group block focus-visible:outline-2 focus-visible:outline-offset-4">
            {body}
        </Link>
    );
}

export function HomesGrid({ d, live }: { d: Record<string, unknown>; live?: Card[] }) {
    const items = (live ?? []).slice(0, Number(str(d.count) || '6'));
    return (
        <section className="bg-white">
            <div className="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:py-28">
                <div className="mb-12 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <Eyebrow>Latest</Eyebrow>
                        <Title>{str(d.heading)}</Title>
                    </div>
                    <Link href="/properties" className="inline-flex items-center gap-2 font-semibold text-[var(--site-primary)] hover:underline">
                        See all homes <ArrowRight className="size-4" aria-hidden="true" />
                    </Link>
                </div>
                {items.some((h) => h.example) && (
                    <p className="text-brand-muted -mt-8 mb-8 text-sm">Example homes, shown in this preview only. Your own listings appear here.</p>
                )}
                {items.length === 0 ? (
                    <p className="text-brand-muted">New homes will show here as soon as they are listed.</p>
                ) : (
                    <ul className="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                        {items.map((p) => (
                            <li key={p.id}>
                                <HomeCard home={p} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

/** The newest home, shown large. */
export function FeaturedListing({ d, live }: { d: Record<string, unknown>; live?: Card[] }) {
    const home = live?.find((h) => h.photo) ?? live?.[0];
    if (!home) return null;
    const label = str(d.button_label) || 'View this home';
    return (
        <section className="bg-[var(--look-surface)]">
            <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-20 sm:px-6 lg:grid-cols-[1.4fr_1fr] lg:py-28">
                <div className="overflow-hidden rounded-[var(--look-radius)] shadow-2xl">
                    {home.photo && (
                        <img
                            src={home.photo}
                            alt=""
                            loading="lazy"
                            className="aspect-[4/3] w-full object-cover transition duration-700 hover:scale-105"
                        />
                    )}
                </div>
                <div>
                    <Eyebrow>{str(d.heading) || 'Featured home'}</Eyebrow>
                    <Title>{home.address}</Title>
                    {home.headline && <p className="text-brand-muted mt-4 text-xl">{home.headline}</p>}
                    <p className="mt-6 text-2xl font-semibold text-[var(--look-dark)]">{home.price}</p>
                    <ul className="text-brand-ink mt-6 flex gap-6">
                        {home.beds ? <li>{home.beds} bedrooms</li> : null}
                        {home.baths ? <li>{home.baths} bathrooms</li> : null}
                        {home.cars ? <li>{home.cars} car spaces</li> : null}
                    </ul>
                    {!home.example && (
                        <div className="mt-8">
                            <Button href={home.url} label={label} />
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

/** A mosaic of photos: one large, the rest around it. */
export function Gallery({ d }: { d: Record<string, unknown> }) {
    const all = list(d.items).filter((i) => str(i.image));
    if (all.length === 0) return null;
    // One large photo with four around it (and four more below when there are nine), so the mosaic never has gaps.
    const mosaic = all.length >= 5;
    const items = mosaic ? all.slice(0, all.length >= 9 ? 9 : 5) : all;
    return (
        <section className="bg-white">
            <div className="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:py-28">
                <div className="mx-auto mb-12 max-w-2xl text-center">
                    <Title>{str(d.heading)}</Title>
                    {str(d.text) && <p className="text-brand-muted mt-4 text-lg">{str(d.text)}</p>}
                </div>
                <ul
                    className={cn(
                        'grid auto-rows-[180px] gap-4 md:auto-rows-[220px]',
                        mosaic
                            ? 'grid-cols-2 md:grid-cols-4'
                            : (
                                  { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'md:grid-cols-3', 4: 'grid-cols-2 md:grid-cols-4' } as Record<
                                      number,
                                      string
                                  >
                              )[items.length],
                    )}
                >
                    {items.map((item, i) => (
                        <li
                            key={i}
                            className={cn(
                                'group relative overflow-hidden rounded-[var(--look-radius)]',
                                mosaic && i === 0 && 'col-span-2 row-span-2',
                            )}
                        >
                            <img
                                src={str(item.image)}
                                alt={str(item.caption)}
                                loading="lazy"
                                className="size-full object-cover transition duration-700 group-hover:scale-105"
                            />
                            {str(item.caption) && (
                                <span className="absolute bottom-3 left-3 rounded-full bg-white/90 px-3 py-1 text-sm font-medium text-[var(--look-dark)]">
                                    {str(item.caption)}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

/** Photo cards: services (text under) or places (text over the photo). */
export function ImageCards({ d }: { d: Record<string, unknown> }) {
    const items = list(d.items).filter((i) => str(i.title));
    if (items.length === 0) return null;
    const places = str(d.style) === 'places';
    return (
        <section className={places ? 'bg-white' : 'bg-[var(--look-surface)]'}>
            <div className="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:py-28">
                <div className="mb-12 max-w-2xl">
                    <Title>{str(d.heading)}</Title>
                    {str(d.text) && <p className="text-brand-muted mt-4 text-lg">{str(d.text)}</p>}
                </div>
                <ul className={cn('grid gap-6', items.length === 2 ? 'md:grid-cols-2' : 'md:grid-cols-3')}>
                    {items.map((item, i) => {
                        const inner = places ? (
                            <div className="relative aspect-[3/4] overflow-hidden rounded-[var(--look-radius)]">
                                {str(item.image) && (
                                    <img
                                        src={str(item.image)}
                                        alt=""
                                        loading="lazy"
                                        className="size-full object-cover transition duration-700 group-hover:scale-110"
                                    />
                                )}
                                <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/10 to-transparent" aria-hidden="true" />
                                <div className="absolute inset-x-0 bottom-0 p-6 text-white">
                                    <h3 className="font-[family-name:var(--site-heading)] text-2xl font-[number:var(--look-heading-weight)]">
                                        {str(item.title)}
                                    </h3>
                                    {str(item.text) && <p className="mt-1 opacity-90">{str(item.text)}</p>}
                                </div>
                            </div>
                        ) : (
                            <div className="h-full overflow-hidden rounded-[var(--look-radius)] bg-white shadow-sm transition group-hover:-translate-y-1 group-hover:shadow-xl">
                                <div className="aspect-[16/10] overflow-hidden">
                                    {str(item.image) && (
                                        <img
                                            src={str(item.image)}
                                            alt=""
                                            loading="lazy"
                                            className="size-full object-cover transition duration-700 group-hover:scale-105"
                                        />
                                    )}
                                </div>
                                <div className="p-6">
                                    <h3 className="text-brand-ink font-[family-name:var(--site-heading)] text-xl font-[number:var(--look-heading-weight)]">
                                        {str(item.title)}
                                    </h3>
                                    {str(item.text) && <p className="text-brand-muted mt-2">{str(item.text)}</p>}
                                    {str(item.href) && (
                                        <span className="mt-4 inline-flex items-center gap-1.5 font-semibold text-[var(--site-primary)]">
                                            Find out more <ArrowRight className="size-4 transition group-hover:translate-x-1" aria-hidden="true" />
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                        return (
                            <li key={i} className="group">
                                {str(item.href) ? (
                                    <SmartLink href={str(item.href)} className="block h-full">
                                        {inner}
                                    </SmartLink>
                                ) : (
                                    inner
                                )}
                            </li>
                        );
                    })}
                </ul>
            </div>
        </section>
    );
}

/** A full-width photo with a message and a button, before the footer. */
export function ImageBand({ d }: { d: Record<string, unknown> }) {
    return (
        <section className="relative isolate overflow-hidden bg-[var(--look-dark)] text-white">
            {str(d.image) && <img src={str(d.image)} alt="" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover" />}
            <div className="absolute inset-0 -z-10 bg-black/55" aria-hidden="true" />
            <div className="mx-auto max-w-4xl px-4 py-28 text-center sm:px-6 lg:py-36">
                <Title onDark>{str(d.heading)}</Title>
                {str(d.text) && <p className="mx-auto mt-5 max-w-2xl text-lg opacity-90">{str(d.text)}</p>}
                <div className="mt-10 flex justify-center">
                    <Button href={str(d.button_href)} label={str(d.button_label)} onDark />
                </div>
            </div>
        </section>
    );
}

/** A photo beside an address box that starts an appraisal. */
export function AppraisalSplit({ d }: { d: Record<string, unknown> }) {
    const [address, setAddress] = useState('');
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/estimate', address.trim() ? { address: address.trim() } : {});
    };
    return (
        <section className="bg-[var(--look-dark)] text-[var(--look-dark-text)]">
            <div className="mx-auto grid max-w-6xl items-stretch lg:grid-cols-2">
                <div className="px-4 py-20 sm:px-10 lg:py-28">
                    <Eyebrow onDark>Free appraisal</Eyebrow>
                    <Title onDark>{str(d.heading)}</Title>
                    {str(d.text) && <p className="mt-5 text-lg opacity-85">{str(d.text)}</p>}
                    <ul className="mt-6 space-y-2">
                        {list(d.items)
                            .filter((i) => str(i.text))
                            .map((i, n) => (
                                <li key={n} className="flex items-center gap-2">
                                    <Check className="size-5 text-[var(--look-accent)]" aria-hidden="true" /> {str(i.text)}
                                </li>
                            ))}
                    </ul>
                    <form onSubmit={submit} className="mt-8 flex flex-col gap-3 sm:flex-row" aria-label="Start a free appraisal">
                        <label htmlFor="appraisal-address" className="sr-only">
                            Your address
                        </label>
                        <input
                            id="appraisal-address"
                            value={address}
                            onChange={(e) => setAddress(e.target.value)}
                            placeholder="Start typing your address"
                            autoComplete="street-address"
                            className="text-brand-ink min-h-14 flex-1 rounded-[var(--look-radius)] bg-white px-5 outline-none focus-visible:ring-4 focus-visible:ring-[var(--look-accent)]/40"
                        />
                        <button
                            type="submit"
                            className="min-h-14 rounded-[var(--look-radius)] bg-[var(--look-accent)] px-7 font-semibold text-white hover:brightness-110"
                        >
                            Get my estimate
                        </button>
                    </form>
                </div>
                <div className="relative min-h-72">
                    {str(d.image) && <img src={str(d.image)} alt="" loading="lazy" className="absolute inset-0 size-full object-cover" />}
                </div>
            </div>
        </section>
    );
}

/** One big quote over a photo, moving through up to three reviews. */
export function SpotlightReviews({ d, live, examples = false }: { d: Record<string, unknown>; live?: Testimonial[]; examples?: boolean }) {
    const items = (live ?? []).slice(0, 3);
    const [at, setAt] = useState(0);
    if (items.length === 0) return null;
    const t = items[at % items.length];
    return (
        <section className="relative isolate overflow-hidden bg-[var(--look-dark)] text-white">
            {str(d.image) && <img src={str(d.image)} alt="" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover opacity-35" />}
            <div className="mx-auto max-w-4xl px-4 py-24 text-center sm:px-6 lg:py-32">
                <Quote className="mx-auto size-12 text-[var(--look-accent)]" aria-hidden="true" />
                <p className="sr-only">{str(d.heading)}</p>
                <blockquote className="mt-6 font-[family-name:var(--site-heading)] text-2xl leading-snug sm:text-4xl">"{t.text}"</blockquote>
                {t.rating !== null && (
                    <p className="mt-6 flex justify-center gap-1 text-[var(--look-accent)]" aria-label={`${t.rating} out of 5 stars`}>
                        {Array.from({ length: t.rating }).map((_, i) => (
                            <Star key={i} className="size-5 fill-current" aria-hidden="true" />
                        ))}
                    </p>
                )}
                <p className="mt-3 opacity-80">
                    {t.name}, {t.role.toLowerCase()} · {examples ? 'example review, preview only' : 'verified sale'}
                </p>
                {items.length > 1 && (
                    <div className="mt-8 flex justify-center gap-2" role="group" aria-label="More reviews">
                        {items.map((_, i) => (
                            <button
                                key={i}
                                type="button"
                                onClick={() => setAt(i)}
                                aria-label={`Review ${i + 1}`}
                                aria-pressed={i === at}
                                className={cn('h-2.5 rounded-full transition-all', i === at ? 'w-8 bg-[var(--look-accent)]' : 'w-2.5 bg-white/50')}
                            />
                        ))}
                    </div>
                )}
            </div>
        </section>
    );
}

/** Large portraits for the team. */
export function TeamPortraits({ d, live }: { d: Record<string, unknown>; live?: TeamMember[] }) {
    if (!live || live.length === 0) return null;
    return (
        <section className="bg-white">
            <div className="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:py-28">
                <Heading text={str(d.heading)} center />
                <ul className={cn('grid gap-8 sm:grid-cols-2', live.length % 4 === 0 || live.length > 6 ? 'lg:grid-cols-4' : 'lg:grid-cols-3')}>
                    {live.map((m) => (
                        <li key={m.user_id} className="group">
                            <div className="aspect-[4/5] overflow-hidden rounded-[var(--look-radius)] bg-[var(--look-surface)]">
                                {m.photo_url ? (
                                    <img
                                        src={m.photo_url}
                                        alt=""
                                        loading="lazy"
                                        className="size-full object-cover transition duration-700 group-hover:scale-105"
                                    />
                                ) : (
                                    <div className="flex size-full items-center justify-center font-[family-name:var(--site-heading)] text-6xl text-[var(--look-accent)]">
                                        {m.name.charAt(0)}
                                    </div>
                                )}
                            </div>
                            <p className="text-brand-ink mt-4 text-xl font-semibold">
                                {m.site ? (
                                    <a href={m.site} className="hover:underline">
                                        {m.name}
                                    </a>
                                ) : (
                                    m.name
                                )}
                            </p>
                            {m.title && <p className="text-brand-muted">{m.title}</p>}
                            {m.phone && (
                                <a href={`tel:${m.phone.replace(/\s/g, '')}`} className="mt-1 inline-block font-medium text-[var(--site-primary)]">
                                    {m.phone}
                                </a>
                            )}
                            {m.licence && <p className="text-brand-muted text-sm">Licence {m.licence}</p>}
                            {m.site && (
                                <a
                                    href={m.site}
                                    className="mt-2 flex min-h-11 w-fit items-center gap-1 font-semibold text-[var(--site-primary)] hover:underline"
                                >
                                    See {m.name.split(' ')[0]}’s profile <span aria-hidden="true">→</span>
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
