import { Head, Link } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';

export default function BuyerAlertStatus({ state }: { state: 'confirmed' | 'stopped' }) {
    const confirmed = state === 'confirmed';

    return (
        <StorefrontLayout title={confirmed ? 'Alerts confirmed' : 'Alerts stopped'}>
            <Head>
                <meta name="robots" content="noindex" />
            </Head>
            <section className="mx-auto max-w-xl px-4 py-16 text-center sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">{confirmed ? "You're on the list" : 'Alerts stopped'}</h1>
                <p className="text-brand-muted mt-4 text-lg">
                    {confirmed
                        ? "We'll email you when a matching home comes up for sale. Every email has a link to stop."
                        : "We won't send any more alerts for this search."}
                </p>
                <Link href="/" className="sf-bg mt-8 inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                    Back to home
                </Link>
            </section>
        </StorefrontLayout>
    );
}
