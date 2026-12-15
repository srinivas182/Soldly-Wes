import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { PackageChannels } from '@/components/soldly/package-channels';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, DollarSign, MapPin, Sparkles } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { type FaqItem, FaqList } from '@/components/soldly/faq';
import { ListedOn } from '@/components/soldly/listed-on';
import { PlusGst, packageLines } from '@/components/soldly/price-cards';
import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import { SavingsCalculator } from '@/components/soldly/savings-calculator';
import { TeamGrid, type TeamMember } from '@/components/soldly/team-grid';
import StorefrontLayout from '@/layouts/storefront-layout';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';

export interface SellerPackage {
    included?: string[];
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    channels?: string[];
    plus_gst?: boolean;
}

interface StorefrontHomeProps {
    packages: SellerPackage[];
    savings: { commission_rate: number; default_price: number; package_name: string | null; package_price_cents: number | null };
    partners: { name: string; url: string }[];
    startUrl: string;
    faqs: FaqItem[];
    hero_url?: string | null;
    about?: string | null;
    listings?: PropertyCardData[];
    sold?: PropertyCardData[];
    team?: TeamMember[];
    srePercent?: number;
    helpers?: AgencyCardData[];
}

const steps = [
    { title: 'Know your price', body: 'Free estimate, recent nearby sales and how many matched buyers are already looking.' },
    { title: 'List in minutes', body: 'The AI Listing Studio turns your phone photos into a polished listing on the major portals.' },
    { title: 'Meet real buyers', body: 'Verified buyers book inspections themselves. The assistant answers questions around the clock.' },
    { title: 'Accept the best offer', body: 'Compare offers side by side, sign online and track every step to settlement.' },
];

/** Storefront home page (mockup 01), used by SoldSolo's own storefront and every agency storefront. */
export default function StorefrontHome({
    packages,
    savings,
    partners,
    startUrl,
    faqs,
    hero_url = null,
    about = null,
    listings = [],
    sold = [],
    team = [],
    srePercent = 0,
    helpers = [],
}: StorefrontHomeProps) {
    // Where this storefront's packages list homes (Sprint 37.3); realestate.com.au and Domain if none say.
    const channelsUsed = [...new Set(packages.flatMap((p) => p.channels ?? []))].filter((c) => ['sre', 'rea', 'domain'].includes(c));
    const places = channelsUsed.length > 0 ? channelsUsed : ['rea', 'domain'];
    const { storefront } = usePage<SharedData>().props;
    const [address, setAddress] = useState('');

    if (!storefront) {
        return null;
    }

    const start: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(startUrl, address.trim() ? { address: address.trim() } : {});
    };

    const helpFrom = storefront.is_house ? 'local agents' : (storefront.agency_name ?? storefront.name);

    return (
        <StorefrontLayout
            title="Sell your home privately"
            description={`Sell your home yourself with ${storefront.name}. Free price estimate, buyers already looking in your area, and help from ${helpFrom} whenever you want it. No commission.`}
            startUrl={startUrl}
        >
            <section className="mx-auto grid max-w-6xl items-center gap-12 px-4 pt-6 pb-16 sm:px-6 md:pt-10 lg:grid-cols-[1.1fr_.9fr]">
                <div>
                    <p className="bg-brand-mint text-brand-green inline-block rounded-full px-4 py-1.5 text-sm font-semibold">
                        Private sale · $0 commission
                    </p>
                    <h1 className="mt-5 text-4xl leading-[1.05] font-bold tracking-tight sm:text-5xl lg:text-6xl">
                        {storefront.tagline ?? 'Sell your home yourself. Never sell it alone.'}
                    </h1>
                    <p className="text-brand-muted mt-6 max-w-xl text-lg">
                        AI builds an agent-quality listing in minutes. Buyers find you on <ListedOn channels={places} prefix="" />. And{' '}
                        {storefront.is_house ? 'a vetted local agent' : `the ${storefront.agency_name ?? storefront.name} team`} is one tap away for
                        any step you want help with.
                    </p>
                    <form
                        onSubmit={start}
                        className="border-brand-line mt-7 flex flex-col gap-2 rounded-2xl border bg-white p-2 sm:flex-row"
                        role="search"
                    >
                        <label htmlFor="hero-address" className="sr-only">
                            Your property address
                        </label>
                        <div className="flex flex-1 items-center gap-2 px-3">
                            <MapPin className="text-brand-muted size-5 shrink-0" aria-hidden="true" />
                            <input
                                id="hero-address"
                                autoComplete="street-address"
                                placeholder="Enter your property address"
                                className="min-h-12 w-full bg-transparent text-base outline-none"
                                value={address}
                                onChange={(e) => setAddress(e.target.value)}
                            />
                        </div>
                        <button type="submit" className="sf-bg min-h-12 rounded-xl px-6 font-semibold">
                            See what it's worth
                        </button>
                    </form>
                    <p className="text-brand-muted mt-3 text-sm">Free price estimate and matched-buyer count. No card needed until you publish.</p>
                    <p className="text-brand-muted mt-6 text-sm">
                        <span className="font-semibold">Listed on the portals buyers use:</span> <ListedOn channels={places} prefix="" /> and more
                    </p>
                </div>

                {hero_url ? (
                    <img src={hero_url} alt="" className="aspect-[4/3] w-full rounded-3xl object-cover shadow-sm" fetchPriority="high" />
                ) : (
                    <figure
                        aria-label="Example of a seller's dashboard"
                        className="border-brand-line overflow-hidden rounded-3xl border bg-white shadow-sm"
                    >
                        <div className="bg-brand-mint relative flex h-44 items-end p-4">
                            <span className="absolute top-3 right-3 rounded bg-black/70 px-2 py-0.5 text-[11px] font-bold tracking-wider text-white uppercase">
                                Example
                            </span>
                            <span className="rounded-full bg-white px-3 py-1 text-xs font-semibold">Private sale</span>
                        </div>
                        <div className="space-y-4 p-5">
                            <div>
                                <p className="text-lg font-bold">7 Elm Court, Seaview</p>
                                <p className="text-brand-muted text-sm">4 bed · 2 bath · 2 car · $1.15m – $1.25m</p>
                            </div>
                            <div className="grid grid-cols-3 gap-2 text-center">
                                {[
                                    ['Listing Score', '92'],
                                    ['Matched buyers', '23'],
                                    ['Offers', '3'],
                                ].map(([label, value]) => (
                                    <div key={label} className="bg-brand-cream rounded-xl p-3">
                                        <p className="text-2xl font-bold">{value}</p>
                                        <p className="text-brand-muted text-xs">{label}</p>
                                    </div>
                                ))}
                            </div>
                            <p className="bg-tone-blue-bg text-tone-blue-fg flex gap-2 rounded-xl p-3 text-sm">
                                <Sparkles className="size-4 shrink-0" aria-hidden="true" />
                                AI tip: move the kitchen photo first. Similar homes get more enquiries with it.
                            </p>
                            <p className="bg-tone-green-bg text-tone-green-fg flex gap-2 rounded-xl p-3 text-sm">
                                <DollarSign className="size-4 shrink-0" aria-hidden="true" />
                                New offer: $1,212,000 · finance pre-approved
                            </p>
                        </div>
                    </figure>
                )}
            </section>

            <section aria-label="Savings" className="mx-auto max-w-3xl px-4 pb-16 sm:px-6">
                <SavingsCalculator
                    commissionRate={savings.commission_rate}
                    defaultPrice={savings.default_price}
                    packageName={savings.package_name}
                    packagePriceCents={savings.package_price_cents}
                />
            </section>

            {listings.length > 0 && (
                <section aria-labelledby="listings-title" className="mx-auto max-w-6xl px-4 pb-16 sm:px-6">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <h2 id="listings-title" className="text-3xl font-bold tracking-tight">
                            For sale now
                        </h2>
                        <a href="/properties" className="sf-text font-semibold underline">
                            See all properties
                        </a>
                    </div>
                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {listings.map((property) => (
                            <PropertyCard key={property.id} property={property} />
                        ))}
                    </div>
                </section>
            )}
            {sold.length > 0 && (
                <section aria-labelledby="sold-title" className="mx-auto max-w-6xl px-4 pb-16 sm:px-6">
                    <h2 id="sold-title" className="text-3xl font-bold tracking-tight">
                        Recently sold
                    </h2>
                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {sold.map((property) => (
                            <PropertyCard key={property.id} property={property} />
                        ))}
                    </div>
                </section>
            )}

            <section id="how" aria-labelledby="how-title" className="scroll-mt-6 bg-white py-16">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="how-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        How it works
                    </h2>
                    <p className="text-brand-muted mt-3 text-lg">Four steps from address to settlement. You stay in control the whole way.</p>
                    <ol className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {steps.map((step, i) => (
                            <li key={step.title} className="border-brand-line rounded-2xl border p-6">
                                <span className="sf-bg inline-flex size-9 items-center justify-center rounded-full font-bold" aria-hidden="true">
                                    {i + 1}
                                </span>
                                <h3 className="mt-3 text-lg font-semibold">{step.title}</h3>
                                <p className="text-brand-muted mt-1.5 leading-relaxed">{step.body}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <section aria-labelledby="help-title" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 id="help-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                    {storefront.is_house ? 'Help when you want it, from local agents' : `Help when you want it, from ${helpFrom}`}
                </h2>
                <p className="text-brand-muted mt-3 text-lg">Pick one task or full service. Fixed prices, shown before you book.</p>
                {helpers.length > 0 ? (
                    <ul className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {helpers.map((h) => (
                            <li key={h.id}>
                                <AgencyCard agency={h}>
                                    {storefront.is_house && (
                                        <a href={`/local-agents/${h.slug}`} className="sf-text text-sm font-medium underline">
                                            See {h.name}
                                        </a>
                                    )}
                                </AgencyCard>
                            </li>
                        ))}
                    </ul>
                ) : partners.length > 0 ? (
                    <ul className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {partners.map((p) => (
                            <li key={p.url} className="border-brand-line rounded-2xl border bg-white p-6">
                                <p className="font-semibold">{p.name}</p>
                                <a href={p.url} className="sf-text mt-2 inline-block text-sm font-medium underline">
                                    Visit their private sale service
                                </a>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="mt-8 grid gap-6 lg:grid-cols-[1fr_1fr]">
                        <ul className="space-y-3 text-lg">
                            {[
                                'Price review before you list',
                                'Someone to host your open home',
                                'An expert to negotiate offers',
                                'Full service if you change your mind',
                            ].map((item) => (
                                <li key={item} className="flex gap-2">
                                    <Check className="text-brand-green mt-1 size-5 shrink-0" aria-hidden="true" />
                                    {item}
                                </li>
                            ))}
                        </ul>
                        <div className="border-brand-line relative rounded-2xl border bg-white p-6" aria-label="Example of an agent's fixed prices">
                            <span className="absolute top-4 right-4 rounded bg-black/70 px-2 py-0.5 text-[11px] font-bold tracking-wider text-white uppercase">
                                Example
                            </span>
                            <p className="font-semibold">A local agency</p>
                            <dl className="mt-4 space-y-2">
                                {[
                                    ['Price review', '$180'],
                                    ['Host an open home', '$220'],
                                    ['Negotiate offers', '$650'],
                                ].map(([task, price]) => (
                                    <div key={task} className="flex justify-between">
                                        <dt>{task}</dt>
                                        <dd className="font-semibold">{price}</dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </div>
                )}
            </section>

            {packages.length > 0 && (
                <section id="pricing" aria-labelledby="pricing-title" className="scroll-mt-6 bg-white py-16">
                    <div className="mx-auto max-w-6xl px-4 sm:px-6">
                        <h2 id="pricing-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                            Simple pricing. No commission.
                        </h2>
                        <p className="text-brand-muted mt-3 text-lg">
                            {packages.some((p) => p.plus_gst) ? 'Prices are before GST; GST is added when you pay.' : 'Prices include GST.'} Pay once,
                            listed until sold.
                        </p>
                        <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {packages.map((pkg) => (
                                <div
                                    key={pkg.slug}
                                    className={`border-brand-line flex flex-col rounded-3xl border p-6 ${pkg.highlighted ? 'sf-ring ring-2' : ''}`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-lg font-bold">{pkg.name}</h3>
                                        {pkg.highlighted && <span className="sf-bg rounded-full px-3 py-1 text-xs font-semibold">Most popular</span>}
                                    </div>
                                    <p className="mt-3 text-3xl font-extrabold">
                                        {formatCents(pkg.price_cents)}
                                        <PlusGst show={pkg.plus_gst} />
                                    </p>
                                    <p className="text-brand-muted text-sm">{pkg.billing_note}</p>
                                    {srePercent > 0 && pkg.price_cents > 0 && (
                                        <p className="sf-text mt-1 text-sm font-medium">
                                            {formatCents(Math.round((pkg.price_cents * (100 - srePercent)) / 100))} for socialrealestate.ai members
                                        </p>
                                    )}
                                    <p className="mt-3">{pkg.summary}</p>
                                    <PackageChannels channels={pkg.channels} className="mt-2" />
                                    <ul className="mt-4 flex-1 space-y-2 text-sm">
                                        {packageLines(pkg).map((f) => (
                                            <li key={f} className="flex gap-2">
                                                <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                                {f}
                                            </li>
                                        ))}
                                    </ul>
                                    <Link
                                        href={startUrl}
                                        aria-label={pkg.price_cents === 0 ? 'Start free' : `Start with ${pkg.name}`}
                                        className={`mt-5 inline-flex min-h-11 items-center justify-center rounded-full px-5 font-semibold ${pkg.highlighted ? 'sf-bg' : 'border-brand-ink border'}`}
                                    >
                                        {pkg.price_cents === 0 ? 'Start free' : 'Get started'}
                                    </Link>
                                </div>
                            ))}
                        </div>
                    </div>
                </section>
            )}

            {(team.length > 0 || about) && (
                <section aria-labelledby="team-title" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                    <h2 id="team-title" className="text-3xl font-bold tracking-tight">
                        {team.length > 0 ? 'Meet the team' : `About ${storefront.name}`}
                    </h2>
                    {about && (
                        <p className="text-brand-muted mt-3 max-w-3xl text-lg">
                            {about}{' '}
                            <a href="/about-us" className="sf-text font-semibold underline">
                                More about us
                            </a>
                        </p>
                    )}
                    {team.length > 0 && (
                        <>
                            <TeamGrid team={team} />
                            <a href="/our-team" className="sf-text mt-6 inline-block font-semibold underline">
                                See the whole team
                            </a>
                        </>
                    )}
                </section>
            )}

            <section aria-labelledby="buy-title" className="bg-brand-ink py-14 text-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-6 px-4 sm:px-6">
                    <div>
                        <h2 id="buy-title" className="text-2xl font-bold sm:text-3xl">
                            Looking to buy?
                        </h2>
                        <p className="mt-2 text-white/80">Get an email the moment a matching home is listed here, including private sales.</p>
                    </div>
                    <Link href="/buyer-alerts" className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold">
                        Create a home alert
                    </Link>
                </div>
            </section>
            <section
                id="questions"
                aria-labelledby="questions-title"
                className="mx-auto grid max-w-6xl scroll-mt-6 gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[.8fr_1.2fr]"
            >
                <div>
                    <h2 id="questions-title" className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Questions sellers ask
                    </h2>
                    <p className="text-brand-muted mt-3 text-lg">Straight answers about selling privately.</p>
                </div>
                <FaqList items={faqs} />
            </section>
        </StorefrontLayout>
    );
}
