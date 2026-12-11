import { Link } from '@inertiajs/react';

import { type FaqItem, FaqList } from '@/components/soldly/faq';
import PlatformLayout from '@/layouts/platform-layout';

export default function Help({ faqs }: { faqs: { agency: FaqItem[]; account: FaqItem[] } }) {
    return (
        <PlatformLayout title="Help centre" description="Answers about SoldSolo plans, publishing to portals, payments and your account.">
            <section className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Help centre</h1>
                <p className="text-brand-muted mt-4 text-lg">
                    Short answers to common questions. Can't find yours?{' '}
                    <Link href="/contact" className="text-brand-green underline">
                        Contact us
                    </Link>
                    .
                </p>
                <h2 className="mt-10 mb-4 text-2xl font-semibold">For agencies</h2>
                <FaqList items={faqs.agency} />
                <h2 className="mt-10 mb-4 text-2xl font-semibold">Your account</h2>
                <FaqList items={faqs.account} />
            </section>
        </PlatformLayout>
    );
}
