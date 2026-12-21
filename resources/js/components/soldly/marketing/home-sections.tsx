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
import { type ComponentType, useId, useState } from 'react';

import { DemoLink } from '@/components/soldly/marketing/demo-link';
import { formatCents } from '@/lib/money';
import { quote, type TierPricing } from '@/lib/plan-pricing';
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
export function platformModules(name: string): { key: string; icon: ComponentType<{ className?: string }>; title: string; text: string }[] {
    return [
        {
            key: 'packages',
            icon: BadgeDollarSign,
            title: 'Private-sale packages',
            text: 'Your own fixed-fee packages, paid to your Stripe account, with the jobs your agent does on each.',
        },
        {
            key: 'listings',
            icon: MonitorSmartphone,
            title: 'Listings and portals',
            text: 'AI listing studio, photo checks, and realestate.com.au, Domain and socialrealestate.ai in one click.',
        },
        {
            key: 'buyers',
            icon: UserCheck,
            title: 'Buyers, inspections and offers',
            text: 'Open homes, private times, check-ins, scored buyers and online offers on one board.',
        },
        {
            key: 'pipeline',
            icon: Columns3,
            title: 'Pipeline and CRM',
            text: 'Every seller from first call to sold, appraisals, proposals and who to call today.',
        },
        { key: 'websites', icon: Globe, title: 'Websites', text: '10 agency designs, a website for every agent, and listing pages in your brand.' },
        {
            key: 'marketing',
            icon: Megaphone,
            title: 'Marketing',
            text: 'Social posts, listing videos, brochures and campaigns, all in your brand kit.',
        },
        {
            key: 'ai',
            icon: Sparkles,
            title: `Ask ${name}`,
            text: 'An AI assistant on every page and on your website, that acts only when you say so.',
        },
        {
            key: 'team',
            icon: Users,
            title: 'Team, plans and reports',
            text: 'Offices, roles, lead routing, a plan per agent, vendor reports and agent activity.',
        },
        {
            key: 'move',
            icon: ArrowRightToLine,
            title: 'Move in free',
            text: 'Your data from Mantis, Rex, VaultRE, AgentBox or MRI Eagle, checked before it goes live.',
        },
    ];
}

export function PlatformMap({ name }: { name: string }) {
    return (
        <section aria-labelledby="platform-title" className="py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="platform-title">One platform for every part of your agency.</SectionTitle>
                <Lead>{`Most agencies run private sales, listings, buyers, websites and marketing on separate tools. ${name} is one system with one record of every buyer and seller.`}</Lead>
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
                                See {m.key === 'ai' ? m.title : m.title.charAt(0).toLowerCase() + m.title.slice(1)}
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
                    <SectionTitle id="demo-title">See it with your agency in mind.</SectionTitle>
                    <p className="mt-5 max-w-xl text-lg text-white/80">
                        Book a 20-minute live demo with our team. Pick a time that suits you and we’ll walk you through {name} on a video call.
                    </p>
                    <ul className="mt-5 space-y-2 text-white/90">
                        {[
                            'Your website in the design you like, with your agency’s name',
                            'Private-sale packages and what they could earn you',
                            'How we move your data in, and what stays live while you switch',
                            'Your questions answered, and your trial set up if you’re ready',
                        ].map((t) => (
                            <li key={t} className="flex gap-3">
                                <span aria-hidden="true" className="border-brand-gold mt-1.5 h-3 w-1.5 shrink-0 rotate-45 border-r-2 border-b-2" />
                                {t}
                            </li>
                        ))}
                    </ul>
                    <div className="mt-7 flex flex-wrap items-center gap-4">
                        <DemoLink className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold">
                            Schedule a live demo
                        </DemoLink>
                        <span className="text-sm text-white/70">Free, no obligation.</span>
                    </div>
                </div>
                <div className="relative">
                    <span className="bg-brand-gold text-brand-ink absolute -top-4 -left-4 z-10 rounded-full px-4 py-1.5 text-sm font-bold">
                        Live demo
                    </span>
                    <img
                        src="/images/marketing/app-dashboard.jpg"
                        alt="The agency dashboard you’ll see in the demo"
                        loading="lazy"
                        className="rounded-xl shadow-[0_40px_80px_-30px_rgba(0,0,0,.6)]"
                    />
                </div>
            </div>
        </section>
    );
}

const pains: [string, string, string][] = [
    [
        'The owner liked us, then listed on a DIY site to save the commission.',
        'Offer your own fixed-fee package.',
        'The owner stays with your agency, you’re paid upfront, and your agent can still help when they need it.',
    ],
    [
        'My team logs into five systems and none of them talk to each other.',
        'One login for the whole agency.',
        'Website, CRM, portals, private sale and AI, with one record of every buyer and seller.',
    ],
    [
        'Our website looks older than the homes we sell.',
        'Pick one of 10 designs.',
        'Your site, every agent’s site and every listing page change together, in your colours.',
    ],
    [
        'Switching software would cost us a month of listings.',
        'We move you in free.',
        'Your data comes across checked, and your portal listings stay live while you switch.',
    ],
];

export function Pains({ name }: { name: string }) {
    return (
        <section aria-labelledby="pains-title" className="py-20 sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="pains-title">Sound familiar?</SectionTitle>
                <Lead>{`What principals tell us is costing them listings, and what changes with ${name}.`}</Lead>
                <dl className="border-brand-ink mt-12 border-t-2">
                    {pains.map(([pain, fix, text]) => (
                        <div key={pain} className="border-brand-line grid gap-3 border-b py-8 md:grid-cols-[1.05fr_.95fr] md:gap-16">
                            <dt className="font-display text-2xl leading-tight font-semibold tracking-tight sm:text-3xl">“{pain}”</dt>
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

interface CalculatorPlan extends TierPricing {
    slug: string;
    name: string;
    price_on_application?: boolean;
}

/**
 * "A new income line" (Sprint 52.2): package income less the plan, with the plan's real price from Admin → Pricing.
 * The seller count and package price are the visitor's own guesses; nothing here is a promise.
 */
export function IncomeCalculator({ name, plans }: { name: string; plans: CalculatorPlan[] }) {
    const priced = plans.filter((p) => !p.price_on_application);
    const [plan, setPlan] = useState(priced[0]?.slug ?? '');
    const [sellers, setSellers] = useState(6);
    const [price, setPrice] = useState(1495);
    const [agents, setAgents] = useState(5);
    const ids = useId();
    const chosen = priced.find((p) => p.slug === plan) ?? priced[0];
    const planCents = chosen ? quote(chosen, 'month', agents, false).subtotal_cents : 0;
    const incomeCents = sellers * price * 100;
    const left = incomeCents - planCents;
    const field = 'border-brand-line flex flex-col gap-2 border-b py-4';

    return (
        <section aria-labelledby="income-title" className="bg-white py-20 sm:py-28">
            <div className="mx-auto grid max-w-6xl items-center gap-14 px-4 sm:px-6 lg:grid-cols-2">
                <div>
                    <SectionTitle id="income-title">A new income line, not a cut to your commission.</SectionTitle>
                    <Lead>
                        Owners who were going to sell on a DIY site now buy a package from you. You set the prices, Stripe pays your account, and
                        every seller is a relationship your agents own.
                    </Lead>
                    <div className="mt-8 space-y-5">
                        <p className="border-brand-green border-l-[3px] pl-5">
                            <b className="block">Your prices, your brand.</b>
                            Sell a basic listing, a package with photos, or a full service where your agent runs the inspections.
                        </p>
                        <p className="border-brand-green border-l-[3px] pl-5">
                            <b className="block">Every buyer comes to your team.</b>
                            Enquiries, buyer matches and offers land in your CRM, ready for the next listing.
                        </p>
                    </div>
                </div>
                {chosen && (
                    <form
                        className="border-brand-line bg-brand-cream rounded-2xl border p-6 sm:p-8"
                        aria-label="Work out your private-sale income"
                        onSubmit={(e) => e.preventDefault()}
                    >
                        <div className={field}>
                            <label htmlFor={`${ids}-plan`} className="font-medium">
                                Your {name} plan
                            </label>
                            <select
                                id={`${ids}-plan`}
                                value={plan}
                                onChange={(e) => setPlan(e.target.value)}
                                className="border-brand-line min-h-11 rounded-lg border bg-white px-3"
                            >
                                {priced.map((p) => (
                                    <option key={p.slug} value={p.slug}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {(
                            [
                                ['agents', 'Agents in your team', agents, setAgents, 1, 30, 1, String(agents)],
                                ['sellers', 'Private-sale sellers a month', sellers, setSellers, 1, 30, 1, String(sellers)],
                                ['price', 'Your package price', price, setPrice, 300, 5000, 5, formatCents(price * 100)],
                            ] as const
                        ).map(([key, label, value, set, min, max, step, shown]) => (
                            <div key={key} className={field}>
                                <div className="flex items-baseline justify-between gap-3">
                                    <label htmlFor={`${ids}-${key}`} className="font-medium">
                                        {label}
                                    </label>
                                    <output htmlFor={`${ids}-${key}`} className="font-display text-2xl font-semibold">
                                        {shown}
                                    </output>
                                </div>
                                <input
                                    id={`${ids}-${key}`}
                                    type="range"
                                    min={min}
                                    max={max}
                                    step={step}
                                    value={value}
                                    onChange={(e) => set(Number(e.target.value))}
                                    className="accent-brand-green w-full"
                                />
                            </div>
                        ))}
                        <div className="flex items-baseline justify-between py-4">
                            <span>Package income a month</span>
                            <span className="font-display text-2xl font-semibold">{formatCents(incomeCents)}</span>
                        </div>
                        <div className="border-brand-line flex items-baseline justify-between border-b pb-4">
                            <span>Your {name} plan a month</span>
                            <span className="font-display text-2xl font-semibold">−{formatCents(planCents)}</span>
                        </div>
                        <div className="flex items-baseline justify-between pt-5" aria-live="polite">
                            <span className="font-medium">Left for your agency</span>
                            <span className="font-display text-brand-green text-5xl font-extrabold tracking-tight">{formatCents(left)}</span>
                        </div>
                        <p className="text-brand-muted mt-3 text-sm">
                            An example with your own numbers. Plan prices are before GST and come from our price list. You choose your own package
                            prices.
                        </p>
                    </form>
                )}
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
        group: 'Payments',
        line: 'Paid to your agency',
        items: [
            ['Stripe', 'Packages paid to your account'],
            ['Property.Credit', 'Vendors pay at settlement'],
            ['CampaignAgent', 'Vendors pay at settlement'],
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
                <Lead>{`${name} connects to the portals, payment services and systems Australian agencies already rely on.`}</Lead>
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
                <SectionTitle id="designs-title">10 designs. Live the moment you sign up.</SectionTitle>
                <Lead>
                    Every design comes with real photography and your agency’s details filled in. Your agents’ sites and every listing page follow it.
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
    ['Sign up in four steps', 'Your fees, your web address, your design and your team. About ten minutes.'],
    ['We move your data free', 'From your current system, checked record by record. Nothing is lost.'],
    ['Go live', 'Your portal listings keep running while you move, so buyers never see a gap.'],
];

export function SwitchSteps({ name }: { name: string }) {
    return (
        <section aria-labelledby="switch-title" className="bg-brand-ink py-20 text-white sm:py-28">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <SectionTitle id="switch-title">Switch in a day. Your listings stay live.</SectionTitle>
                <p className="mt-5 max-w-2xl text-lg text-white/70">
                    We bring in your contacts, listings, photos and history, and check every record before anything goes live.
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

export function FinalCta({ trialDays }: { trialDays: number }) {
    return (
        <section aria-labelledby="final-title" className="bg-brand-green py-20 text-white sm:py-24">
            <div className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-10 px-4 sm:px-6 lg:flex-row lg:items-end">
                <div>
                    <SectionTitle id="final-title" className="max-w-[16ch]">
                        Open your private-sale business this week.
                    </SectionTitle>
                    <p className="mt-4 text-lg text-white/80">
                        Pick a design, set your prices and go live. {trialDays} days free, and we’ll move your data in for free.
                    </p>
                </div>
                <div className="flex flex-wrap gap-3">
                    <Link
                        href="/agencies/join"
                        className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold whitespace-nowrap"
                    >
                        Start your free trial
                    </Link>
                    <DemoLink className="inline-flex min-h-12 items-center rounded-full border border-white/55 px-6 font-semibold whitespace-nowrap">
                        Schedule a live demo
                    </DemoLink>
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
