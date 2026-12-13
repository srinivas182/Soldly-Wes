import { Check } from 'lucide-react';

import { PackageChannels } from '@/components/soldly/package-channels';
import { formatCents } from '@/lib/money';
import { type TierPricing, priceUnit } from '@/lib/plan-pricing';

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
}

export interface AgencyPlanData extends TierPricing {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    features: string[];
    highlighted: boolean;
}

function Features({ items }: { items: string[] }) {
    return (
        <ul className="mt-4 space-y-2 text-sm">
            {items.map((f) => (
                <li key={f} className="flex gap-2">
                    <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    {f}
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
    return (
        <div className="grid gap-6 md:grid-cols-3">
            {packages.map((p) => (
                <article
                    key={p.slug}
                    className={`flex flex-col rounded-2xl border bg-white p-6 ${p.highlighted ? 'border-brand-ink border-2' : 'border-brand-line'}`}
                >
                    {p.highlighted && <p className="text-brand-green text-xs font-bold tracking-wide uppercase">Most popular</p>}
                    <h3 className="mt-1 text-xl font-bold">{p.name}</h3>
                    <p className="text-brand-muted mt-1 text-sm">{p.summary}</p>
                    <p className="mt-4 text-3xl font-extrabold tracking-tight">{p.price_cents === 0 ? 'Free' : formatCents(p.price_cents)}</p>
                    {p.billing_note && <p className="text-brand-muted text-xs">{p.billing_note}</p>}
                    <PackageChannels channels={p.channels} className="mt-3" />
                    <Features items={p.features} />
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
    return (
        <div className="grid gap-6 md:grid-cols-3">
            {plans.map((p) => (
                <article
                    key={p.slug}
                    className={`flex flex-col rounded-2xl border bg-white p-6 ${p.highlighted ? 'border-brand-ink border-2' : 'border-brand-line'}`}
                >
                    <h3 className="text-xl font-bold">{p.name}</h3>
                    <p className="text-brand-muted mt-1 text-sm">{p.summary}</p>
                    <p className="mt-4">
                        <span className="text-3xl font-extrabold tracking-tight">{formatCents(p.monthly_price_cents)}</span>
                        <span className="text-brand-muted text-sm"> {priceUnit(p, 'month', formatCents)}</span>
                    </p>
                    <p className="text-brand-muted text-xs">
                        or {formatCents(p.yearly_price_cents)} {p.pricing_model === 'per_agent' ? 'per agent a year' : 'a year'}
                    </p>
                    {(p.sre_feed_monthly_cents ?? 0) > 0 && (
                        <p className="text-brand-muted text-xs">
                            socialrealestate.ai feed: +{formatCents(p.sre_feed_monthly_cents ?? 0)}{' '}
                            {p.pricing_model === 'per_agent' ? 'per agent a month' : 'a month'}
                        </p>
                    )}
                    <Features items={p.features} />
                    <a
                        href="/agencies/join"
                        className="bg-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Start a free trial
                    </a>
                </article>
            ))}
        </div>
    );
}
