import StorefrontLayout from '@/layouts/storefront-layout';

/** A listing that was withdrawn or taken off the market. */
export default function PropertyGone({ suburb, searchUrl }: { suburb: string; searchUrl: string }) {
    return (
        <StorefrontLayout title="No longer available">
            <section className="mx-auto max-w-2xl px-4 py-16 text-center sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">This property is no longer available</h1>
                <p className="text-brand-muted mt-3 text-lg">The owner has taken it off the market.</p>
                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    <a href={searchUrl} className="sf-bg inline-flex min-h-11 items-center rounded-full px-6 font-semibold">
                        See other homes in {suburb}
                    </a>
                    <a
                        href="/buyer-alerts"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-6 font-semibold"
                    >
                        Get alerts for new listings
                    </a>
                </div>
            </section>
        </StorefrontLayout>
    );
}
