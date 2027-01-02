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
        /** Sprint 15C.4: 'success_fee' when the home sold and the package's fee is due; 'extra_portals' (Sprint 71.3). */
        kind?: string;
        status: string;
        settled: boolean;
        items: { description: string; total_cents: number }[];
        discount_cents: number;
        total_cents: number;
        gst_cents: number;
        listing: string | null;
        listing_id: string | null;
        listing_status?: string | null;
        listing_missing?: string | null;
        /** Sprint 48.3: paying at settlement through a partner. */
        pay_later?: { name: string; status: string | null } | null;
    };
    invoice: { id: string; number: string; title: string } | null;
}

const CHECKED = 'A licensed agent checks it, usually within one business day.';
const LIVE = 'Once approved it goes live on your storefront and the portals in your package.';

/** What really happens next, from where the listing is now (Sprint 26.2). */
export function nextSteps(status: string | null | undefined, missing: string | null | undefined): string[] {
    const receipt = 'We have emailed your receipt and tax invoice.';
    if (status === 'pending_approval') {
        return [
            receipt,
            `Your listing has gone to be checked. ${CHECKED} You can't change it while it is being checked.`,
            `${LIVE} We'll email you.`,
        ];
    }
    if (status === 'draft') {
        return [
            receipt,
            missing ? `Finish your listing. Still to add: ${missing}.` : 'Your listing has everything it needs.',
            `Choose "Submit for approval" on the Review step. ${CHECKED}`,
            LIVE,
        ];
    }

    return [receipt, 'The extras in this order are added to your listing now.'];
}

/** "What happens next" after paying. Waits a moment for Stripe to confirm the payment. */
export default function OrderResult({ order, invoice }: OrderProps) {
    const waitingForPartner = !order.settled && order.pay_later?.status === 'awaiting';
    // Sprint 15C.4: a success fee waits for the seller to pay it, not for Stripe.
    const feeDue = order.kind === 'success_fee' && order.status === 'pending';
    const feeWaived = order.kind === 'success_fee' && order.status === 'cancelled';
    // Sprint 71.3: extra portals HQ priced at approval wait for the seller, not for Stripe.
    const portalsDue = order.kind === 'extra_portals' && order.status === 'pending';
    useEffect(() => {
        if (order.settled || waitingForPartner || feeDue || feeWaived || portalsDue) {
            return;
        }
        const timer = window.setTimeout(() => router.reload({ only: ['order', 'invoice'] }), 3000);
        return () => window.clearTimeout(timer);
    }, [order.settled, order.status, waitingForPartner, feeDue, feeWaived, portalsDue]);

    return (
        <BackOfficeShell
            area="seller"
            title={feeDue ? 'Success fee' : portalsDue ? 'More portals' : order.settled ? 'Thank you' : 'Confirming your payment'}
        >
            <PageHeader
                title={
                    feeDue || feeWaived
                        ? 'Your success fee'
                        : portalsDue
                          ? 'Add more portals'
                          : order.settled
                            ? 'Thank you, you are all set'
                            : 'Confirming your payment'
                }
                description={order.listing ?? undefined}
            />
            {waitingForPartner && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4">
                    Waiting for {order.pay_later?.name} to approve paying at settlement. Finish their application if you haven’t yet. We’ll email you
                    once it’s approved, and your listing carries on.
                </p>
            )}
            {order.pay_later?.status === 'declined' && (
                <p role="status" className="bg-tone-orange-bg text-tone-orange-fg mb-5 rounded-2xl px-5 py-4">
                    {order.pay_later.name} didn’t approve paying at settlement. You can still pay by card from your package page.
                </p>
            )}
            {feeDue && (
                <div role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4">
                    <p>Congratulations on your sale. Your package includes a success fee, now due.</p>
                    <button
                        type="button"
                        className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                        onClick={() => router.post(`/seller/orders/${order.id}/pay`)}
                    >
                        Pay {formatCentsExact(order.total_cents)}
                    </button>
                </div>
            )}
            {portalsDue && (
                <div role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4">
                    <p>Your listing is live. We confirmed the price of the extra portals you chose; your home goes there as soon as you pay.</p>
                    <button
                        type="button"
                        className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                        onClick={() => router.post(`/seller/orders/${order.id}/pay`)}
                    >
                        Pay {formatCentsExact(order.total_cents)}
                    </button>
                </div>
            )}
            {feeWaived && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4">
                    The agency waived this success fee. There is nothing to pay.
                </p>
            )}
            {/* QA, 2 Jan 2027: extra portals waiting for the seller to pay are not waiting for Stripe */}
            {!order.settled && !waitingForPartner && !feeDue && !feeWaived && !portalsDue && order.pay_later?.status !== 'declined' && (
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
                                <span>
                                    <OrderLine text={i.description} />
                                </span>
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
                        <a
                            href={`/invoices/${invoice.id}/pdf`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-brand-green mt-4 inline-block font-medium underline"
                        >
                            Download {invoice.title.toLowerCase()} {invoice.number}
                            <span className="sr-only"> (opens in a new tab)</span>
                        </a>
                    )}
                </SectionCard>
                <SectionCard title="What happens next">
                    <ol className="space-y-3">
                        {(order.kind === 'extra_portals'
                            ? [
                                  'Pay by card here. Nothing else on your listing changes.',
                                  'Your home is sent to each portal straight away, usually live within a day.',
                                  'We email your receipt and tax invoice once it is paid.',
                              ]
                            : order.kind === 'success_fee'
                              ? [
                                    'Pay the fee by card here, or talk to your agency if you agreed to pay at settlement.',
                                    'We email your receipt and tax invoice once it is paid.',
                                ]
                              : nextSteps(order.listing_status, order.listing_missing)
                        ).map((step, i) => (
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
                    <div className="mt-5 flex flex-wrap gap-3">
                        {order.listing_status === 'draft' && order.listing_id && (
                            <Link
                                href={`/seller/listings/${order.listing_id}/edit`}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Finish your listing
                            </Link>
                        )}
                        <Link
                            href="/seller"
                            className={
                                order.listing_status === 'draft'
                                    ? 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-5 text-sm font-semibold'
                                    : 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white'
                            }
                        >
                            Back to my sale
                        </Link>
                    </div>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}

/** QA, 2 Jan 2027: "Listing on Allhomes (address)" with the portal's name in bold, so each line reads at a glance. */
export function OrderLine({ text }: { text: string }) {
    const m = text.match(/^Listing on (.+?) (\(.*\))$/);
    if (!m) {
        return <>{text}</>;
    }
    return (
        <>
            Listing on <strong>{m[1]}</strong> <span className="text-brand-muted">{m[2]}</span>
        </>
    );
}
