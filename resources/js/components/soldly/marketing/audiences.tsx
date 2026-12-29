import { Link } from '@inertiajs/react';
import { Building2, Check, Home, UserRound } from 'lucide-react';
import { useId, useState } from 'react';

import { formatCents, formatPrice } from '@/lib/money';
import { quote, type TierPricing } from '@/lib/plan-pricing';
import { cn } from '@/lib/utils';

/**
 * The three kinds of people the main site serves (Sprint 69.1, owner 29 Dec 2026): agencies and solo agents use the
 * software; private sellers sell with the platform itself. They never compete: agency and agent plans have no
 * private-sale packages, and assisted sellers are passed to verified local agencies as paid leads.
 */
export type Audience = 'agencies' | 'agents' | 'sellers';

export const AUDIENCES: { key: Audience; label: string; why: string; pricing: string }[] = [
    { key: 'agencies', label: 'Agencies', why: '/features', pricing: '/pricing' },
    { key: 'agents', label: 'Solo agents', why: '/features/solo-agents', pricing: '/pricing?for=agents' },
    { key: 'sellers', label: 'Private sellers', why: '/features/private-sellers', pricing: '/pricing?for=sellers' },
];

/** Tabs across the top of Why us and Pricing, so each audience lands on its own version of the page. */
export function AudienceTabs({
    current,
    page,
    tone = 'light',
    sellersOpen = true,
}: {
    current: Audience;
    page: 'why' | 'pricing';
    tone?: 'light' | 'dark';
    /** Private sellers show only while Soldly sells to them. */
    sellersOpen?: boolean;
}) {
    return (
        <nav
            aria-label={page === 'why' ? 'Why us, by who you are' : 'Prices, by who you are'}
            className="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 text-sm font-semibold sm:mx-0 sm:px-0"
        >
            {AUDIENCES.filter((a) => sellersOpen || a.key !== 'sellers').map((a) => {
                const active = a.key === current;
                const look = cn(
                    'inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 sm:px-5',
                    tone === 'dark'
                        ? active
                            ? 'text-brand-ink border-white bg-white'
                            : 'border-white/30 text-white hover:border-white'
                        : active
                          ? 'border-brand-ink bg-brand-ink text-white'
                          : 'border-brand-line hover:border-brand-ink bg-white',
                );
                // The page they are on is marked, not linked; the others are links.
                return active ? (
                    <span key={a.key} aria-current="page" className={look}>
                        {a.label}
                    </span>
                ) : (
                    <Link key={a.key} href={page === 'why' ? a.why : a.pricing} preserveScroll={page === 'pricing'} className={look}>
                        {a.label}
                    </Link>
                );
            })}
        </nav>
    );
}

type AgencyPlanLite = TierPricing & {
    name: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    price_on_application?: boolean;
};

/** The agency's monthly total before GST, from the same quote the pricing calculator uses. */
export function agencyMonthly(plan: AgencyPlanLite, agents: number): number {
    return quote(plan, 'month', agents, false).subtotal_cents;
}

const COMMISSION = 0.02; // the example commission rate the seller sees; shown on screen

/**
 * "What would you like to do?" (Sprint 69.1, point 5 of the owner's notes): the first step of the visitor's journey.
 * Each choice answers with something useful straight away (a saving, a price, a preview of their own website) and
 * asks for no contact details; the next step is the page made for them.
 */
export function AudienceJourney({
    name,
    agencyPlan,
    soloFromCents,
    sellerFromCents,
    siteBase,
    sellersOpen = true,
}: {
    name: string;
    agencyPlan: AgencyPlanLite | null;
    soloFromCents: number;
    sellerFromCents: number | null;
    siteBase: string;
    sellersOpen?: boolean;
}) {
    const [choice, setChoice] = useState<Audience>('agencies');
    const panelId = useId();
    const all: { key: Audience; icon: typeof Home; title: string; text: string }[] = [
        { key: 'agencies', icon: Building2, title: 'I run an agency', text: 'Team, CRM, websites and portals in one login.' },
        { key: 'agents', icon: UserRound, title: 'I’m an agent on my own', text: 'Your own name, your own website and listings.' },
        { key: 'sellers', icon: Home, title: 'I’m selling my home', text: 'Sell it yourself, or with a local agent’s help.' },
    ];
    const options = all.filter((o) => sellersOpen || o.key !== 'sellers');

    return (
        <section aria-labelledby="journey-title" className="bg-brand-cream py-16 sm:py-20">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
                <h2 id="journey-title" className="font-display max-w-[22ch] text-4xl leading-[1.04] font-bold tracking-tight sm:text-5xl">
                    One platform. Built for how you work.
                </h2>
                <p className="text-brand-muted mt-4 max-w-2xl text-lg">Tell us who you are and see what {name} does for you, in seconds.</p>

                <div
                    role="radiogroup"
                    aria-label="Who are you?"
                    className={cn('mt-8 grid gap-3', options.length === 3 ? 'md:grid-cols-3' : 'md:grid-cols-2')}
                >
                    {options.map((o) => {
                        const on = o.key === choice;
                        return (
                            <button
                                key={o.key}
                                type="button"
                                role="radio"
                                aria-checked={on}
                                aria-controls={panelId}
                                onClick={() => setChoice(o.key)}
                                className={cn(
                                    'flex min-h-24 items-start gap-4 rounded-2xl border-2 p-5 text-left transition-colors',
                                    on
                                        ? 'border-brand-ink bg-white shadow-[0_6px_0_var(--color-brand-ink)]'
                                        : 'border-transparent bg-white/70 hover:bg-white',
                                )}
                            >
                                <span
                                    className={cn(
                                        'grid size-11 shrink-0 place-items-center rounded-xl',
                                        on ? 'bg-brand-ink text-white' : 'bg-brand-mint text-brand-green',
                                    )}
                                >
                                    <o.icon className="size-5" aria-hidden="true" />
                                </span>
                                <span>
                                    <span className="block text-lg font-bold">{o.title}</span>
                                    <span className="text-brand-muted block">{o.text}</span>
                                </span>
                            </button>
                        );
                    })}
                </div>

                <div id={panelId} aria-live="polite" className="bg-brand-ink mt-4 rounded-3xl p-6 text-white sm:p-10">
                    {choice === 'agencies' && <AgencyAnswer name={name} plan={agencyPlan} />}
                    {choice === 'agents' && <AgentAnswer fromCents={soloFromCents} siteBase={siteBase} />}
                    {choice === 'sellers' && <SellerAnswer name={name} fromCents={sellerFromCents} />}
                </div>
            </div>
        </section>
    );
}

function Points({ items }: { items: string[] }) {
    return (
        <ul className="mt-6 space-y-2">
            {items.map((i) => (
                <li key={i} className="flex gap-2">
                    <Check className="text-brand-gold mt-1 size-4 shrink-0" aria-hidden="true" />
                    <span>{i}</span>
                </li>
            ))}
        </ul>
    );
}

function Actions({ primary, secondary }: { primary: { href: string; label: string }; secondary: { href: string; label: string } }) {
    return (
        <div className="mt-8 flex flex-wrap gap-3">
            <Link href={primary.href} className="bg-brand-gold text-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                {primary.label}
            </Link>
            <Link href={secondary.href} className="inline-flex min-h-12 items-center rounded-full border border-white/40 px-6 font-semibold">
                {secondary.label}
            </Link>
        </div>
    );
}

function AgencyAnswer({ name, plan }: { name: string; plan: AgencyPlanLite | null }) {
    const [agents, setAgents] = useState(3);
    const priced = plan && !plan.price_on_application ? plan : null;
    const monthly = priced ? agencyMonthly(priced, agents) : null;

    return (
        <div className="grid gap-10 lg:grid-cols-2">
            <div>
                <p className="text-brand-gold font-semibold">For agencies</p>
                <h3 className="font-display mt-2 text-3xl font-bold tracking-tight">Run your whole agency from one login.</h3>
                <Points
                    items={[
                        'Agency and agent websites, ready in days',
                        'Contacts, pipeline and a daily call list for every agent',
                        'One click to your own realestate.com.au and Domain accounts',
                        'We move your listings and contacts across for free',
                    ]}
                />
                <Actions
                    primary={{ href: '/agencies/join', label: 'Start my free trial' }}
                    secondary={{ href: '/features', label: `Why agencies choose ${name}` }}
                />
            </div>
            {monthly !== null && (
                <div className="rounded-2xl bg-white/10 p-6">
                    <label htmlFor="journey-agents" className="font-semibold">
                        How many agents?
                    </label>
                    <div className="mt-3 flex items-center gap-4">
                        <input
                            id="journey-agents"
                            type="range"
                            min={1}
                            max={20}
                            value={agents}
                            onChange={(e) => setAgents(Number(e.target.value))}
                            className="accent-brand-gold w-full"
                        />
                        <span className="w-10 text-right text-2xl font-bold">{agents}</span>
                    </div>
                    <p className="mt-6 text-white/70">Your price on the {priced?.name} plan</p>
                    <p className="font-display text-5xl font-extrabold tracking-tight">{formatCents(monthly)}</p>
                    <p className="text-white/70">a month for the whole agency, before GST. No setup fee, no lock-in.</p>
                </div>
            )}
        </div>
    );
}

function AgentAnswer({ fromCents, siteBase }: { fromCents: number; siteBase: string }) {
    const [agentName, setAgentName] = useState('Alex Morgan');
    const slug =
        agentName
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/(^-|-$)/g, '') || 'your-name';

    return (
        <div className="grid gap-10 lg:grid-cols-2">
            <div>
                <p className="text-brand-gold font-semibold">For licensed agents working on their own</p>
                <h3 className="font-display mt-2 text-3xl font-bold tracking-tight">Your name. Your brand. Your listings.</h3>
                <Points
                    items={[
                        'Your own website, live within 3 days',
                        'Contacts, pipeline and follow-ups in one place',
                        'Publish to your own realestate.com.au and Domain accounts',
                        `Plans from ${formatCents(fromCents)} a month, before GST`,
                    ]}
                />
                <Actions
                    primary={{ href: '/pricing?for=agents', label: 'See solo agent plans' }}
                    secondary={{ href: '/features/solo-agents', label: 'How it works for solo agents' }}
                />
            </div>
            <div className="rounded-2xl bg-white/10 p-6">
                <label htmlFor="journey-name" className="font-semibold">
                    Your name
                </label>
                <input
                    id="journey-name"
                    value={agentName}
                    onChange={(e) => setAgentName(e.target.value.slice(0, 40))}
                    className="text-brand-ink mt-2 min-h-12 w-full rounded-xl bg-white px-4"
                />
                <div className="text-brand-ink mt-5 overflow-hidden rounded-xl bg-white">
                    <p className="bg-brand-mint truncate px-4 py-2 text-xs">
                        {slug}.{siteBase}
                    </p>
                    <div className="p-5">
                        <p className="font-display text-2xl font-bold">{agentName || 'Your name'}</p>
                        <p className="text-brand-muted text-sm">Licensed real estate agent</p>
                        <div className="mt-4 grid grid-cols-3 gap-2" aria-hidden="true">
                            {[
                                '/images/site-templates/coastal-hero.jpg',
                                '/images/site-templates/modern-room.jpg',
                                '/images/site-templates/classic-room.jpg',
                            ].map((src) => (
                                <img key={src} src={src} alt="" className="aspect-[4/3] w-full rounded-md object-cover" />
                            ))}
                        </div>
                        <p className="bg-brand-ink mt-4 inline-block rounded-full px-4 py-2 text-sm font-semibold text-white">Book an appraisal</p>
                    </div>
                </div>
                <p className="mt-2 text-sm text-white/60">A preview of your website. You choose the design and add your own photos.</p>
            </div>
        </div>
    );
}

function SellerAnswer({ name, fromCents }: { name: string; fromCents: number | null }) {
    const [price, setPrice] = useState(900000);
    const commission = Math.round(price * COMMISSION);
    const saving = fromCents === null ? null : commission - fromCents / 100;

    return (
        <div className="grid gap-10 lg:grid-cols-2">
            <div>
                <p className="text-brand-gold font-semibold">For home owners</p>
                <h3 className="font-display mt-2 text-3xl font-bold tracking-tight">Sell it yourself. Get help when you want it.</h3>
                <Points
                    items={[
                        'One fixed price instead of commission',
                        'Your listing on the major portals',
                        'Enquiries, inspections and offers in one place',
                        `Want help? A verified local agent on ${name} will contact you`,
                    ]}
                />
                <Actions
                    primary={{ href: '/pricing?for=sellers', label: 'See packages and prices' }}
                    secondary={{ href: '/features/private-sellers', label: 'How selling privately works' }}
                />
            </div>
            <div className="rounded-2xl bg-white/10 p-6">
                <label htmlFor="journey-price" className="font-semibold">
                    What do you think your home is worth?
                </label>
                <p className="font-display mt-2 text-3xl font-bold">{formatCents(price * 100)}</p>
                <input
                    id="journey-price"
                    type="range"
                    min={300000}
                    max={3000000}
                    step={25000}
                    value={price}
                    onChange={(e) => setPrice(Number(e.target.value))}
                    className="accent-brand-gold mt-3 w-full"
                />
                <p className="mt-6 text-white/70">A {COMMISSION * 100}% agent commission would be</p>
                <p className="text-2xl font-bold">{formatCents(commission * 100)}</p>
                {saving !== null && saving > 0 && (
                    <>
                        <p className="mt-4 text-white/70">Selling privately from {formatPrice(fromCents ?? 0)} (GST included), you could keep</p>
                        <p className="font-display text-brand-gold text-5xl font-extrabold tracking-tight">{formatCents(saving * 100)}</p>
                    </>
                )}
                <p className="mt-3 text-sm text-white/60">An example only. Commission rates vary; portal and other costs depend on the package.</p>
            </div>
        </div>
    );
}
