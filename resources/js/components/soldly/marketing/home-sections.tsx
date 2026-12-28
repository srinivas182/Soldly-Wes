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
export function platformModules(
    name: string,
): { key: string; icon: ComponentType<{ className?: string }>; title: string; text: string; link: string }[] {
    return [
        {
            key: 'packages',
            icon: BadgeDollarSign,
            title: 'Sales packages for every seller',
            text: 'Offer private, agent-assisted or full-service sales under your brand. Set your fees and what your agent does in each.',
            link: 'See sales packages',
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
                <SectionTitle id="platform-title">One platform for every way your sellers want to sell.</SectionTitle>
                <Lead>
                    From a private sale with a little help to a full-service campaign, run it all in one place. One login, one record of every buyer
                    and seller, and no more juggling separate tools.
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
                            'Explore packages for every type of seller, and what you could earn from each',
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
        'Give every seller an option.',
        'Offer private, agent-assisted or full-service sales under your brand. The seller gets the service they want, and you keep the client.',
    ],
    [
        'We use five systems, and none of them talk to each other.',
        'Run it all from one login.',
        'Your website, CRM, portals, sales packages and AI assistant work together, with one record of every buyer and seller.',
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
        `Get your website, listings, CRM and sales packages from day one with ${name}, without piecing together separate tools.`,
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
    const [sellers, setSellers] = useState(2);
    const [price, setPrice] = useState(1495);
    const [agents, setAgents] = useState(2);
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
                    <SectionTitle id="income-title">Stop competing on commission. Start winning more sellers.</SectionTitle>
                    <Lead>
                        When the only offer is full commission, some sellers walk away and you earn nothing. Give them a choice of services at prices
                        you set, and turn the listings you would have lost into income for your agency.
                    </Lead>
                    <div className="mt-8 space-y-5">
                        {[
                            [
                                'A package for every seller.',
                                'Offer a basic listing, a package with photos, or full service with your agent running the inspections.',
                            ],
                            ['Your brand, your prices.', 'You decide what’s included and what it costs. Payments go to your Stripe account.'],
                            [
                                'Every sale builds your next one.',
                                'Enquiries, buyer matches and offers land in your CRM, ready for your next listing.',
                            ],
                        ].map(([t, b]) => (
                            <p key={t} className="border-brand-green border-l-[3px] pl-5">
                                <b className="block">{t}</b>
                                {b}
                            </p>
                        ))}
                    </div>
                </div>
                {chosen && (
                    <form
                        className="border-brand-line bg-brand-cream rounded-2xl border p-6 sm:p-8"
                        aria-labelledby={`${ids}-calc-title`}
                        onSubmit={(e) => e.preventDefault()}
                    >
                        <h3 id={`${ids}-calc-title`} className="font-display text-2xl font-bold tracking-tight">
                            What could those lost listings be worth?
                        </h3>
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
                                ['sellers', 'Extra sellers you could win each month', sellers, setSellers, 1, 30, 1, String(sellers)],
                                ['price', 'Your average package price', price, setPrice, 300, 5000, 5, formatCents(price * 100)],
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
                            <span>Extra package income a month</span>
                            <span className="font-display text-2xl font-semibold">{formatCents(incomeCents)}</span>
                        </div>
                        <div className="border-brand-line flex items-baseline justify-between border-b pb-4">
                            <span>Your {name} plan</span>
                            <span className="font-display text-2xl font-semibold">−{formatCents(planCents)}</span>
                        </div>
                        <div aria-live="polite">
                            <div className="flex items-baseline justify-between gap-3 pt-5">
                                <span className="font-medium">Monthly income after your {name} plan</span>
                                <span className="font-display text-brand-green text-5xl font-extrabold tracking-tight">{formatCents(left)}</span>
                            </div>
                            <p className="text-brand-green mt-1 text-right font-semibold">That’s {formatCents(left * 12)} a year.</p>
                            <div className="border-brand-line mt-4 flex items-baseline justify-between gap-3 border-t pt-4">
                                <span>Income if those sellers go elsewhere</span>
                                <span className="font-display text-2xl font-semibold">{formatCents(0)}</span>
                            </div>
                        </div>
                        <p className="text-brand-muted mt-3 text-sm">
                            Example only, not a guarantee of income. Based on the numbers you enter, before Stripe fees, portal and marketing costs,
                            agent payments and tax. Package prices include GST. {name} plan prices exclude GST.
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
                            `Choose your website design, set your packages and start saying yes to every seller. Try ${name} free for ${trialDays} days, and we’ll move your data across at no cost.`}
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
