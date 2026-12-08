import { Link } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';

interface GuidesProps {
    guides: { state: string; name: string; slug: string; published: boolean }[];
}

export default function Guides({ guides }: GuidesProps) {
    return (
        <StorefrontLayout title="Selling privately: state guides">
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Selling privately in Australia</h1>
                <p className="text-brand-muted mt-3 text-lg">
                    The rules for contracts, disclosure and cooling-off differ in each state and territory. Choose yours for a short, plain guide.
                </p>
                <ul className="mt-8 grid gap-3 sm:grid-cols-2">
                    {guides.map((g) => (
                        <li key={g.state}>
                            <Link
                                href={`/guides/${g.slug}`}
                                className="border-brand-line flex min-h-14 items-center justify-between rounded-2xl border bg-white px-5 font-semibold"
                            >
                                {g.name}
                                {!g.published && (
                                    <span className="bg-tone-orange-bg text-tone-orange-fg rounded-full px-2.5 py-0.5 text-xs font-medium">
                                        Draft
                                    </span>
                                )}
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>
        </StorefrontLayout>
    );
}
