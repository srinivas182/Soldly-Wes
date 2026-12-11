import { Link } from '@inertiajs/react';

import PlatformLayout from '@/layouts/platform-layout';

export default function About() {
    return (
        <PlatformLayout
            title="About SoldSolo"
            description="SoldSolo is Australian private-sale software that lets agencies run their own branded private-sale service and helps owners sell with confidence."
        >
            <article className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">About SoldSolo</h1>
                <p className="mt-6 text-lg leading-relaxed">
                    SoldSolo is Australian software for private property sales. It lets real estate agencies run their own branded private-sale
                    service, and it gives owners who sell privately the tools agents use: a price estimate, a professional listing, publishing to the
                    major portals, buyer matching and help from a local agent whenever they want it.
                </p>
                <h2 className="mt-10 text-2xl font-semibold">Why we built it</h2>
                <p className="mt-3 leading-relaxed">
                    More owners want to sell without paying full commission, but most still want an expert nearby. Existing private-sale tools either
                    leave owners on their own or ask them to pay before they see any value. SoldSolo shows owners what their home is worth and who is
                    looking before they pay, and lets agencies earn from every owner, not only the ones who sign a full agency agreement.
                </p>
                <h2 className="mt-10 text-2xl font-semibold">How we work</h2>
                <ul className="mt-3 list-disc space-y-2 pl-6 leading-relaxed">
                    <li>Data is stored in Australia.</li>
                    <li>Agencies own their sellers and their listings, and choose who receives them.</li>
                    <li>No invented reviews or numbers: what we show is real.</li>
                    <li>Every page is built to be accessible (WCAG 2.2 AA).</li>
                </ul>
                <p className="mt-10">
                    <Link href="/contact" className="text-brand-green underline">
                        Contact us
                    </Link>{' '}
                    or{' '}
                    <Link href="/demo" className="text-brand-green underline">
                        book a demo
                    </Link>
                    .
                </p>
            </article>
        </PlatformLayout>
    );
}
