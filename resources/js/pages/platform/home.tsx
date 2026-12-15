import { SrePartnerBadge } from '@/components/soldly/sre-partner-badge';
import { Link, usePage } from '@inertiajs/react';
import { Check, MapPin, X } from 'lucide-react';

import { type FaqItem, FaqList } from '@/components/soldly/faq';
import { Rich } from '@/components/soldly/listed-on';
import { BookCallLink, PackageCards, type SellerPackageData } from '@/components/soldly/price-cards';
import { AreaHighlights, RecentlyAdded, type ShowcaseAreas } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents } from '@/lib/money';
import { gstSentence, plusGst, priceUnit } from '@/lib/plan-pricing';

export interface AgencyPlan {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    trial_days: number;
    max_offices: number | null;
    max_members: number | null;
    features: string[];
    highlighted: boolean;
    price_on_application?: boolean;
    book_url?: string | null;
    ai_credits?: number;
}

interface PlatformHomeProps {
    plans: AgencyPlan[];
    faqs: FaqItem[];
    srePercent?: number;
    areas?: ShowcaseAreas;
    featureCount?: number;
    recent?: { id: number; title: string; body: string; date: string | null }[];
    packages?: SellerPackageData[];
    houseUrl?: string;
    trialDays?: number;
    fromCents?: number | null;
}

/** Why choose SoldSolo, in four points (Sprint 36.2). */
const why: { title: string; body: string }[] = [
    {
        title: 'Auto-publish to socialrealestate.ai',
        body: 'Every listing goes to socialrealestate.ai automatically, plus realestate.com.au and Domain. Site, CRM, agent websites and AI on one login.',
    },
    {
        title: 'Win the sellers who won’t pay commission',
        body: 'Offer private-sale packages under your own brand. Sellers pay you, and you still meet every one of them.',
    },
    { title: 'Move in free', body: 'Bring your contacts, listings and history from any system. We check every record before anything goes live.' },
    { title: 'Prices on the page', body: 'No demo needed to see what it costs. A free trial and no lock-in.' },
];

/** [feature, typical private-sale software, SoldSolo]; true and false show a tick or a cross. */
const comparison: [string, string | boolean, string | boolean][] = [
    ['Branded seller sign-up and your own prices', true, true],
    ['Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain', 'On a schedule', 'In real time, with live status'],
    ['Free price estimate for owners before they pay', false, true],
    ['Matched buyers shown to sellers', false, true],
    ['Seller dashboard with clear next steps', 'Basic', true],
    ['Partners can pull your listings or get changes instantly', 'Limited', true],
    ['Move in free from any system, checked before it goes live', 'A paid project', true],
    ['CRM, agent websites and AI in the same system', 'Separate products', true],
    ['Prices shown on the website', 'Book a demo', true],
];

function Cell({ value }: { value: string | boolean }) {
    if (value === true) {
        return (
            <span className="text-brand-green inline-flex items-center gap-1 font-semibold">
                <Check className="size-4" aria-hidden="true" />
                Yes
            </span>
        );
    }
    if (value === false) {
        return (
            <span className="text-brand-muted inline-flex items-center gap-1">
                <X className="size-4" aria-hidden="true" />
                No
            </span>
        );
    }

    return <span>{value}</span>;
}

/** SoldSolo for agencies: landing page on the platform domain (mockup 08). */
export default function PlatformHome({
    plans,
    faqs,
    srePercent = 0,
    areas = {},
    featureCount = 0,
    recent = [],
    packages = [],
    houseUrl = '',
    trialDays = 14,
    fromCents = null,
}: PlatformHomeProps) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0; // plan prices are before GST (Sprint 38.4)

    return (
        <PlatformLayout
            audience="agents"
            title="Private-sale software for Australian agencies"
            description={`Private-sale and agency software for Australia: your branded site, packages paid to you, socialrealestate.ai, realestate.com.au and Domain, CRM, agent websites and AI, in one place.${fromCents ? ` Plans from ${formatCents(fromCents)} a month.` : ''}`}
        >
            <section className="mx-auto grid max-w-6xl items-center gap-12 px-4 pt-6 pb-16 sm:px-6 md:pt-10 lg:grid-cols-[1.05fr_.95fr]">
                <div>
                    <p className="bg-brand-mint text-brand-green inline-block rounded-full px-4 py-1.5 text-sm font-semibold">
                        Private-sale software for Australian agencies
                    </p>
                    <h1 className="mt-5 text-4xl leading-[1.05] font-bold tracking-tight sm:text-5xl lg:text-6xl">
                        Win the sellers who were never going to pay full commission.
                    </h1>
                    <p className="text-brand-muted mt-6 max-w-xl text-lg">
                        Run your own branded private-sale service. Sellers get a free price estimate, an AI-written listing and real buyer matches.
                        You set the prices and keep the fees.
                    </p>
                    <p className="mt-4 max-w-xl text-lg">
                        <strong>Auto-publish to socialrealestate.ai</strong>, plus realestate.com.au and Domain through your own accounts or ours.
                    </p>
                    <SrePartnerBadge className="mt-3" />
                    <div className="mt-7 flex flex-wrap gap-3">
                        <Link
                            href="/agencies/join"
                            className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white"
                        >
                            Start {trialDays}-day free trial
                        </Link>
                        <Link href="/demo" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                            Book a demo
                        </Link>
                    </div>
                    <p className="text-brand-muted mt-4 text-sm">No setup fee · No lock-in contract · Unlimited sellers on every plan</p>
                </div>

                <figure
                    aria-label="Example of an agency's private-sale storefront and back office"
                    className="border-brand-line overflow-hidden rounded-3xl border bg-white shadow-sm"
                >
                    <div className="flex items-center justify-between bg-[#1E3A5F] px-5 py-3.5 text-white">
                        <span className="font-semibold">Northbank Property · Private Sale</span>
                        <span className="rounded bg-black/40 px-2 py-0.5 text-[11px] font-bold tracking-wider uppercase">Example</span>
                    </div>
                    <div className="space-y-4 p-5">
                        <div className="bg-brand-cream text-brand-muted flex items-center gap-2 rounded-xl px-4 py-3 text-sm">
                            <MapPin className="size-4" aria-hidden="true" /> Enter your property address
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div className="bg-tone-green-bg rounded-xl p-4">
                                <p className="text-brand-muted text-sm">Your sellers this month</p>
                                <p className="text-3xl font-bold">18</p>
                            </div>
                            <div className="bg-tone-orange-bg rounded-xl p-4">
                                <p className="text-brand-muted text-sm">Package fees paid to you</p>
                                <p className="text-3xl font-bold">$14,310</p>
                            </div>
                        </div>
                        <ul className="space-y-2 text-sm">
                            <li className="flex justify-between gap-3">
                                <span>
                                    12 Ocean Pde · <strong>socialrealestate.ai</strong>
                                </span>
                                <span className="text-brand-green font-semibold">Live</span>
                            </li>
                            <li className="flex justify-between gap-3">
                                <span>12 Ocean Pde · realestate.com.au</span>
                                <span className="text-brand-green font-semibold">Live</span>
                            </li>
                            <li className="flex justify-between gap-3">
                                <span>12 Ocean Pde · Domain</span>
                                <span className="text-brand-green font-semibold">Live</span>
                            </li>
                            <li className="flex justify-between gap-3">
                                <span>4/9 Bay St · Domain</span>
                                <span className="text-brand-orange text-right font-semibold">Fix: floor plan must be an image</span>
                            </li>
                        </ul>
                    </div>
                </figure>
            </section>

            <section aria-labelledby="why-title" className="bg-white py-16">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="why-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Why SoldSolo
                    </h2>
                    <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {why.map((w) => (
                            <div key={w.title} className="border-brand-line rounded-2xl border p-6">
                                <h3 className="text-lg font-semibold">
                                    <Rich text={w.title} />
                                </h3>
                                <p className="text-brand-muted mt-1.5 leading-relaxed">{w.body}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <section id="features" aria-labelledby="features-title" className="bg-brand-cream scroll-mt-6 py-16">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="features-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Everything in one place
                    </h2>
                    <p className="text-brand-muted mt-3 text-lg">For agencies, agents and private sellers, on the same system.</p>
                    <div className="mt-8 grid gap-6 md:grid-cols-2">
                        {Object.entries(areas).map(([id, area]) => (
                            <AreaHighlights key={id} id={id} area={area} />
                        ))}
                    </div>
                    {featureCount > 0 && (
                        <a
                            href="/features"
                            className="bg-brand-ink mt-8 inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white"
                        >
                            See all {featureCount} features
                        </a>
                    )}
                </div>
            </section>

            <section aria-labelledby="compare-title" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 id="compare-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                    Why agencies choose SoldSolo
                </h2>
                <p className="text-brand-muted mt-3 text-lg">Compared with typical private-sale portal software.</p>
                {/* Phones: one card per feature, ours first (Sprint 38.6); the table from sm up. */}
                <ul className="mt-8 space-y-3 sm:hidden">
                    {comparison.map(([label, typical, soldly]) => (
                        <li key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                            <p className="font-medium">
                                <Rich text={label} />
                            </p>
                            <dl className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                <div className="bg-brand-mint rounded-xl p-3">
                                    <dt className="text-brand-muted text-xs font-semibold tracking-wide uppercase">SoldSolo</dt>
                                    <dd className="mt-1 font-medium">
                                        <Cell value={soldly} />
                                    </dd>
                                </div>
                                <div className="bg-brand-cream rounded-xl p-3">
                                    <dt className="text-brand-muted text-xs font-semibold tracking-wide uppercase">Typical software</dt>
                                    <dd className="mt-1">
                                        <Cell value={typical} />
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    ))}
                </ul>
                <div className="border-brand-line mt-8 hidden overflow-x-auto rounded-2xl border bg-white sm:block">
                    <table className="w-full text-left">
                        <caption className="sr-only">SoldSolo compared with typical private-sale software</caption>
                        <thead className="bg-brand-cream text-brand-muted text-xs tracking-wider uppercase">
                            <tr>
                                <th scope="col" className="px-5 py-3">
                                    Feature
                                </th>
                                <th scope="col" className="px-5 py-3">
                                    Typical private-sale software
                                </th>
                                <th scope="col" className="px-5 py-3">
                                    SoldSolo
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {comparison.map(([label, typical, soldly]) => (
                                <tr key={label} className="border-brand-line border-t">
                                    <th scope="row" className="px-5 py-3.5 font-normal">
                                        <Rich text={label} />
                                    </th>
                                    <td className="px-5 py-3.5">
                                        <Cell value={typical} />
                                    </td>
                                    <td className="px-5 py-3.5">
                                        <Cell value={soldly} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <RecentlyAdded items={recent} />

            <section id="pricing" aria-labelledby="pricing-title" className="bg-brand-ink scroll-mt-6 py-16 text-white">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="pricing-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Plans for agencies and agents
                    </h2>
                    <p className="mt-3 text-lg text-white/75">
                        {gstSentence(gstPercent)} {trialDays}-day free trial, no lock-in. Pay yearly and get 12 months for the price of 10.
                    </p>
                    <div className="text-brand-ink mt-8 grid gap-4 md:grid-cols-3">
                        {plans.map((plan) => (
                            <div
                                key={plan.slug}
                                className={`flex flex-col rounded-3xl bg-white p-7 ${plan.highlighted ? 'ring-brand-green ring-2' : ''}`}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="text-xl font-bold">{plan.name}</h3>
                                    {plan.highlighted && (
                                        <span className="bg-brand-mint text-brand-green rounded-full px-3 py-1 text-xs font-semibold">
                                            Most popular
                                        </span>
                                    )}
                                </div>
                                <p className="text-brand-muted mt-1">{plan.summary}</p>
                                {plan.price_on_application ? (
                                    <p className="mt-5 text-3xl font-extrabold tracking-tight">Price on application</p>
                                ) : (
                                    <>
                                        <p className="mt-5">
                                            <span className="text-4xl font-extrabold tracking-tight">{formatCents(plan.monthly_price_cents)}</span>
                                            <span className="font-semibold">{plusGst(gstPercent)}</span>
                                            <span className="text-brand-muted"> {priceUnit(plan, 'month', formatCents)}</span>
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            or {formatCents(plan.yearly_price_cents)}
                                            {plusGst(gstPercent)} a year
                                        </p>
                                    </>
                                )}
                                {srePercent > 0 && plan.monthly_price_cents > 0 && !plan.price_on_application && (
                                    <p className="text-brand-green mt-1 text-sm font-medium">
                                        {formatCents(Math.round((plan.monthly_price_cents * (100 - srePercent)) / 100))}/month for socialrealestate.ai
                                        members
                                    </p>
                                )}
                                {(plan.ai_credits ?? 0) > 0 && (
                                    <p className="text-brand-green mt-2 text-sm font-semibold">
                                        {(plan.ai_credits ?? 0).toLocaleString('en-AU')} AI credits a month
                                    </p>
                                )}
                                <ul className="mt-5 flex-1 space-y-2">
                                    {plan.features.map((feature) => (
                                        <li key={feature} className="flex gap-2">
                                            <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                            <span>{feature}</span>
                                        </li>
                                    ))}
                                </ul>
                                {plan.price_on_application ? (
                                    <BookCallLink
                                        plan={plan}
                                        className="border-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full border px-5 font-semibold"
                                    />
                                ) : (
                                    <Link
                                        href={`/agencies/join?plan=${plan.slug}`}
                                        aria-label={`Start free trial of ${plan.name}`}
                                        className={`mt-6 inline-flex min-h-11 items-center justify-center rounded-full px-5 font-semibold ${plan.highlighted ? 'bg-brand-ink text-white' : 'border-brand-ink border'}`}
                                    >
                                        Start free trial
                                    </Link>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {packages.length > 0 && (
                <section id="packages" aria-labelledby="packages-title" className="scroll-mt-6 bg-white py-16">
                    <div className="mx-auto max-w-6xl px-4 sm:px-6">
                        <h2 id="packages-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                            Sell it yourself
                        </h2>
                        <p className="text-brand-muted mt-3 text-lg">
                            For private sellers: one fixed price for the property, instead of commission. Agencies on SoldSolo sell their own packages
                            at their own prices.
                        </p>
                        <div className="mt-8">
                            <PackageCards
                                packages={packages}
                                startUrl={`${houseUrl}/estimate`}
                                buyUrl={(p) => (p.price_cents > 0 ? `/packages/buy?package=${encodeURIComponent(p.slug)}` : null)}
                            />
                        </div>
                    </div>
                </section>
            )}

            <section
                id="questions"
                aria-labelledby="questions-title"
                className="mx-auto grid max-w-6xl scroll-mt-6 gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[.8fr_1.2fr]"
            >
                <div>
                    <h2 id="questions-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Questions agencies ask
                    </h2>
                    <p className="text-brand-muted mt-3 text-lg">
                        Short answers. More in the{' '}
                        <Link href="/help" className="text-brand-green underline">
                            help centre
                        </Link>
                        .
                    </p>
                </div>
                <FaqList items={faqs} />
            </section>
        </PlatformLayout>
    );
}
