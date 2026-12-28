import { Link } from '@inertiajs/react';
import { Pause, Play } from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useEffect, useRef, useState } from 'react';

import { cn } from '@/lib/utils';

/** How long each slide shows before the next (Sprint 52.2). */
export const SLIDE_MS = 7000;

interface Slide {
    key: string;
    tab: string;
    tabLine: string;
    /** A short line above the heading (Sprint 65.1). */
    kicker?: string;
    title: string;
    text: string;
    visual: ReactNode;
}

function Frame({ src, alt, className }: { src: string; alt: string; className?: string }) {
    return (
        <div className={cn('absolute overflow-hidden rounded-xl bg-white shadow-[0_40px_80px_-30px_rgba(0,0,0,.7)]', className)}>
            <div className="flex h-7 items-center gap-1.5 bg-[#eef1ef] px-3" aria-hidden="true">
                <i className="size-2.5 rounded-full bg-[#cdd5d1]" />
                <i className="size-2.5 rounded-full bg-[#cdd5d1]" />
                <i className="size-2.5 rounded-full bg-[#cdd5d1]" />
            </div>
            <img src={src} alt={alt} className="block w-full" loading="lazy" />
        </div>
    );
}

function Pop({ className, children }: { className?: string; children: ReactNode }) {
    return (
        <div
            className={cn(
                'text-brand-ink absolute rounded-xl bg-white p-4 text-sm leading-snug shadow-[0_24px_50px_-18px_rgba(0,0,0,.6)]',
                className,
            )}
        >
            {children}
        </div>
    );
}

function Live({ label, fix = false }: { label: string; fix?: boolean }) {
    return (
        <div className="flex items-center justify-between gap-3 border-t border-[#edf0ee] py-2 first:border-t-0">
            <span>{label}</span>
            <span
                className={cn(
                    'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                    fix ? 'bg-tone-red-bg text-tone-red-fg' : 'bg-tone-green-bg text-tone-green-fg',
                )}
            >
                {fix ? 'Fix' : 'Live'}
            </span>
        </div>
    );
}

/** Example packages at four levels of service (owner, 28 Dec 2026): no prices, full service first. */
const LEVELS: [string, number, string, string, string[], string][] = [
    [
        'Agent does it all',
        4,
        'Full service',
        'You manage the whole sale.',
        ['Full campaign', 'All inspections', 'Negotiation to sold'],
        'Your commission',
    ],
    [
        'Agent does most',
        3,
        'Shared service',
        'You handle the key stages.',
        ['Listing and photos', 'Open homes', 'Offer negotiation'],
        'Set fee + success fee',
    ],
    [
        'Agent helps out',
        2,
        'Agent-assisted',
        'The seller leads, with your help.',
        ['Listing and portals', 'Pricing guidance', 'Help with offers'],
        'Set fee upfront',
    ],
    ['Seller does it all', 1, 'Go it alone', 'The seller runs their own sale.', ['Appraisal', 'Signs', 'Phone support'], 'Support fee upfront'],
];

export function PackageLevels({ wide = false }: { wide?: boolean }) {
    return (
        <figure className="bg-brand-cream text-brand-ink rounded-2xl p-4 sm:p-5">
            <figcaption className="text-brand-muted mb-3 text-xs font-semibold">Example packages</figcaption>
            <ul className={cn('grid gap-3', wide ? 'grid-cols-4' : 'grid-cols-2')}>
                {LEVELS.map(([who, level, title, text, items, paid]) => (
                    <li key={title} className="border-brand-line text-brand-ink flex flex-col rounded-xl border bg-white p-3.5">
                        <span className="flex gap-1" aria-hidden="true">
                            {[1, 2, 3, 4].map((n) => (
                                <i key={n} className={cn('h-1.5 flex-1 rounded-full', n <= level ? 'bg-brand-green' : 'bg-[#dfe4e1]')} />
                            ))}
                        </span>
                        <span className="text-brand-muted mt-2.5 text-xs">{who}</span>
                        <b className="font-display mt-0.5 text-base leading-tight">{title}</b>
                        <span className="text-brand-muted mt-1 text-xs">{text}</span>
                        <ul className="mt-2.5 space-y-1 text-xs">
                            {items.map((i) => (
                                <li key={i} className="flex gap-1.5">
                                    <span className="text-brand-green" aria-hidden="true">
                                        ✓
                                    </span>
                                    {i}
                                </li>
                            ))}
                        </ul>
                        <span className="border-brand-line mt-auto border-t pt-2.5 text-xs">
                            <span className="text-brand-muted block">How you’re paid</span>
                            <b>{paid}</b>
                        </span>
                    </li>
                ))}
            </ul>
            <p className="mt-3 text-center text-sm font-medium">Your packages. Your inclusions. Your prices.</p>
        </figure>
    );
}

const buyers: [string, string, string, string][] = [
    ['Daniel Ross', 'Made an offer of $1,215,000', 'Hot 94', 'hot'],
    ['Mia Lopez', 'Second inspection booked, asked about the building report', 'Hot 86', 'hot'],
    ['Ethan Wilson', 'Checked in at the open home on Saturday', 'Warm 64', 'warm'],
    ['Chloe Martin', 'Saved the listing, opened the brochure twice', 'Warm 58', 'warm'],
    ['Ava Brown', 'Enquired on Domain, hasn’t replied to follow-up', 'Cold 31', 'cold'],
];
const tone: Record<string, string> = {
    hot: 'bg-tone-red-bg text-tone-red-fg',
    warm: 'bg-tone-orange-bg text-tone-orange-fg',
    cold: 'bg-brand-mint text-brand-ink',
};

/** The six slides: what an agency needs, each with the screen that does it (Sprint 52.2). */
export function heroSlides(name: string): Slide[] {
    return [
        {
            key: 'platform',
            tab: 'Platform',
            tabLine: 'Your whole agency, one login',
            kicker: 'The modern agency model',
            title: 'Build your own agency. Say yes to every seller.',
            text: 'Offer sellers the option that suits them, from a private sale to full service, and earn at every level. Win trust in your local area, list everywhere in one click, and run your whole agency from one login.',
            visual: (
                <>
                    <Frame
                        src="/images/marketing/app-dashboard.jpg"
                        alt="The agency dashboard with today’s buyers, offers and follow-ups"
                        className="top-6 left-8 w-[590px]"
                    />
                    <Pop className="top-[300px] -left-2 w-60">
                        <span className="text-brand-muted text-xs">Package paid to your agency</span>
                        <p className="font-display text-brand-green text-3xl font-extrabold">$1,495</p>
                        <span className="text-brand-muted text-xs">Plus package, 12 Ocean Pde</span>
                    </Pop>
                    <Pop className="top-60 -right-2 w-72">
                        <p className="font-semibold">12 Ocean Pde is live</p>
                        <Live label="realestate.com.au" />
                        <Live label="Domain" />
                        <Live label="socialrealestate.ai" />
                    </Pop>
                    <Pop className="top-[400px] left-48 w-80">
                        <p className="font-semibold">Ask {name}</p>
                        <p className="mt-1.5 rounded-xl border border-[#e3e8e5] p-3">
                            8 buyers match 9 Fig Tree Lane. Send them Saturday’s open-home times?
                            <span className="bg-brand-ink mt-2 block w-fit rounded-full px-3 py-1 text-xs font-semibold text-white">Do it</span>
                        </p>
                    </Pop>
                </>
            ),
        },
        {
            key: 'income',
            tab: 'New income',
            tabLine: 'Fixed-fee packages, paid to you',
            title: 'Say yes to every seller. Earn at every level.',
            text: 'Not every owner wants to pay full commission, and they don’t have to be a lost lead. Offer fixed-fee packages under your own brand, with payment direct to your Stripe account and your agents on hand when sellers need them.',
            visual: (
                <div className="absolute top-6 left-0 w-[680px]">
                    <PackageLevels wide />
                </div>
            ),
        },
        {
            key: 'portals',
            tab: 'Portals',
            tabLine: 'List once, live everywhere',
            title: 'Every seller gets the major portals. You get one simple upload.',
            text: 'Publish to realestate.com.au, Domain and socialrealestate.ai in one click. Track each portal’s status live, and if something needs fixing, we’ll tell you exactly what to do in plain English. (Portal subscriptions and listing fees apply where selected.)',
            visual: (
                <>
                    <Frame
                        src="/images/marketing/listing-prestige.jpg"
                        alt="A listing page in the agency’s design"
                        className="top-6 left-4 w-[540px]"
                    />
                    <Pop className="top-32 -right-2 w-80">
                        <p className="font-semibold">Publishing status</p>
                        <Live label="realestate.com.au" />
                        <Live label="Domain" />
                        <Live label="socialrealestate.ai" />
                        <Live label="4/9 Bay St on Domain" fix />
                        <span className="text-brand-muted text-xs">The floor plan must be an image, not a PDF.</span>
                    </Pop>
                </>
            ),
        },
        {
            key: 'buyers',
            tab: 'Buyers',
            tabLine: 'Every enquiry, scored',
            title: 'Turn more open home visitors into offers.',
            text: `Every enquiry, open home check-in and voice note comes together on one board. ${name} scores each buyer hot, warm or cold, shows you why, and sets the next step, so your agents always know who to call first.`,
            visual: (
                <>
                    <div className="text-brand-ink absolute top-10 left-4 w-[540px] rounded-xl bg-white p-5 shadow-[0_40px_80px_-30px_rgba(0,0,0,.7)]">
                        <p className="font-display text-lg font-bold">Buyers for 9 Fig Tree Lane</p>
                        {buyers.map(([who, what, score, t]) => (
                            <div
                                key={who}
                                className="flex items-center justify-between gap-3 border-t border-[#edf0ee] py-2.5 text-sm first:border-t-0"
                            >
                                <span className="flex flex-col">
                                    <b>{who}</b>
                                    <span className="text-brand-muted">{what}</span>
                                </span>
                                <span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap', tone[t])}>{score}</span>
                            </div>
                        ))}
                    </div>
                    <Pop className="-top-2 -right-4 w-60">
                        <p className="font-semibold">Next step for Jess</p>
                        <span className="text-brand-muted text-xs">Call Daniel about his offer before 5pm today</span>
                    </Pop>
                    <Pop className="top-[420px] -right-4 w-72">
                        <p className="font-semibold">Voice note from the open home</p>
                        <span className="text-brand-muted text-xs">“Ethan loved the kitchen, worried about the street noise.”</span>
                        <span className="bg-tone-orange-bg text-tone-orange-fg mt-2 block w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold">
                            Suggested: Warm
                        </span>
                    </Pop>
                </>
            ),
        },
        {
            key: 'ai',
            tab: `Ask ${name}`,
            tabLine: 'AI that does the admin',
            title: `Ask ${name} does the admin. You have the final say.`,
            text: `Just type or say what you need. Ask ${name} writes your listings, moves prospects through your pipeline, drafts vendor reports and books follow-ups. You review every change before it happens, so you save time and stay in control.`,
            visual: (
                <>
                    <div className="text-brand-ink absolute top-4 left-0 w-[410px] rounded-xl bg-white p-5 text-sm leading-relaxed shadow-[0_40px_80px_-30px_rgba(0,0,0,.7)]">
                        <p className="font-display text-lg font-bold">Ask {name}</p>
                        <p className="bg-brand-mint mt-3 ml-10 rounded-xl rounded-br-sm p-3">
                            Move Kim and Lee to Appraised and remind me to call Sophie on Friday.
                        </p>
                        <div className="mt-2.5 rounded-xl rounded-bl-sm border border-[#e3e8e5] p-3">
                            I’ll make 2 changes:
                            <br />
                            1. Kim and Lee, 14 Banksia Cres: Contacted to Appraised
                            <br />
                            2. Task for you: call Sophie Grant, Friday 10am
                            <span className="bg-brand-ink mt-2 block w-fit rounded-full px-3 py-1 text-xs font-semibold text-white">Do it</span>
                        </div>
                        <p className="bg-brand-mint mt-2.5 ml-10 rounded-xl rounded-br-sm p-3">
                            Write the listing for 9 Fig Tree Lane from my notes.
                        </p>
                        <p className="mt-2.5 rounded-xl rounded-bl-sm border border-[#e3e8e5] p-3">
                            Done. 3 claims to check before it goes live: “walk to school”, “quiet street”, “north-facing”.
                        </p>
                    </div>
                    <Pop className="top-28 right-2 w-56">
                        <p className="font-semibold">Appraisal booked</p>
                        <span className="text-brand-muted text-xs">Thursday 2pm, from your website</span>
                    </Pop>
                    <Pop className="top-[360px] right-2 w-56">
                        <p className="font-semibold">Vendor report ready</p>
                        <span className="text-brand-muted text-xs">
                            412 views, 23 enquiries, 9 inspections this week. Buyer contact details kept private.
                        </span>
                    </Pop>
                </>
            ),
        },
        {
            key: 'websites',
            tab: 'Websites',
            tabLine: '10 designs, a site per agent',
            title: 'Your name. Your brand. Your website, live within 3 days.',
            text: 'Choose from 10 professional designs and add your colours. Your agency website, a personal site for every agent and a page for every listing all go live together, with no web designer needed.',
            visual: (
                <>
                    <Frame
                        src="/images/site-templates/previews/coastal.jpg"
                        alt="The agency website in the Coastal design"
                        className="top-2 left-0 w-[560px]"
                    />
                    <Frame
                        src="/images/marketing/agent-site.jpg"
                        alt="An agent’s own website with reviews and booking"
                        className="top-[200px] left-[200px] z-[3] w-[420px]"
                    />
                    <Pop className="top-10 -right-2 z-[4] w-56">
                        <p className="font-semibold">northbank.com.au</p>
                        <span className="text-brand-muted text-xs">Published 9:42am with the Coastal design</span>
                    </Pop>
                </>
            ),
        },
    ];
}

interface HeroCarouselProps {
    name: string;
    trialDays: number;
}

/**
 * The home page hero (Sprint 52.2): six slides, one per thing an agency needs, chosen with the tabs or the arrow keys.
 * It moves on every few seconds, except when hovered, focused, paused, or when the visitor prefers reduced motion.
 */
export function HeroCarousel({ name, trialDays }: HeroCarouselProps) {
    const slides = heroSlides(name);
    const [index, setIndex] = useState(0);
    const [paused, setPaused] = useState(false);
    const [held, setHeld] = useState(false);
    const [reduced, setReduced] = useState(false);
    const tabs = useRef<(HTMLButtonElement | null)[]>([]);

    useEffect(() => {
        const query =
            typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
        setReduced(query?.matches ?? false);
    }, []);

    const moving = !paused && !held && !reduced;
    useEffect(() => {
        if (!moving) {
            return;
        }
        const timer = window.setTimeout(() => setIndex((i) => (i + 1) % slides.length), SLIDE_MS);
        return () => window.clearTimeout(timer);
    }, [moving, index, slides.length]);

    const go = (i: number, focus = false) => {
        const next = (i + slides.length) % slides.length;
        setIndex(next);
        if (focus) {
            tabs.current[next]?.focus();
        }
    };
    const onKey = (e: KeyboardEvent<HTMLDivElement>) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            go(index + (e.key === 'ArrowRight' ? 1 : -1), true);
        } else if (e.key === 'Home' || e.key === 'End') {
            e.preventDefault();
            go(e.key === 'Home' ? 0 : slides.length - 1, true);
        }
    };

    return (
        <section
            aria-roledescription="carousel"
            aria-label={`What ${name} does for agencies`}
            className="bg-brand-ink overflow-hidden text-white"
            onMouseEnter={() => setHeld(true)}
            onMouseLeave={() => setHeld(false)}
            onFocus={() => setHeld(true)}
            onBlur={(e) => !e.currentTarget.contains(e.relatedTarget as Node | null) && setHeld(false)}
        >
            <div className="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:pt-14">
                {slides.map((s, i) => (
                    <div
                        key={s.key}
                        id={`hero-slide-${s.key}`}
                        role="tabpanel"
                        aria-roledescription="slide"
                        aria-labelledby={`hero-tab-${s.key}`}
                        hidden={i !== index}
                        className="grid items-center gap-10 lg:min-h-[560px] lg:grid-cols-[.9fr_1.1fr] lg:gap-14"
                    >
                        <div>
                            {s.kicker && <p className="text-brand-gold mb-4 font-semibold">{s.kicker}</p>}
                            {i === 0 ? (
                                <h1 className="font-display text-[2.6rem] leading-[1.02] font-bold tracking-tight sm:text-6xl">{s.title}</h1>
                            ) : (
                                <p className="font-display text-[2.6rem] leading-[1.02] font-bold tracking-tight sm:text-6xl">{s.title}</p>
                            )}
                            <p className="mt-5 max-w-xl text-lg text-white/75">{s.text}</p>
                            <div className="mt-7 flex flex-wrap gap-3">
                                <Link
                                    href="/agencies/join"
                                    className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold"
                                >
                                    Start free trial
                                </Link>
                                <Link
                                    href="/how-it-works"
                                    className="inline-flex min-h-12 items-center rounded-full border border-white/55 px-6 font-semibold"
                                >
                                    See how it works
                                </Link>
                            </div>
                            <p className="mt-4 text-sm text-white/60">
                                {trialDays} days free. No setup fee. No lock-in. We move your data in for free.
                            </p>
                        </div>
                        <div
                            className="relative -mb-[260px] h-[520px] w-[200%] origin-top-left scale-50 sm:-mb-[156px] sm:w-[143%] sm:scale-[.7] lg:mb-0 lg:w-auto lg:scale-100"
                            aria-hidden="true"
                        >
                            {s.visual}
                        </div>
                    </div>
                ))}
                <div className="mt-8 flex items-start gap-3 border-t border-white/15">
                    <div role="tablist" aria-label="Choose a slide" className="grid flex-1 grid-cols-3 lg:grid-cols-6" onKeyDown={onKey}>
                        {slides.map((s, i) => (
                            <button
                                key={s.key}
                                ref={(el) => {
                                    tabs.current[i] = el;
                                }}
                                id={`hero-tab-${s.key}`}
                                type="button"
                                role="tab"
                                aria-selected={i === index}
                                aria-controls={`hero-slide-${s.key}`}
                                tabIndex={i === index ? 0 : -1}
                                onClick={() => go(i)}
                                className={cn(
                                    'relative flex min-h-11 flex-col items-start justify-start py-4 pr-4 text-left text-sm',
                                    i === index
                                        ? 'before:bg-brand-gold text-white/80 before:absolute before:-top-px before:left-0 before:h-[3px] before:w-3/5'
                                        : 'text-white/55',
                                )}
                            >
                                <span className={cn('block text-base font-semibold', i === index ? 'text-white' : 'text-white/80')}>{s.tab}</span>
                                <span className="hidden sm:block">{s.tabLine}</span>
                            </button>
                        ))}
                    </div>
                    {!reduced && (
                        <button
                            type="button"
                            onClick={() => setPaused((p) => !p)}
                            aria-label={paused ? 'Play the slides' : 'Pause the slides'}
                            className="mt-3 inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-white/25"
                        >
                            {paused ? <Play className="size-4" aria-hidden="true" /> : <Pause className="size-4" aria-hidden="true" />}
                        </button>
                    )}
                </div>
            </div>
        </section>
    );
}
