import { Head, router } from '@inertiajs/react';

import { formatCents } from '@/lib/money';

interface Props {
    token: string;
    status: string;
    package: string;
    address: string | null;
    amount_cents: number;
    done: boolean;
}

/** Pay for an SRE package from the emailed link (Sprint 48.2). */
export default function SrePay({ token, status, package: name, address, amount_cents, done }: Props) {
    const payable = ['pending', 'needs_action', 'failed'].includes(status);

    return (
        <div className="bg-brand-cream min-h-screen">
            <Head title={`Pay for ${name}`} />
            <main className="mx-auto max-w-md px-4 py-12">
                <div className="border-brand-line rounded-2xl border bg-white p-6">
                    <h1 className="text-xl font-bold">{name}</h1>
                    {address && <p className="text-brand-muted text-sm">{address}</p>}
                    <p className="mt-4 text-3xl font-extrabold">{formatCents(amount_cents)}</p>
                    {status === 'paid' || (done && !payable) ? (
                        <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-3 text-sm">
                            Paid, thank you. The package has gone to socialrealestate.ai.
                        </p>
                    ) : done ? (
                        <p role="status" className="mt-4 text-sm">
                            Thanks. We are waiting for Stripe to confirm the payment; this page will show “Paid” shortly.
                        </p>
                    ) : payable ? (
                        <>
                            <p className="mt-4 text-sm">
                                socialrealestate.ai is the seller of this package and its name is on your card statement. Your card is saved for next
                                time.
                            </p>
                            <button
                                type="button"
                                className="bg-brand-ink mt-4 inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                                onClick={() => router.post(`/sre-payments/${token}/pay`)}
                            >
                                Pay now
                            </button>
                        </>
                    ) : (
                        <p className="mt-4 text-sm">
                            {status === 'cancelled' ? 'This order was cancelled because it wasn’t paid within 7 days.' : 'This payment was refunded.'}
                        </p>
                    )}
                </div>
            </main>
        </div>
    );
}
