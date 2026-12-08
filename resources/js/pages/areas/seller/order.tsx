import { Link, router } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

interface OrderProps {
    order: {
        id: string;
        status: string;
        settled: boolean;
        items: { description: string; total_cents: number }[];
        discount_cents: number;
        total_cents: number;
        gst_cents: number;
        listing: string | null;
        listing_id: string | null;
    };
    invoice: { id: string; number: string; title: string } | null;
}

/** "What happens next" after paying. Waits a moment for Stripe to confirm the payment. */
export default function OrderResult({ order, invoice }: OrderProps) {
    useEffect(() => {
        if (order.settled) {
            return;
        }
        const timer = window.setTimeout(() => router.reload({ only: ['order', 'invoice'] }), 3000);
        return () => window.clearTimeout(timer);
    }, [order.settled, order.status]);

    return (
        <BackOfficeShell area="seller" title={order.settled ? 'Thank you' : 'Confirming your payment'}>
            <PageHeader title={order.settled ? 'Thank you, you are all set' : 'Confirming your payment'} description={order.listing ?? undefined} />
            {!order.settled && (
                <p role="status" className="mb-5 flex items-center gap-2">
                    <LoaderCircle className="size-5 animate-spin" aria-hidden="true" /> Waiting for Stripe to confirm. This usually takes a few
                    seconds.
                </p>
            )}
            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="Your order">
                    <ul className="space-y-1">
                        {order.items.map((i) => (
                            <li key={i.description} className="flex justify-between gap-4">
                                <span>{i.description}</span>
                                <span>{formatCentsExact(i.total_cents)}</span>
                            </li>
                        ))}
                        {order.discount_cents > 0 && (
                            <li className="text-tone-green-fg flex justify-between gap-4">
                                <span>Discount</span>
                                <span>-{formatCentsExact(order.discount_cents)}</span>
                            </li>
                        )}
                    </ul>
                    <p className="border-brand-line mt-3 flex justify-between border-t pt-3 font-bold">
                        <span>Total</span>
                        <span>{formatCentsExact(order.total_cents)}</span>
                    </p>
                    {order.gst_cents > 0 && (
                        <p className="text-brand-muted text-right text-sm">Includes GST of {formatCentsExact(order.gst_cents)}</p>
                    )}
                    {invoice && (
                        <a href={`/invoices/${invoice.id}/pdf`} className="text-brand-green mt-4 inline-block font-medium underline">
                            Download {invoice.title.toLowerCase()} {invoice.number}
                        </a>
                    )}
                </SectionCard>
                <SectionCard title="What happens next">
                    <ol className="space-y-3">
                        {[
                            'We have emailed your receipt and tax invoice.',
                            'Finish your listing: photos, description and price. The Listing Studio helps you write it.',
                            'When you are happy, submit it. A licensed agent checks it, usually within one business day.',
                            'Once approved it goes live on your storefront and the portals in your package.',
                        ].map((step, i) => (
                            <li key={step} className="flex gap-3">
                                <span className="bg-brand-mint text-brand-green inline-flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                                    {i + 1}
                                </span>
                                {step}
                            </li>
                        ))}
                    </ol>
                    {order.settled && (
                        <p className="mt-4 flex items-center gap-2 font-medium">
                            <CheckCircle2 className="text-brand-green size-5" aria-hidden="true" /> Payment received
                        </p>
                    )}
                    <Link
                        href="/seller"
                        className="bg-brand-ink mt-5 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Back to my sale
                    </Link>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
