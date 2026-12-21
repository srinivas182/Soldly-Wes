import { Link, usePage } from '@inertiajs/react';
import { BadgeDollarSign, Handshake, MapPin } from 'lucide-react';

import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface SellProps {
    /** True once enough agencies are listed for "Find a Soldly agency" (Sprint 52.1). */
    directoryOpen: boolean;
}

/**
 * "Selling your home?" (Sprint 52.1). Soldly sells to agencies only, so owners who come to the main site are
 * sent to agencies on Soldly: a free appraisal from up to three local agencies, and the directory once it opens.
 */
export default function Sell({ directoryOpen }: SellProps) {
    const { brand: brandInfo, flash } = usePage<SharedData>().props;
    const brand = brandInfo?.name ?? 'Soldly';
    const status = flash?.status;
    const points = [
        {
            icon: BadgeDollarSign,
            title: 'Sell privately for a fixed fee',
            text: `Many agencies on ${brand} offer a private-sale package: you pay a fixed fee instead of commission, and your home still goes on realestate.com.au and Domain.`,
        },
        {
            icon: Handshake,
            title: 'Or let the agent do it all',
            text: 'Choose a package where the agent hosts the open homes and negotiates the offers, or their full service. You decide how much help you want.',
        },
        {
            icon: MapPin,
            title: 'An agency that knows your suburb',
            text: 'Local agents know the buyers, the prices and the streets. Ask up to three for a free appraisal and compare.',
        },
    ];

    return (
        <PlatformLayout title="Selling your home? Sell with a local agency">
            <section className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
                {status && (
                    <p role="status" className="bg-brand-mint text-brand-ink mb-6 rounded-xl px-4 py-3">
                        {status}
                    </p>
                )}
                <h1 className="max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl">Selling your home? Sell with a local agency.</h1>
                <p className="text-brand-muted mt-4 max-w-2xl text-lg">
                    {brand} is the software that real estate agencies use to run private sales. We don’t sell homes ourselves, so we’ll connect you
                    with agencies near you.
                </p>
                <div className="mt-8 flex flex-wrap gap-3">
                    <Link href="/appraisal" className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white">
                        Ask for a free appraisal
                    </Link>
                    {directoryOpen && (
                        <Link href="/agents" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                            Find a {brand} agency
                        </Link>
                    )}
                </div>
                <ul className="mt-12 grid gap-6 md:grid-cols-3">
                    {points.map((p) => (
                        <li key={p.title} className="border-brand-line rounded-2xl border bg-white p-6">
                            <p.icon className="text-brand-green size-7" aria-hidden="true" />
                            <h2 className="mt-4 text-lg font-semibold">{p.title}</h2>
                            <p className="text-brand-muted mt-1.5 leading-relaxed">{p.text}</p>
                        </li>
                    ))}
                </ul>
                <p className="text-brand-muted mt-10">
                    Already selling with {brand}?{' '}
                    <Link href="/login" className="text-brand-green underline">
                        Sign in
                    </Link>{' '}
                    to see your listing.
                </p>
            </section>
        </PlatformLayout>
    );
}
