import { Link } from '@inertiajs/react';
import { ArrowUpCircle, Check, Package } from 'lucide-react';

export interface PackageChoicesData {
    current: { name: string; included: string[] } | null;
    options: {
        slug: string;
        name: string;
        summary: string | null;
        adds: string[];
        pay_cents: number;
        pay: string;
        upgrade: boolean;
        highlighted: boolean;
    }[];
}

/**
 * "Your package" on My sale (Sprint 75.2, minutes of 2 Jan 2027): what the listing's package includes and the bigger
 * packages, each at the difference only. Every choice opens the checkout with it picked, where the seller pays.
 */
export function PackagePanel({ listingId, address, data }: { listingId: string; address: string; data: PackageChoicesData }) {
    const base = `/seller/listings/${listingId}/package`;

    return (
        <section aria-label={`Your package for ${address}`} className="border-brand-line mt-3 rounded-xl border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-2 font-semibold">
                    <Package className="size-5" aria-hidden="true" />
                    {data.current ? `Your package: ${data.current.name}` : 'Choose a package to go live'}
                </p>
                <Link href={base} className="text-brand-green min-h-11 content-center text-sm font-semibold underline">
                    {data.current ? 'Add extras' : 'Compare all packages'}
                </Link>
            </div>
            {data.current && data.current.included.length > 0 && (
                <ul className="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                    {data.current.included.map((line) => (
                        <li key={line} className="flex gap-2">
                            <Check className="text-tone-green-fg mt-0.5 size-4 shrink-0" aria-hidden="true" /> {line}
                        </li>
                    ))}
                </ul>
            )}
            {data.options.length > 0 && (
                <>
                    <p className="mt-4 text-sm font-semibold">{data.current ? 'Want more? Upgrade and pay only the difference' : 'Packages'}</p>
                    <ul className="mt-2 grid gap-3 sm:grid-cols-3">
                        {data.options.map((o) => (
                            <li
                                key={o.slug}
                                className={`flex flex-col rounded-xl border p-3 ${o.highlighted ? 'border-brand-ink ring-brand-ink ring-1' : 'border-brand-line'}`}
                            >
                                <p className="font-semibold">{o.name}</p>
                                {o.summary && <p className="text-brand-muted text-sm">{o.summary}</p>}
                                {o.adds.length > 0 && (
                                    <ul className="mt-2 flex-1 space-y-1 text-sm">
                                        {o.adds.map((a) => (
                                            <li key={a} className="flex gap-2">
                                                <span aria-hidden="true">+</span> {a}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Link
                                    href={`${base}?package=${encodeURIComponent(o.slug)}`}
                                    className="bg-brand-ink mt-3 inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-4 text-sm font-semibold text-white"
                                    aria-label={`${o.upgrade ? 'Upgrade to' : 'Choose'} ${o.name} for ${o.pay}${o.upgrade ? ', the difference only' : ''}, ${address}`}
                                >
                                    {o.upgrade && <ArrowUpCircle className="size-4" aria-hidden="true" />}
                                    {o.upgrade ? `Upgrade for ${o.pay}` : `Choose for ${o.pay}`}
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {data.current && (
                        <p className="text-brand-muted mt-2 text-xs">
                            The new features switch on as soon as you pay. Prices include GST where it applies.
                        </p>
                    )}
                </>
            )}
        </section>
    );
}
