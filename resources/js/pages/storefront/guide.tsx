import { Link } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';

interface GuideProps {
    state: string;
    guide: { name: string; answer: string; sections: { heading: string; body: string }[] };
    published: boolean;
    reviewed: string;
}

/** A state guide: the direct answer first, then the detail (SEO and AEO standard, rule 3). */
export default function Guide({ guide, published, reviewed }: GuideProps) {
    return (
        <StorefrontLayout title={`Selling privately in ${guide.name}`}>
            <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                {!published && (
                    <p role="note" className="bg-tone-orange-bg text-tone-orange-fg mb-6 rounded-xl px-4 py-3 text-sm font-medium">
                        Draft for review. This guide will be checked before it is published.
                    </p>
                )}
                <nav aria-label="Breadcrumb" className="text-brand-muted text-sm">
                    <Link href="/guides" className="underline">
                        Guides
                    </Link>{' '}
                    / {guide.name}
                </nav>
                <h1 className="mt-2 text-4xl font-bold tracking-tight">Selling privately in {guide.name}</h1>
                <p className="text-brand-muted mt-2 text-sm">Last reviewed {reviewed}. General information, not legal advice.</p>
                <p className="mt-6 text-xl leading-relaxed">{guide.answer}</p>
                {guide.sections.map((section) => (
                    <section key={section.heading} className="mt-8">
                        <h2 className="text-2xl font-semibold">{section.heading}</h2>
                        <p className="mt-2 leading-relaxed">{section.body}</p>
                    </section>
                ))}
                <p className="text-brand-muted mt-8">
                    Rules change. Check the details for your sale with a conveyancer or solicitor before you sign anything.
                </p>
                <div className="mt-8 flex flex-wrap gap-3">
                    <Link href="/estimate" className="sf-bg inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                        Get my free price estimate
                    </Link>
                    <Link href="/guides" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                        Other states
                    </Link>
                </div>
            </article>
        </StorefrontLayout>
    );
}
