import { Link } from '@inertiajs/react';

import { FaqList } from '@/components/soldly/faq';
import { agencyFaqs } from '@/content/agency-faqs';
import { accountFaqs } from '@/content/help-faqs';
import PlatformLayout from '@/layouts/platform-layout';

export default function Help() {
    return (
        <PlatformLayout title="Help centre" description="Answers about Soldly plans, publishing to portals, payments and your account.">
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
                <FaqList items={agencyFaqs} />
                <h2 className="mt-10 mb-4 text-2xl font-semibold">Your account</h2>
                <FaqList items={accountFaqs} />
            </section>
        </PlatformLayout>
    );
}
