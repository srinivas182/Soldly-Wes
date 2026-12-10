import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { Logo } from '@/components/soldly/logo';

interface Props {
    session: string;
    items: { name: string; amount: string | null }[];
    cancel: string;
}

/** Demo site: stands in for Stripe's payment page. Nothing is charged (Sprint 14.6). */
export default function DemoCheckout({ session, items, cancel }: Props) {
    const [busy, setBusy] = useState(false);
    return (
        <>
            <Head title="Payment (demo)" />
            <div className="bg-brand-cream text-brand-ink flex min-h-screen items-center justify-center px-4 py-10">
                <main id="main" className="border-brand-line w-full max-w-md rounded-2xl border bg-white p-6">
                    <Logo />
                    <h1 className="mt-4 text-xl font-semibold">Payment</h1>
                    <p className="text-brand-muted mt-1 text-sm">
                        On the live site, this is Stripe’s secure payment page. In the demo, no card is needed and nothing is charged.
                    </p>
                    {items.length > 0 && (
                        <ul className="divide-brand-line mt-4 divide-y text-sm">
                            {items.map((item, i) => (
                                <li key={i} className="flex justify-between py-2">
                                    <span>{item.name}</span>
                                    <span className="font-semibold">{item.amount}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => {
                            setBusy(true);
                            router.post(`/demo/checkout/${session}`, {}, { onFinish: () => setBusy(false) });
                        }}
                        className="bg-brand-ink mt-5 inline-flex min-h-11 w-full items-center justify-center rounded-full px-4 font-semibold text-white disabled:opacity-60"
                    >
                        {busy ? 'Paying…' : 'Pay (demo)'}
                    </button>
                    <a href={cancel} className="mt-3 block text-center text-sm underline">
                        Cancel and go back
                    </a>
                </main>
            </div>
        </>
    );
}
