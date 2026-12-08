import { Head } from '@inertiajs/react';

import PlatformLayout from '@/layouts/platform-layout';

export default function Unsubscribed() {
    return (
        <PlatformLayout title="Unsubscribed">
            <Head>
                <meta name="robots" content="noindex" />
            </Head>
            <section className="mx-auto max-w-xl px-4 py-16 text-center sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">You're unsubscribed</h1>
                <p className="text-brand-muted mt-4 text-lg">
                    We won't send you tips or reminders. You'll still get emails about your account and anything you asked for.
                </p>
            </section>
        </PlatformLayout>
    );
}
