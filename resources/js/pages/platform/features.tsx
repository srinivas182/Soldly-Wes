import { Link, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect } from 'react';

import { AudienceTabs } from '@/components/soldly/marketing/audiences';
import { heroSlides, SellerLeads } from '@/components/soldly/marketing/hero-carousel';
import { FinalCta } from '@/components/soldly/marketing/home-sections';
import { AreaFull, type ShowcaseAreas } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

export interface FeaturesProps {
    areas: ShowcaseAreas;
    count: number;
    /** Sprint 69.3: the Private sellers tab shows only while Soldly sells to them. */
    sellersOpen?: boolean;
}

/** The agency's journey on Soldly, from sign-up to growing (Sprint 52.3). */
export const JOURNEY: [string, string][] = [
    ['Set up', 'Choose your plan, design and team.'],
    ['Switch or start fresh', 'We’ll move your data for free, or you can start new.'],
    ['Launch your brand', 'Your agency and agent websites, live within 3 days.'],
    ['Win more sellers', 'Accept seller leads from home owners near you.'],
    ['Create your listing', 'Write it with AI, check photos and get approval.'],
    ['Publish in one click', 'realestate.com.au, Domain and socialrealestate.ai.'],
    ['Find the right buyer', 'Run inspections, score buyers and manage offers.'],
    ['Get it sold', 'Track contracts, cooling-off dates and vendor updates.'],
    ['Grow your agency', 'Track results, recognise your team and build skills.'],
];

const W = 1160;
const H = 560;

/** Points along the road: low, high, low… so the labels sit above and below it in turn. */
function roadPoints(steps: [string, string][] = JOURNEY): [number, number][] {
    const n = steps.length;
    return steps.map((_, i) => [70 + (i * (W - 140)) / (n - 1), i % 2 === 0 ? 360 : 190]);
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

/** The road of numbered steps; Why us for solo agents and private sellers reuse it with their own steps (Sprint 69.1). */
export function Journey({ steps = JOURNEY, label = 'An agency’s journey on SoldSolo' }: { steps?: [string, string][]; label?: string }) {
    const pts = roadPoints(steps);
    const d = roadPath(pts);

    return (
        <ol aria-label={label} className="mt-10 grid gap-5 lg:relative lg:mt-14 lg:block lg:h-[560px]">
            <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="absolute inset-0 hidden h-full w-full lg:block" aria-hidden="true">
                <path d={d} fill="none" stroke="rgba(255,255,255,.12)" strokeWidth="34" strokeLinecap="round" />
                <path d={d} fill="none" stroke="var(--color-brand-gold)" strokeWidth="2.5" strokeDasharray="10 12" />
            </svg>
            {steps.map(([title, text], i) => {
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
    /** A line under the list, such as which plans include it (Sprint 66.2). */
    note?: string;
    visual: ReactNode;
}

function modules(name: string): Module[] {
    const slide = Object.fromEntries(heroSlides(name).map((s) => [s.key, s.visual]));
    const img = (src: string, alt: string) => (
        <img src={src} alt={alt} loading="lazy" className="border-brand-line rounded-2xl border shadow-[0_30px_60px_-30px_rgba(16,36,31,.45)]" />
    );

    return [
        {
            key: 'leads',
            name: 'Seller leads near you',
            title: 'Home owners near you, sent to you.',
            challenge: 'Owners who sell privately to save on commission are usually lost leads, even when they would value an expert’s help.',
            way: `Owners selling privately with ${name} who want an expert are matched with verified agencies nearby. You see the suburb, the type of home and the timing, then accept and pay a small lead fee, and the seller is yours alone. Private selling stays with ${name}, so you never compete with your own platform.`,
            includes: [
                'Requests only from home owners near your offices',
                'The suburb, home and timing before you accept',
                'Their details straight into your pipeline once connected',
                'Verified agencies only',
            ],
            visual: <SellerLeads />,
        },
        {
            key: 'listings',
            name: 'Listings and portals',
            title: 'List once. Go live everywhere that matters.',
            challenge:
                'Writing copy, resizing photos and uploading to each portal takes time. If a listing is rejected, you may not find out for days.',
            way: `Type the details or record a voice note, and AI drafts your listing. ${name} checks and crops your photos, then publishes to realestate.com.au, Domain and socialrealestate.ai in one click once you approve.`,
            includes: [
                'Create a listing by typing or speaking',
                'Check, crop and enhance photos without misrepresenting the property',
                'See exactly what buyers will see before you approve',
                'Track each portal’s status and get clear instructions if something needs fixing',
                'Send listings to other portals that accept REAXML',
            ],
            visual: <Stage>{slide.portals}</Stage>,
        },
        {
            key: 'buyers',
            name: 'Buyers, inspections and offers',
            title: 'Never lose a buyer between the open home and the offer.',
            challenge: 'Names stay on a paper sheet, notes stay in the agent’s head, and interested buyers never get a call back.',
            way: `Buyers check in with a QR code and agents record a quick voice note. ${name} scores each buyer hot, warm or cold, shows you why and sets the next step, so your agents know who to call first.`,
            includes: [
                'Check buyers in by QR code at every open home',
                'Turn agents’ voice notes into written notes automatically',
                'See the reasons behind every buyer’s score',
                'Let buyers book private inspections online',
                'Receive and manage offers in one place',
            ],
            visual: <Stage>{slide.buyers}</Stage>,
        },
        {
            key: 'pipeline',
            name: 'Pipeline and CRM',
            title: 'Follow every seller from first call to sold.',
            challenge: 'When seller leads sit in spreadsheets and agents’ heads, follow-ups get missed and the listing goes to another agency.',
            way: 'See every seller on one board, with the next step already set. A countdown on each new lead shows how long you have to reply, so your team can respond first and offer the package that suits.',
            includes: [
                'See how long you have to reply to every new lead',
                'Get a clear next step at every stage',
                'Manage appraisals and proposals alongside your pipeline',
                'Save the views you check most as a principal',
                'Add leads and update their progress from your phone',
            ],
            visual: img('/images/marketing/app-pipeline.jpg', 'The seller pipeline: sellers at each stage, with the next step on each'),
        },
        {
            key: 'websites',
            name: 'Websites',
            title: 'A website your agency is proud of. Live within 3 days.',
            challenge:
                'An outdated website, or none at all, makes it harder to win a seller’s trust. And without a page of their own, agents have nothing personal to send.',
            way: 'Choose from 10 professional designs and add your colours. Your agency site, a site for every agent and a page for every listing launch together, giving your whole team a polished, consistent brand.',
            includes: [
                'Start with a complete design, including photography and wording',
                'Give every agent their own website, with client reviews',
                'Show buyers maps, suburb details and repayment estimates on every listing',
                'Update your site yourself, with AI to help',
            ],
            note: 'Use your own domain on Pro and Network.',
            visual: <Stage>{slide.websites}</Stage>,
        },
        {
            key: 'marketing',
            name: 'Marketing',
            title: 'Market every listing like a big agency.',
            challenge:
                'Creating posts, videos and brochures takes hours, and when every agent does it their own way, your brand looks different each time.',
            way: `Turn one listing into social posts, videos and a brochure, all in your brand. ${name} flags claims that need checking and shows you how each post will look, so nothing goes out until you approve it.`,
            includes: [
                'Create posts written for Facebook, Instagram and LinkedIn',
                'Get listing videos in vertical, square and landscape',
                'Produce brochures and campaigns that match your brand',
                'Check flagged claims before anything is published',
            ],
            note: 'Newsletters and paid ads are on Pro and Network. You are still responsible for what you advertise.',
            visual: <MarketingPreview />,
        },
        {
            key: 'ai',
            name: `Ask ${name}`,
            title: `Ask ${name} does the admin. You have the final say.`,
            challenge: 'Agents lose hours to admin every week, when that time is better spent with sellers and buyers.',
            way: `Type or say what you need, and Ask ${name} drafts listings, updates your pipeline and books follow-ups. In your back office, nothing changes until you approve it. On your website, it answers buyers’ questions and books appraisals, day and night.`,
            includes: [
                'Ask for help from any page in your back office',
                'Review every back-office change before it happens',
                'Let your website assistant answer buyers and book appraisals',
                'See a record of every action on the timeline',
            ],
            visual: <Stage>{slide.ai}</Stage>,
        },
        {
            key: 'team',
            name: 'Team, plans and reports',
            title: 'Build a team that wins more listings.',
            challenge:
                'Without a clear view of your team, leads go unanswered, good work goes unnoticed and you pay for software some agents barely use.',
            way: 'Choose the right plan for each agent and decide who pays. See which leads need a reply, who’s performing well and who needs support, while your vendors get regular updates.',
            includes: [
                'Mix plans across your team, paid by the agency or the agent',
                'See each agent’s activity and reply times',
                'Schedule clear reports for your vendors, with buyers’ contact details kept private',
                'Recognise your team’s wins every fortnight',
                `Build skills with ${name} Academy`,
            ],
            visual: (
                <Panel
                    title="Your team this fortnight"
                    rows={[
                        ['Jess Morgan · Pro', '3 listings won, all enquiries answered'],
                        ['Sam Reid · Starter', '2 appraisals booked, all enquiries answered'],
                        ['Priya Shah · Pro', '2 listings won, all enquiries answered'],
                        ['Tom Nguyen · Starter', '1 appraisal booked, 2 enquiries need a reply'],
                    ]}
                    note="An example from the demo agency."
                />
            ),
        },
        {
            key: 'move',
            name: 'Switch for free',
            title: 'Switch without losing a listing.',
            challenge: 'Changing systems can feel like weeks of retyping, with the risk of your listings dropping off the portals.',
            way: 'We move your contacts, listings, photos, notes and history for free, usually within a day. You get a full report to review before anything goes live, and your old CRM can stay in sync while your team changes over.',
            includes: [
                'Move from Mantis, Rex, VaultRE, AgentBox, MRI Eagle or a spreadsheet',
                'Review every check before you go live',
                'Keep both systems in sync while you switch (Rex, VaultRE, AgentBox and MRI Eagle)',
                'We’ll help you plan the switch so your portal listings stay live',
            ],
            note: 'Starting a new agency? There’s nothing to move, so you can start fresh today.',
            visual: (
                <Panel
                    title="Moving your agency from your old system"
                    rows={[
                        ['Contacts', '✓ 2,418 moved, 6 to review'],
                        ['Listings', '✓ 34 moved'],
                        ['Photos', '✓ 1,206 moved'],
                        ['Notes and history', '✓ 9,870 moved'],
                        ['Portal listings', '✓ 34 live'],
                    ]}
                    note="An example from the demo agency. You review the report before anything goes live."
                />
            ),
        },
    ];
}

/** Marketing for one listing: a post, a Reel and a brochure, each waiting for approval (owner, 28 Dec 2026). */
function MarketingPreview() {
    const card = 'border-brand-line flex flex-col rounded-xl border bg-white p-3 shadow-[0_20px_40px_-28px_rgba(16,36,31,.5)]';
    const ready = (
        <span className="bg-tone-green-bg text-tone-green-fg mt-2 w-fit rounded-full px-2 py-0.5 text-xs font-semibold">Ready to approve</span>
    );

    return (
        <div
            className="bg-brand-ink rounded-2xl p-5 sm:p-6"
            aria-label="Marketing for 9 Fig Tree Lane: a Facebook post, an Instagram Reel and a brochure, each ready to approve"
        >
            <p className="text-sm font-semibold text-white">Marketing for 9 Fig Tree Lane</p>
            <div className="mt-4 grid grid-cols-3 gap-3 text-xs">
                <div className={card}>
                    <span className="text-brand-muted font-semibold">Facebook post</span>
                    <img src="/images/site-templates/coastal-hero.jpg" alt="" className="mt-2 aspect-[4/3] w-full rounded-md object-cover" />
                    <span className="mt-2">Just listed in Parkside: 4 bedrooms, a big backyard and a short walk to the park.</span>
                    {ready}
                </div>
                <div className={card}>
                    <span className="text-brand-muted font-semibold">Instagram Reel, 30s</span>
                    <img src="/images/site-templates/coastal-hero.jpg" alt="" className="mt-2 aspect-[9/14] w-full rounded-md object-cover" />
                    {ready}
                </div>
                <div className={card}>
                    <span className="text-brand-muted font-semibold">Brochure, A4</span>
                    <div className="mt-2 aspect-[3/4] w-full rounded-md border border-[#e3e8e5] p-2">
                        <div className="bg-brand-ink h-2 w-1/2 rounded" />
                        <img src="/images/site-templates/coastal-hero.jpg" alt="" className="mt-2 aspect-[4/3] w-full rounded object-cover" />
                        <div className="mt-2 h-1.5 w-full rounded bg-[#e3e8e5]" />
                        <div className="mt-1 h-1.5 w-3/4 rounded bg-[#e3e8e5]" />
                    </div>
                    {ready}
                </div>
            </div>
            <div className="bg-tone-orange-bg text-tone-orange-fg mt-4 rounded-xl px-4 py-3 text-sm">
                <b>Check this claim:</b> “Walk to school”. Confirm the distance before publishing.
            </div>
            <p className="mt-3 text-xs text-white/60">An example from the demo agency.</p>
        </div>
    );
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
export default function Features({ areas, count, sellersOpen = false }: FeaturesProps) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    useScrollToHash();

    return (
        <PlatformLayout tone="dark" title={`Why ${name}`}>
            <section className="bg-brand-ink pb-16 text-white">
                <div className="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:pt-16">
                    <div className="mb-10">
                        <AudienceTabs current="agencies" page="why" tone="dark" sellersOpen={sellersOpen} />
                    </div>
                    <h1 className="font-display max-w-[15ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                        From day one to sold, all in one place.
                    </h1>
                    <p className="mt-5 max-w-2xl text-lg text-white/75">
                        See how {name} supports your agency at every step, whether you’re starting out or switching over. Enter details once, and keep
                        every buyer and seller in one place.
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
                            <p className="text-brand-green font-semibold">{m.name}</p>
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
                            {m.note && <p className="text-brand-muted mt-4 text-sm">{m.note}</p>}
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
