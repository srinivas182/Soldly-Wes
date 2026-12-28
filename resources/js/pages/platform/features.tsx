import { Link, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect } from 'react';

import { heroSlides } from '@/components/soldly/marketing/hero-carousel';
import { FinalCta } from '@/components/soldly/marketing/home-sections';
import { AreaFull, type ShowcaseAreas } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

export interface FeaturesProps {
    areas: ShowcaseAreas;
    count: number;
}

/** The agency's journey on Soldly, from sign-up to growing (Sprint 52.3). */
export const JOURNEY: [string, string][] = [
    ['Sign up', 'Fees, web address, design and team. About 10 minutes.'],
    ['Move in free', 'Contacts, listings and history, checked first.'],
    ['Go live', 'Agency site and a site for every agent.'],
    ['Win sellers', 'Appraisal QR, price estimates and your packages.'],
    ['List', 'AI listing studio, photo checks, approval.'],
    ['Publish', 'realestate.com.au, Domain and socialrealestate.ai.'],
    ['Buyers and offers', 'Inspections, scored buyers, online offers.'],
    ['Sold and settled', 'Contract, cooling-off and vendor reports.'],
    ['Grow', 'Agent activity, recognition and the Academy.'],
];

const W = 1160;
const H = 560;

/** Points along the road: low, high, low… so the labels sit above and below it in turn. */
function roadPoints(): [number, number][] {
    const n = JOURNEY.length;
    return JOURNEY.map((_, i) => [70 + (i * (W - 140)) / (n - 1), i % 2 === 0 ? 360 : 190]);
}

/** A smooth road through the points (Catmull-Rom turned into Bézier curves). */
export function roadPath(pts: [number, number][] = roadPoints()): string {
    let d = `M ${pts[0][0]} ${pts[0][1]}`;
    for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[Math.max(0, i - 1)];
        const p1 = pts[i];
        const p2 = pts[i + 1];
        const p3 = pts[Math.min(pts.length - 1, i + 2)];
        const c1 = [p1[0] + (p2[0] - p0[0]) / 6, p1[1] + (p2[1] - p0[1]) / 6];
        const c2 = [p2[0] - (p3[0] - p1[0]) / 6, p2[1] - (p3[1] - p1[1]) / 6];
        d += ` C ${Math.round(c1[0])} ${Math.round(c1[1])}, ${Math.round(c2[0])} ${Math.round(c2[1])}, ${Math.round(p2[0])} ${p2[1]}`;
    }
    return d;
}

function Journey() {
    const pts = roadPoints();
    const d = roadPath(pts);

    return (
        <ol aria-label="An agency’s journey on SoldSolo" className="mt-10 grid gap-5 lg:relative lg:mt-14 lg:block lg:h-[560px]">
            <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="absolute inset-0 hidden h-full w-full lg:block" aria-hidden="true">
                <path d={d} fill="none" stroke="rgba(255,255,255,.12)" strokeWidth="34" strokeLinecap="round" />
                <path d={d} fill="none" stroke="var(--color-brand-gold)" strokeWidth="2.5" strokeDasharray="10 12" />
            </svg>
            {JOURNEY.map(([title, text], i) => {
                const [x, y] = pts[i];
                const up = y < 300;
                return (
                    <li
                        key={title}
                        className={cn(
                            'grid grid-cols-[46px_1fr] gap-x-4 lg:absolute lg:flex lg:w-52 lg:-translate-x-1/2 lg:flex-col lg:items-center lg:text-center',
                            up && 'lg:-translate-y-full lg:flex-col-reverse',
                        )}
                        style={{ left: `${(x / W) * 100}%`, top: up ? y + 23 : y - 23 }}
                    >
                        <span
                            className="bg-brand-gold text-brand-ink font-display row-span-2 grid size-[46px] place-items-center rounded-full text-xl font-extrabold lg:shadow-[0_0_0_7px_var(--color-brand-ink)]"
                            aria-hidden="true"
                        >
                            {i + 1}
                        </span>
                        <span className={cn(up ? 'lg:mb-3' : 'lg:mt-3')}>
                            <b className="font-display block text-lg">{title}</b>
                            <span className="block text-sm text-white/65">{text}</span>
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/** A hero slide's picture, scaled to fit a column (Sprint 52.3). */
function Stage({ children }: { children: ReactNode }) {
    return (
        <div className="bg-brand-ink relative h-[280px] overflow-hidden rounded-2xl sm:h-[400px]" aria-hidden="true">
            <div className="absolute top-5 left-5 h-[520px] w-[680px] origin-top-left scale-[.46] sm:scale-[.68]">{children}</div>
        </div>
    );
}

function Panel({ title, rows, note }: { title: string; rows: [string, string][]; note?: string }) {
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-6 sm:p-8">
            <h3 className="text-brand-muted text-sm font-semibold">{title}</h3>
            {rows.map(([a, b]) => (
                <div key={a} className="border-brand-line flex items-baseline justify-between gap-4 border-b py-3.5 last:border-b-0">
                    <span>{a}</span>
                    <span className="text-right font-medium">{b}</span>
                </div>
            ))}
            {note && <p className="text-brand-muted mt-3 text-sm">{note}</p>}
        </div>
    );
}

interface Module {
    key: string;
    name: string;
    title: string;
    challenge: string;
    way: string;
    includes: string[];
    visual: ReactNode;
}

function modules(name: string): Module[] {
    const slide = Object.fromEntries(heroSlides(name).map((s) => [s.key, s.visual]));
    const img = (src: string, alt: string) => (
        <img src={src} alt={alt} loading="lazy" className="border-brand-line rounded-2xl border shadow-[0_30px_60px_-30px_rgba(16,36,31,.45)]" />
    );

    return [
        {
            key: 'packages',
            name: 'Sales packages for every seller',
            title: 'Say yes to every seller. Earn at every level.',
            challenge: 'Owners who won’t pay full commission go to a DIY site, and your agency never hears from them again.',
            way: 'Offer private, agent-assisted or full-service sales under your brand. Fixed-fee packages are paid to your Stripe account upfront, and each one says which jobs your agent does.',
            includes: [
                'Package builder with a live preview',
                'You sell it, agent-assisted or agent sells it',
                'Optional success fee, capped',
                'Pay at settlement through Property.Credit or CampaignAgent',
            ],
            visual: <Stage>{slide.income}</Stage>,
        },
        {
            key: 'listings',
            name: 'Listings and portals',
            title: 'List once. Live everywhere, and complete before anyone sees it.',
            challenge:
                'Listings wait days for copy, photos are the wrong shape, each portal needs its own upload, and a rejection is found days later.',
            way: 'AI writes the listing from the facts or your voice note, photos are checked and cropped to 4:3, and one click sends it to realestate.com.au, Domain and socialrealestate.ai with each portal’s status live.',
            includes: [
                'Speak or type your listing',
                'Photo checks, a crop tool and honest AI touch-ups',
                'Approve with the buyer page in front of you',
                'Live status per portal, and REAXML for any other',
            ],
            visual: <Stage>{slide.portals}</Stage>,
        },
        {
            key: 'buyers',
            name: 'Buyers, inspections and offers',
            title: 'Never lose a buyer between the open home and the offer.',
            challenge: 'Buyers sign a paper sheet at the open home, the notes stay in the agent’s head, and nobody follows up.',
            way: 'Buyers check in by QR, agents leave a voice note, and every buyer is scored hot, warm or cold with the reasons. Private times are booked online and offers come in online.',
            includes: [
                'QR check-in at every open home',
                'Voice notes typed out for you',
                'Likelihood score with every reason shown',
                'Online offers and a buyer board',
            ],
            visual: <Stage>{slide.buyers}</Stage>,
        },
        {
            key: 'pipeline',
            name: 'Pipeline and CRM',
            title: 'Every seller from first call to sold.',
            challenge: 'Seller prospects live in spreadsheets and agents’ heads, so follow-ups are missed and listings go to competitors.',
            way: 'Every prospect is on one board with the next step set for you. New leads show a countdown to the reply deadline, and quick add works from any page or your phone.',
            includes: [
                'New leads with a reply countdown',
                'Next step set by each stage',
                'Saved views for principals',
                'Built for the phone, swipe to move',
            ],
            visual: img('/images/marketing/app-dashboard.jpg', 'The agency dashboard with today’s tasks'),
        },
        {
            key: 'websites',
            name: 'Websites',
            title: 'A website your agency is proud of.',
            challenge: 'The agency website looks dated, and agents have no page of their own to send to sellers.',
            way: 'Pick one of 10 professional designs. Your agency site, a site for every agent and every listing page go live together in your colours, and you edit them on the page.',
            includes: [
                '10 designs with real photography',
                'A website for every agent, with reviews',
                'Listing pages with map, suburb and repayments',
                'Website builder with AI',
            ],
            visual: <Stage>{slide.websites}</Stage>,
        },
        {
            key: 'marketing',
            name: 'Marketing',
            title: 'Every listing marketed in your brand, without the agency.',
            challenge: 'Social posts, videos and brochures take hours, and every agent does them differently.',
            way: 'AI writes a post for each platform from the listing facts, every listing gets a video in every shape, and brochures and campaigns use your brand kit. You see each post as the feed will before it goes.',
            includes: [
                'Posts for Facebook, Instagram and LinkedIn',
                'Listing videos in vertical, square and landscape',
                'Brochures and campaigns in your brand kit',
                'Risky claims flagged before anything goes out',
            ],
            visual: (
                <Panel
                    title="Marketing for 9 Fig Tree Lane"
                    rows={[
                        ['Facebook post', 'Ready to approve'],
                        ['Instagram Reel, 30 seconds', 'Ready to approve'],
                        ['LinkedIn post', 'Ready to approve'],
                        ['Brochure, A4', 'In your brand kit'],
                        ['“Walk to school”', 'Check this claim'],
                    ]}
                    note="An example from the demo agency."
                />
            ),
        },
        {
            key: 'ai',
            name: `Ask ${name}`,
            title: 'AI that does the admin. You approve it.',
            challenge: 'Admin takes hours every week that agents should spend with sellers and buyers.',
            way: `Type or say what you need on any page. Ask ${name} writes, moves and books things, shows what will change, and acts only when you press Do it. On your website it answers buyers from your listings.`,
            includes: [
                'Works on every back-office page',
                'Shows every change before it happens',
                'Website bot that books appraisals',
                'Every action kept on the timeline',
            ],
            visual: <Stage>{slide.ai}</Stage>,
        },
        {
            key: 'team',
            name: 'Team, plans and reports',
            title: 'See what every agent brings in.',
            challenge: 'Principals can’t see who is performing, and pay for seats they can’t control.',
            way: 'Put each agent on the plan that suits them and choose who pays. See each agent’s activity, send vendors their reports automatically, and recognise wins every fortnight.',
            includes: [
                'A plan per agent, agency or agent pays',
                'Agent activity and reply times',
                'Vendor reports without contact details',
                `${name} Academy for your team`,
            ],
            visual: (
                <Panel
                    title="Your team this fortnight"
                    rows={[
                        ['Jess Morgan, Pro, agency pays', '14 enquiries, all answered'],
                        ['Sam Reid, Starter, pays himself', '9 enquiries, 8 answered'],
                        ['Priya Shah, Pro, agency pays', '11 enquiries, all answered'],
                        ['Tom Nguyen, Starter, agency pays', '6 enquiries, 4 answered'],
                    ]}
                    note="An example from the demo agency."
                />
            ),
        },
        {
            key: 'move',
            name: 'Move in free',
            title: 'Switch without losing a listing.',
            challenge: 'Moving systems feels like weeks of re-typing and a gap on the portals.',
            way: 'We bring your contacts, listings, photos and history across and check every record before anything goes live. Two-way sync keeps your old CRM in step while you switch.',
            includes: [
                'From Mantis, Rex, VaultRE, AgentBox or MRI Eagle',
                'Checked before it goes live',
                'Two-way CRM sync while you switch',
                'Portal listings stay live',
            ],
            visual: (
                <Panel
                    title="Moving your agency from your old system"
                    rows={[
                        ['Contacts', 'Checked'],
                        ['Listings', 'Checked'],
                        ['Photos', 'Copied'],
                        ['Notes and history', 'Copied'],
                        ['Portal listings', 'Stayed live'],
                    ]}
                    note="You see the check report before anything goes live."
                />
            ),
        },
    ];
}

/**
 * Opens at the section in the address, such as /features#listings from the home page (owner, 21 Dec 2026). The
 * browser looks for it before the page has drawn, so it is found again once the page is up and after the pictures
 * load, which can move it.
 */
export function useScrollToHash() {
    useEffect(() => {
        const id = decodeURIComponent(window.location.hash.slice(1));
        if (!id) {
            return;
        }
        const go = () => document.getElementById(id)?.scrollIntoView({ block: 'start' });
        const frame = window.requestAnimationFrame(go);
        const later = window.setTimeout(go, 400);
        window.addEventListener('load', go, { once: true });
        return () => {
            window.cancelAnimationFrame(frame);
            window.clearTimeout(later);
            window.removeEventListener('load', go);
        };
    }, []);
}

/** Why Soldly (Sprint 52.3): the agency's journey, every module's challenge and answer, then every feature. */
export default function Features({ areas, count }: FeaturesProps) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    useScrollToHash();

    return (
        <PlatformLayout tone="dark" title={`Why ${name}`}>
            <section className="bg-brand-ink pb-16 text-white">
                <div className="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:pt-16">
                    <h1 className="font-display max-w-[15ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                        Why agencies choose {name}.
                    </h1>
                    <p className="mt-5 max-w-2xl text-lg text-white/75">
                        Follow an agency from sign-up to sold. Every step runs on one platform, so nothing is typed twice and no buyer or seller is
                        lost between tools.
                    </p>
                    <Journey />
                </div>
            </section>

            {modules(name).map((m, i) => (
                <section
                    key={m.key}
                    id={m.key}
                    aria-labelledby={`${m.key}-title`}
                    className={cn('border-brand-line scroll-mt-6 border-b py-20', i % 2 === 0 && 'bg-white')}
                >
                    <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16">
                        <div className={cn(i % 2 === 1 && 'lg:order-2')}>
                            <p className="text-brand-green flex items-center gap-2.5 font-semibold">
                                <span
                                    className="bg-brand-mint font-display grid size-7 place-items-center rounded-lg font-extrabold"
                                    aria-hidden="true"
                                >
                                    {i + 1}
                                </span>
                                {m.name}
                            </p>
                            <h2 id={`${m.key}-title`} className="font-display mt-3 max-w-[20ch] text-4xl leading-[1.05] font-bold tracking-tight">
                                {m.title}
                            </h2>
                            <dl className="mt-6 space-y-4">
                                <div className="bg-tone-red-bg rounded-xl px-5 py-4">
                                    <dt className="text-tone-red-fg text-sm font-bold">The challenge</dt>
                                    <dd className="mt-1">{m.challenge}</dd>
                                </div>
                                <div className="bg-tone-green-bg rounded-xl px-5 py-4">
                                    <dt className="text-tone-green-fg text-sm font-bold">The {name} way</dt>
                                    <dd className="mt-1">{m.way}</dd>
                                </div>
                            </dl>
                            <ul className="text-brand-muted mt-5 space-y-2" aria-label={`What ${m.name.toLowerCase()} includes`}>
                                {m.includes.map((x) => (
                                    <li key={x} className="flex gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="border-brand-green mt-1.5 h-3 w-1.5 shrink-0 rotate-45 border-r-2 border-b-2"
                                        />
                                        {x}
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <div>{m.visual}</div>
                    </div>
                </section>
            ))}

            <section aria-labelledby="every-title" className="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                <h2 id="every-title" className="font-display text-4xl font-bold tracking-tight">
                    Every feature, in detail
                </h2>
                <p className="text-brand-muted mt-3 max-w-2xl text-lg">{count} features on one system. New features are added here as they ship.</p>
                <nav aria-label="Jump to" className="mt-6 flex flex-wrap gap-2 text-sm font-medium">
                    {Object.entries(areas).map(([id, a]) => (
                        <a key={id} href={`#${id}`} className="border-brand-line rounded-full border bg-white px-4 py-2">
                            {a.title}
                        </a>
                    ))}
                </nav>
                <div className="mt-10 space-y-14">
                    {Object.entries(areas).map(([id, a]) => (
                        <AreaFull key={id} id={id} area={a} />
                    ))}
                </div>
                <Link href="/pricing" className="text-brand-green mt-10 inline-block font-semibold underline underline-offset-4">
                    See what each plan includes
                </Link>
            </section>
            <FinalCta name={name} trialDays={14} />
        </PlatformLayout>
    );
}
