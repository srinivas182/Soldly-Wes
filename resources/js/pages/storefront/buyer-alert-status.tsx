import { Link } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';

type State = 'confirmed' | 'stopped' | 'kept' | 'all_stopped';

const copy: Record<State, { title: string; heading: string; body: string }> = {
    confirmed: {
        title: 'Alerts confirmed',
        heading: "You're on the list",
        body: "We'll email you when a matching home comes up for sale. Every email has a link to stop.",
    },
    stopped: { title: 'Alerts stopped', heading: 'Alerts stopped', body: "We won't send any more alerts for this search." },
    kept: { title: 'Alert kept', heading: 'Your alert is kept', body: "Thanks. We'll keep telling you about homes that match." },
    all_stopped: {
        title: 'All alerts stopped',
        heading: 'All alert emails stopped',
        body: 'We will not send you any more alerts or homes from sellers. Emails about your own offers still come. Sign in to turn alerts back on.',
    },
};

export default function BuyerAlertStatus({ state }: { state: State }) {
    const text = copy[state] ?? copy.stopped;

    return (
        <StorefrontLayout title={text.title}>
            <section className="mx-auto max-w-xl px-4 py-16 text-center sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">{text.heading}</h1>
                <p className="text-brand-muted mt-4 text-lg">{text.body}</p>
                <Link href="/" className="sf-bg mt-8 inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                    Back to home
                </Link>
            </section>
        </StorefrontLayout>
    );
}
