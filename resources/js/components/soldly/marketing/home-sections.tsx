import { Link } from '@inertiajs/react';
import {
    Accessibility,
    ArrowRightToLine,
    BadgeDollarSign,
    Columns3,
    FileText,
    Globe,
    ImageIcon,
    MapPin,
    Megaphone,
    MonitorSmartphone,
    Sparkles,
    UserCheck,
    Users,
} from 'lucide-react';
import { type ComponentType } from 'react';

import { DemoLink } from '@/components/soldly/marketing/demo-link';
import { cn } from '@/lib/utils';

/** A section heading in the display face (Sprint 52.2). */
export function SectionTitle({ id, children, className }: { id: string; children: string; className?: string }) {
    return (
        <h2 id={id} className={cn('font-display max-w-[20ch] text-4xl leading-[1.04] font-bold tracking-tight sm:text-5xl', className)}>
            {children}
        </h2>
    );
}

function Lead({ children, className }: { children: string; className?: string }) {
    return <p className={cn('text-brand-muted mt-5 max-w-2xl text-lg', className)}>{children}</p>;
}

/** The nine modules, each linked to its part of Why Soldly (Sprint 52.2). */
export function platformModules(
    name: string,
): { key: string; icon: ComponentType<{ className?: string }>; title: string; text: string; link: string }[] {
    return [
        {
            key: 'leads',
            icon: BadgeDollarSign,
            title: 'Seller leads near you',
            text: `Home owners selling privately with ${name} who want an expert are matched with verified agencies nearby. The first agency to accept pays a small lead fee and gets the seller to itself.`,
            link: 'See seller leads',
        },
        {
            key: 'listings',
            icon: MonitorSmartphone,
            title: 'Listings and portals',
            text: 'Create polished listings with AI, check your photos, and publish to realestate.com.au, Domain and socialrealestate.ai in one click.',
            link: 'See listings and portals',
        },
        {
            key: 'buyers',
            icon: UserCheck,
            title: 'Buyers, inspections and offers',
            text: 'Manage open homes, private inspections and online offers on one board, with buyers scored so you know who to call first.',
            link: 'See buyers and offers',
        },
        {
            key: 'pipeline',
            icon: Columns3,
            title: 'Pipeline and CRM',
            text: 'Follow every seller from first call to sold, with appraisals, proposals and today’s calls ready to go.',
            link: 'See pipeline and CRM',
        },
        {
            key: 'websites',
            icon: Globe,
            title: 'Websites',
            text: 'Launch your agency website, a site for every agent and a page for every listing, all in your brand.',
            link: 'See websites',
        },
        {
            key: 'marketing',
            icon: Megaphone,
            title: 'Marketing',
            text: 'Create social posts, listing videos, brochures and campaigns that always look like your agency.',
            link: 'See marketing',
        },
        {
            key: 'ai',
            icon: Sparkles,
            title: `Ask ${name}`,
            text: 'Hand the admin to your AI assistant. It does the work, and you have the final say.',
            link: `See Ask ${name}`,
        },
        {
            key: 'team',
            icon: Users,
            title: 'Team, plans and reports',
            text: 'Manage offices, roles and leads, give each agent their own plan, and keep vendors informed with clear reports.',
            link: 'See team and reports',
        },
        {
            key: 'move',
            icon: ArrowRightToLine,
            title: 'Switch for free',
            text: 'Bring your data from Mantis, Rex, VaultRE, AgentBox or MRI Eagle. Check everything before you go live.',
            link: 'See how switching works',
        },
    ];
}

export function PlatformMap({ name }: { name: string }) {
    return (
        <section aria-labelledby="platform-title" className="py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="platform-title">One platform for your whole agency.</SectionTitle>
                <Lead>
                    From the first appraisal to sold, run it all in one place. One login, one record of every buyer and seller, and no more juggling
                    separate tools.
                </Lead>
                <ul className="border-brand-ink mt-12 grid border-t-2 md:grid-cols-3">
                    {platformModules(name).map((m, i) => (
                        <li
                            key={m.key}
                            className={cn('border-brand-line border-b py-7 md:px-7', i % 3 !== 2 && 'md:border-r', i % 3 === 0 && 'md:pl-0')}
                        >
                            <m.icon className="text-brand-green size-7" aria-hidden="true" />
                            <h3 className="font-display mt-3 text-2xl font-bold tracking-tight">
                                <a href={`/features#${m.key}`} className="hover:underline">
                                    {m.title}
                                </a>
                            </h3>
                            <p className="text-brand-muted mt-1.5">{m.text}</p>
                            <a href={`/features#${m.key}`} className="text-brand-green mt-2 inline-block font-semibold underline underline-offset-4">
                                {m.link}
                            </a>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

/**
 * "Schedule a live demo" (Sprint 52.4, owner 21 Dec 2026): a professional call booked on HQ's booking page
 * (GoHighLevel or Calendly), in place of a shared demo account.
 */
export function DemoBand({ name }: { name: string }) {
    return (
        <section aria-labelledby="demo-title" className="bg-brand-green py-20 text-white">
            <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-[.9fr_1.1fr]">
                <div>
                    <SectionTitle id="demo-title">{`See how your agency could run on ${name}.`}</SectionTitle>
                    <p className="mt-5 max-w-xl text-lg text-white/80">
                        Book a free 20-minute video call with our team. We’ll tailor the demo to your agency, whether you’re established, switching
                        systems or just starting out.
                    </p>
                    <ul className="mt-5 space-y-2 text-white/90">
                        {[
                            'See your agency’s name on a website design you like',
                            'See how seller leads from home owners near you reach your pipeline',
                            'Find out how we move your data, and what stays live while you switch',
                            'Get your questions answered, and start your trial on the call if you’re ready',
                        ].map((t) => (
                            <li key={t} className="flex gap-3">
                                <span aria-hidden="true" className="border-brand-gold mt-1.5 h-3 w-1.5 shrink-0 rotate-45 border-r-2 border-b-2" />
                                {t}
                            </li>
                        ))}
                    </ul>
                    <div className="mt-7 flex flex-wrap items-center gap-4">
                        <DemoLink className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold">
                            Book my free demo
                        </DemoLink>
                        <span className="text-sm text-white/70">20 minutes. No obligation.</span>
                    </div>
                </div>
                <div className="relative">
                    <span className="bg-brand-gold text-brand-ink absolute -top-4 -right-4 z-10 rounded-full px-4 py-1.5 text-sm font-bold">
                        Live demo
                    </span>
                    <img
                        src="/images/marketing/app-todo.jpg"
                        alt="The agency’s To do today list: buyers to reply to, offers to answer and the next steps on each sale"
                        loading="lazy"
                        className="rounded-xl shadow-[0_40px_80px_-30px_rgba(0,0,0,.6)]"
                    />
                </div>
            </div>
        </section>
    );
}

const pains = (name: string): [string, string, string][] => [
    [
        'The owner liked us, then went with a DIY site to save on commission.',
        'Meet the owners who sell privately.',
        `Owners selling privately with ${name} who want an expert are passed to verified agencies nearby, so a DIY seller can still become your client.`,
    ],
    [
        'We use five systems, and none of them talk to each other.',
        'Run it all from one login.',
        'Your website, CRM, portals and AI assistant work together, with one record of every buyer and seller.',
    ],
    [
        'Our website looks older than the homes we sell.',
        'Get a website you’re proud of.',
        'Choose from 10 designs. Your agency site, agent sites and listing pages all update together, in your colours.',
    ],
    [
        'Switching software would cost us a month of listings.',
        'Switch without going offline.',
        'We move your data for free, and we plan the change so your portal listings can stay live while you switch.',
    ],
    [
        'I want my own agency, but I don’t know where to start.',
        'Start with everything in one place.',
        `Get your website, listings, CRM and portals from day one with ${name}, without piecing together separate tools.`,
    ],
];

export function Pains({ name }: { name: string }) {
    return (
        <section aria-labelledby="pains-title" className="py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="pains-title">Sound familiar?</SectionTitle>
                <Lead>{`The everyday problems that cost agencies listings, and how ${name} helps solve them.`}</Lead>
                <dl className="border-brand-ink mt-12 border-t-2">
                    {pains(name).map(([pain, fix, text]) => (
                        <div key={pain} className="border-brand-line grid gap-3 border-b py-8 md:grid-cols-[1.05fr_.95fr] md:gap-16">
                            <dt className="font-display text-2xl leading-tight font-semibold tracking-tight sm:text-3xl">{pain}</dt>
                            <dd className="text-brand-muted text-lg">
                                <b className="text-brand-green block">{fix}</b>
                                {text}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
        </section>
    );
}

const integrations: { group: string; line: string; items: [string, string][] }[] = [
    {
        group: 'Portals',
        line: 'Publish in one click',
        items: [
            ['realestate.com.au', 'Your account or ours'],
            ['Domain', 'Your account or ours'],
            ['socialrealestate.ai', 'Automatic, live status'],
            ['Any REAXML portal', 'Partners you approve'],
        ],
    },
    {
        group: 'Moving and sync',
        line: 'Bring your data, keep it in step',
        items: [
            ['Mantis', 'Move in free'],
            ['Rex', 'Move in or two-way sync'],
            ['VaultRE', 'Move in or two-way sync'],
            ['AgentBox', 'Move in or two-way sync'],
            ['MRI Eagle', 'Move in or two-way sync'],
        ],
    },
    {
        group: 'AI search',
        line: 'Where buyers now look',
        items: [
            ['ChatGPT', 'Buyers find your listings'],
            ['Claude', 'Buyers find your listings'],
        ],
    },
];

export function Integrations({ name }: { name: string }) {
    return (
        <section aria-labelledby="integrations-title" className="py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="integrations-title">Works with what you already use.</SectionTitle>
                <Lead>{`${name} connects to the portals, CRMs and systems Australian agencies already rely on.`}</Lead>
                <div className="mt-12 space-y-7">
                    {integrations.map((g) => (
                        <div key={g.group} className="border-brand-line grid gap-4 border-t pt-6 md:grid-cols-[220px_1fr] md:gap-8">
                            <div>
                                <h3 className="font-display text-xl font-bold">{g.group}</h3>
                                <p className="text-brand-muted text-sm">{g.line}</p>
                            </div>
                            <ul className="flex flex-wrap gap-3">
                                {g.items.map(([title, line]) => (
                                    <li
                                        key={title}
                                        className="border-brand-line min-w-[45%] flex-1 rounded-xl border bg-white px-4 py-3 sm:max-w-[240px] sm:min-w-[190px]"
                                    >
                                        <span className="font-display block text-lg font-bold tracking-tight">{title}</span>
                                        <span className="text-brand-muted text-sm">{line}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}

/** The ten built-in designs, in the order the sign-up shows them (Sprint 51.7). */
export const DESIGNS: [string, string][] = [
    ['classic', 'Classic'],
    ['modern', 'Modern'],
    ['coastal', 'Coastal'],
    ['prestige', 'Prestige'],
    ['rural', 'Rural'],
    ['rentals', 'Rentals first'],
    ['urban', 'Urban'],
    ['boutique', 'Boutique'],
    ['family', 'Family'],
    ['newhomes', 'New homes'],
];

export function DesignsStrip() {
    return (
        <section aria-labelledby="designs-title" className="bg-brand-mint py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="designs-title">10 designs. Your website live within 3 days.</SectionTitle>
                <Lead>
                    Choose the design that suits your agency and we’ll add your details, ready for you to review. Your agents’ sites and every listing
                    page follow the same look, so your whole brand launches together.
                </Lead>
                <ul className="mt-10 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                    {DESIGNS.map(([key, label]) => (
                        <li key={key}>
                            <a href={`/agencies/join/designs/${key}`} target="_blank" rel="noopener" className="group block">
                                <img
                                    src={`/images/site-templates/previews/${key}.jpg`}
                                    alt=""
                                    loading="lazy"
                                    className="border-brand-line aspect-[4/3] w-full rounded-lg border object-cover object-top"
                                />
                                <span className="mt-2 block text-sm font-semibold group-hover:underline">
                                    {label}
                                    <span className="sr-only"> (preview opens in a new tab)</span>
                                </span>
                            </a>
                        </li>
                    ))}
                </ul>
                <Link href="/designs" className="bg-brand-ink mt-8 inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white">
                    See every design
                </Link>
            </div>
        </section>
    );
}

export function AustralianRules({ name }: { name: string }) {
    const rules: [ComponentType<{ className?: string }>, string, string][] = [
        [
            FileText,
            'State by state',
            'Sale forms, disclosure and cooling-off dates follow the state the home is in, with the deadline on your to-do list.',
        ],
        [
            ImageIcon,
            'Honest marketing',
            'AI-altered photos are labelled “Digitally altered” automatically, and risky claims are flagged before a listing goes live.',
        ],
        [MapPin, 'Data kept in Sydney', 'Your agency’s data is stored in Australia, with sign-in protection and a record of every change.'],
        [
            Accessibility,
            'Accessible and checked',
            `Built to the WCAG 2.2 AA standard, and every change Ask ${name} suggests is shown to you before it happens.`,
        ],
    ];

    return (
        <section aria-labelledby="rules-title" className="bg-white py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="rules-title">Built for Australian rules.</SectionTitle>
                <Lead>{`Your licence and your name are on every sale. ${name} is built so your agency stays compliant without extra work.`}</Lead>
                <ul className="border-brand-ink mt-12 grid border-t-2 md:grid-cols-4">
                    {rules.map(([Icon, title, text], i) => (
                        <li
                            key={title}
                            className={cn('border-brand-line border-b py-7 md:border-b-0 md:px-7', i > 0 && 'md:border-l', i === 0 && 'md:pl-0')}
                        >
                            <Icon className="text-brand-green size-7" aria-hidden="true" />
                            <h3 className="font-display mt-3 text-xl font-bold">{title}</h3>
                            <p className="text-brand-muted mt-1.5">{text}</p>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

/** Sign up, move in, go live: a real sequence, so it is numbered (Sprint 52.2). */
export const STEPS: [string, string][] = [
    ['Sign up in four steps', 'Your fees, your web address, your design and your team.'],
    ['We move your data free', 'From your current system, with a full report to review before anything goes live.'],
    ['Go live', 'We plan the change with you so your portal listings can stay live while you move.'],
];

export function SwitchSteps({ name }: { name: string }) {
    return (
        <section aria-labelledby="switch-title" className="bg-brand-ink py-20 text-white sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="switch-title">Switch in a day, with a plan to keep your listings live.</SectionTitle>
                <p className="mt-5 max-w-2xl text-lg text-white/70">
                    We bring in your contacts, listings, photos and history, and you review the report before anything goes live.
                </p>
                <ol className="mt-12 grid border-t border-white/20 md:grid-cols-3">
                    {STEPS.map(([title, text], i) => (
                        <li key={title} className="pt-7 pr-8">
                            <span className="font-display text-6xl leading-none font-extrabold text-[#5fb391]" aria-hidden="true">
                                {i + 1}
                            </span>
                            <h3 className="font-display mt-4 text-xl font-bold">{title}</h3>
                            <p className="mt-2 max-w-[32ch] text-white/70">{text}</p>
                        </li>
                    ))}
                </ol>
                <p className="mt-12 flex flex-wrap items-center gap-3 text-white/65">
                    Moving from
                    {['Mantis', 'Rex', 'VaultRE', 'AgentBox', 'MRI Eagle', 'a spreadsheet'].map((s) => (
                        <span key={s} className="rounded-full border border-white/25 px-4 py-1.5 text-white">
                            {s}
                        </span>
                    ))}
                </p>
                <Link href="/move" className="text-brand-ink mt-10 inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold">
                    Switch to {name}
                </Link>
            </div>
        </section>
    );
}

export interface FoundingOffer {
    places: number;
    taken: number;
    months: number;
}

/** The founding-agency offer (Sprint 52.2): shown only while HQ has it switched on and places are left. */
export function Founding({ offer }: { offer: FoundingOffer }) {
    const left = Math.max(0, offer.places - offer.taken);

    return (
        <section aria-labelledby="founding-title" className="border-brand-line border-y bg-white py-14">
            <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-8 px-4 sm:px-6 md:flex-row md:items-center">
                <div>
                    <h2 id="founding-title" className="font-display text-3xl font-bold tracking-tight">
                        Founding agencies: {offer.places} places
                    </h2>
                    <p className="text-brand-muted mt-2 max-w-2xl">
                        The first {offer.places} agencies keep their launch price for {offer.months} months, get a named contact at SoldSolo, and help
                        decide what we build next.
                    </p>
                    <div className="mt-4 flex gap-1.5" role="img" aria-label={`${offer.taken} of ${offer.places} places taken, ${left} left`}>
                        {Array.from({ length: offer.places }, (_, i) => (
                            <i key={i} className={cn('border-brand-green size-6 rounded-md border-2', i < offer.taken && 'bg-brand-green')} />
                        ))}
                    </div>
                </div>
                <Link
                    href="/agencies/join"
                    className="bg-brand-ink inline-flex min-h-12 shrink-0 items-center rounded-full px-6 font-semibold text-white"
                >
                    Claim a founding place
                </Link>
            </div>
        </section>
    );
}

/** The closing call to action; pages can give their own heading, line and note (Sprint 65.2). */
export function FinalCta({
    name,
    trialDays,
    title = 'Your agency. Your way. Live within 3 days.',
    text,
    note = 'No setup fee. No lock-in contract.',
}: {
    name: string;
    trialDays: number;
    title?: string;
    text?: string;
    note?: string;
}) {
    return (
        <section aria-labelledby="final-title" className="bg-brand-green py-20 text-white sm:py-24">
            <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-10 px-4 sm:px-6 lg:flex-row lg:items-end">
                <div>
                    <SectionTitle id="final-title" className="max-w-[16ch]">
                        {title}
                    </SectionTitle>
                    <p className="mt-4 text-lg text-white/80">
                        {text ??
                            `Choose your website design, bring your team and start listing. Try ${name} free for ${trialDays} days, and we’ll move your data across at no cost.`}
                    </p>
                </div>
                <div className="flex flex-wrap gap-3">
                    <Link
                        href="/agencies/join"
                        className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold whitespace-nowrap"
                    >
                        Start my free trial
                    </Link>
                    <DemoLink className="inline-flex min-h-12 items-center rounded-full border border-white/55 px-6 font-semibold whitespace-nowrap">
                        Book a free demo
                    </DemoLink>
                    <p className="w-full text-sm text-white/70">{note}</p>
                </div>
            </div>
        </section>
    );
}

export function PortalsStrip() {
    return (
        <div className="border-brand-line border-b bg-white">
            <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-8 gap-y-3 px-4 py-6 text-sm sm:px-6">
                <span className="text-brand-muted">Your listings go live on</span>
                {['realestate.com.au', 'Domain', 'socialrealestate.ai'].map((p) => (
                    <b key={p} className="font-display text-xl tracking-tight">
                        {p}
                    </b>
                ))}
                <span className="bg-brand-line hidden h-8 w-px sm:block" aria-hidden="true" />
                <span className="text-brand-muted">Data kept in Sydney</span>
                <span className="text-brand-muted">State sale forms built in</span>
            </div>
        </div>
    );
}
