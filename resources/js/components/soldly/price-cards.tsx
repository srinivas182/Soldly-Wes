import { Check } from 'lucide-react';

import { Rich } from '@/components/soldly/listed-on';
import { PackageChannels } from '@/components/soldly/package-channels';
import { useGstPercent } from '@/hooks/use-gst-percent';
import { formatCents, formatPrice } from '@/lib/money';
import { firstAgentPrice, plusGst, priceUnit, type TierPricing } from '@/lib/plan-pricing';

export interface SellerPackageData {
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    is_addon: boolean;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    channels?: string[];
    includes_sre?: boolean;
    /** Soldly's own packages: the price is before GST (Sprint 38.6). */
    plus_gst?: boolean;
    /** What the seller pays, GST included. */
    charge_cents?: number;
    /** Lines written from the package's own settings (Sprint 47.0). */
    included?: string[];
}

/**
 * A package's lines: those written from its settings first, then the typed ones without repeats
 * (Sprint 47.0), so cards always show what the package really includes.
 */
export function packageLines(p: { features: string[]; included?: string[] }): string[] {
    const included = p.included ?? [];
    const seen = new Set(included.map((l) => l.trim().toLowerCase()));
    return [...included, ...p.features.filter((f) => !seen.has(f.trim().toLowerCase()))];
}

/** "Every package includes": tools every private seller has (Sprint 47.0). */
export function EveryPackage({ items, className = '' }: { items: { title: string; body: string }[]; className?: string }) {
    if (items.length === 0) {
        return null;
    }
    return (
        <section className={`border-brand-line rounded-2xl border bg-white p-6 ${className}`} aria-labelledby="every-package">
            <h3 id="every-package" className="text-lg font-bold">
                Every package includes
            </h3>
            <ul className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                {items.map((i) => (
                    <li key={i.title} className="flex gap-2">
                        <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span>
                            <span className="font-semibold">{i.title}.</span> {i.body}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** " + GST" after a price that is before GST (Sprint 38.6). Used for business prices only. */
export function PlusGst({ show, className = 'text-sm font-semibold' }: { show?: boolean; className?: string }) {
    return show ? <span className={className}> + GST</span> : null;
}

/** A price a home owner pays, GST included (Sprint 48.11: Australian Consumer Law asks for the total price). */
export function useSellerPrice(): (cents: number, beforeGst?: boolean) => number {
    const gst = useGstPercent();
    return (cents, beforeGst) => (beforeGst ? Math.round(cents * (1 + gst / 100)) : cents);
}

/** " incl. GST" after a seller's price that GST was added to. */
export function InclGst({ show, className = 'text-brand-muted text-xs font-medium' }: { show?: boolean; className?: string }) {
    return show ? <span className={className}> incl. GST</span> : null;
}

/** The line under seller package prices. */
export const SELLER_PRICES_NOTE = 'Prices include GST.';

export interface AgencyPlanData extends TierPricing {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    features: string[];
    highlighted: boolean;
    /** Priced on application: "Book a call" instead of a price (Sprint 35.7). */
    price_on_application?: boolean;
    book_url?: string | null;
    /** AI credits included each month (Sprint 39.4). */
    ai_credits?: number;
}

/** "Book a call" for a plan priced on application; the link opens the booking page HQ set. */
export function BookCallLink({ plan, className }: { plan: { name: string; book_url?: string | null }; className: string }) {
    return (
        <a href={plan.book_url ?? '/contact'} className={className}>
            Book a call<span className="sr-only"> about {plan.name}</span>
        </a>
    );
}

function Features({ items }: { items: string[] }) {
    return (
        <ul className="mt-4 space-y-2 text-sm">
            {items.map((f) => (
                <li key={f} className="flex gap-2">
                    <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>
                        <Rich text={f} />
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Private-seller packages, as set in the admin area (Sprint 29.7). */
export function PackageCards({
    packages,
    startUrl,
    buyUrl,
}: {
    packages: SellerPackageData[];
    startUrl: string;
    /** Where "Start with" goes for a package bought for a property (Sprint 30.3); otherwise startUrl. */
    buyUrl?: (p: SellerPackageData) => string | null;
}) {
    const sellerPrice = useSellerPrice();
    return (
        <div className={`grid gap-6 md:grid-cols-2 ${packages.length === 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>
            {packages.map((p) => (
                <article
                    key={p.slug}
                    className={`flex flex-col rounded-2xl border bg-white p-6 ${p.highlighted ? 'border-brand-ink border-2' : 'border-brand-line'}`}
                >
                    {p.highlighted && <p className="text-brand-green text-xs font-bold tracking-wide uppercase">Most popular</p>}
                    <h3 className="mt-1 text-xl font-bold">{p.name}</h3>
                    <p className="text-brand-muted mt-1 text-sm">{p.summary}</p>
                    <p className="mt-4 text-3xl font-extrabold tracking-tight">
                        {p.price_cents === 0 ? 'Free' : formatPrice(p.charge_cents ?? sellerPrice(p.price_cents, p.plus_gst))}
                        <InclGst show={p.plus_gst && p.price_cents > 0} />
                    </p>
                    {p.billing_note && <p className="text-brand-muted text-xs">{p.billing_note}</p>}
                    <PackageChannels channels={p.channels} className="mt-3" />
                    <Features items={packageLines(p)} />
                    <a
                        href={buyUrl?.(p) ?? startUrl}
                        className="bg-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Start with {p.name}
                    </a>
                </article>
            ))}
        </div>
    );
}

/** Agency plans, as set in the admin area (Sprint 29.7). */
export function PlanCards({ plans }: { plans: AgencyPlanData[] }) {
    const gst = plusGst(useGstPercent());

    return (
        <div className="grid gap-6 md:grid-cols-3">
            {plans.map((p) => (
                <article
                    key={p.slug}
                    className={`flex flex-col rounded-2xl border bg-white p-6 ${p.highlighted ? 'border-brand-ink border-2' : 'border-brand-line'}`}
                >
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="text-xl font-bold">{p.name}</h3>
                        {p.highlighted && (
                            <span className="bg-brand-mint text-brand-green rounded-full px-3 py-1 text-xs font-semibold">Recommended</span>
                        )}
                    </div>
                    <p className="text-brand-muted mt-1 text-sm">{p.summary}</p>
                    {p.price_on_application ? (
                        <p className="mt-4 text-2xl font-extrabold tracking-tight">Price on application</p>
                    ) : firstAgentPrice(p) ? (
                        <FirstAgentPrice plan={p} gst={gst} />
                    ) : (
                        <>
                            <p className="mt-4">
                                <span className="text-3xl font-extrabold tracking-tight">{formatCents(p.monthly_price_cents)}</span>
                                <span className="text-sm font-semibold">{gst}</span>
                                <span className="text-brand-muted text-sm"> {priceUnit(p, 'month', formatCents)}</span>
                            </p>
                            <p className="text-brand-muted text-xs">
                                or {formatCents(p.yearly_price_cents)}
                                {gst} {priceUnit(p, 'year', formatCents)}
                            </p>
                        </>
                    )}
                    {!p.price_on_application && (p.sre_feed_monthly_cents ?? 0) > 0 && (
                        <p className="text-brand-muted text-xs">
                            socialrealestate.ai feed: +{formatCents(p.sre_feed_monthly_cents ?? 0)}
                            {gst} {p.pricing_model === 'per_agent' ? 'per agent a month' : 'a month'}
                        </p>
                    )}
                    {(p.ai_credits ?? 0) > 0 && (
                        <p className="text-brand-green mt-2 text-sm font-semibold">
                            {(p.ai_credits ?? 0).toLocaleString('en-AU')} AI credits a month, shared by the agency
                        </p>
                    )}
                    <Features items={p.features} />
                    <div className="mt-auto" />
                    {p.price_on_application ? (
                        <BookCallLink
                            plan={p}
                            className="border-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full border px-5 text-sm font-semibold"
                        />
                    ) : (
                        <a
                            href={`/agencies/join?plan=${p.slug}`}
                            className="bg-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full px-5 text-sm font-semibold text-white"
                        >
                            Start my free trial<span className="sr-only"> on {p.name}</span>
                        </a>
                    )}
                </article>
            ))}
        </div>
    );
}

/** The headline price with the first agent included, then extra agents and the yearly price (owner, 28 Dec 2026). */
export function FirstAgentPrice({ plan, gst }: { plan: AgencyPlanData; gst: string }) {
    const price = firstAgentPrice(plan);
    if (!price) {
        return null;
    }

    return (
        <>
            <p className="mt-4">
                <span className="text-3xl font-extrabold tracking-tight">{formatCents(price.monthly)}</span>
                <span className="text-brand-muted text-sm"> a month{gst}</span>
            </p>
            <p className="text-sm font-semibold">Includes your first agent</p>
            <p className="text-brand-muted text-sm">Extra agents {formatCents(price.extraMonthly)} each a month</p>
            <p className="text-brand-muted mt-1 text-sm">
                Yearly: {formatCents(price.yearly)}, plus {formatCents(price.extraYearly)} per extra agent{gst}
            </p>
        </>
    );
}
