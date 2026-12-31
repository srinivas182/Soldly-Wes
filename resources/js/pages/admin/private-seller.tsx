import { Link } from '@inertiajs/react';
import { ArrowLeft, Mail, Phone } from 'lucide-react';

import { PrivateSellingTabs, StatusPill, when } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';

export interface PrivateSellerProps {
    seller: { id: number; name: string; email: string; phone: string | null; joined: string | null };
    listings: {
        id: number;
        public_id: string;
        address: string;
        status: string;
        package: string | null;
        created: string | null;
        enquiries: number;
        unanswered: number;
    }[];
    orders: { id: string; kind: string; status: string; total_cents: number; refunded_cents: number; created: string | null }[];
    assisted: { id: number; address: string; suburb: string; status: string; agencies: string[]; received: string | null }[];
    questions: { id: number; message: string; status: string; received: string | null }[];
}

const ORDER_STATUS: Record<string, string> = {
    paid: 'Paid',
    partly_refunded: 'Partly refunded',
    refunded: 'Refunded',
    pending: 'Not paid yet',
    free: 'Free',
    cancelled: 'Cancelled',
};

function Block({ id, title, empty, count, children }: { id: string; title: string; empty: string; count: number; children: React.ReactNode }) {
    return (
        <section aria-labelledby={id} className="border-brand-line rounded-2xl border bg-white p-5">
            <h2 id={id} className="text-lg font-bold">
                {title}
            </h2>
            {count === 0 ? <p className="text-brand-muted mt-2">{empty}</p> : children}
        </section>
    );
}

/** HQ → Private selling → one seller (Sprint 69.6): everything about them on one page, so staff never hunt. */
export default function PrivateSeller({ seller, listings, orders, assisted, questions }: PrivateSellerProps) {
    return (
        <BackOfficeShell area="admin" title={seller.name}>
            <Link
                href="/admin/private-selling/sellers"
                className="text-brand-green mb-3 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold"
            >
                <ArrowLeft className="size-4" aria-hidden="true" />
                All private sellers
            </Link>
            <PageHeader title={seller.name} description={`Selling with us since ${when(seller.joined)}.`} />
            <PrivateSellingTabs current="Sellers" />

            <div className="mb-5 flex flex-wrap gap-3">
                <a
                    href={`mailto:${seller.email}`}
                    className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-4 text-sm font-semibold"
                >
                    <Mail className="size-4" aria-hidden="true" />
                    Email {seller.email}
                </a>
                {seller.phone && (
                    <a
                        href={`tel:${seller.phone}`}
                        className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-4 text-sm font-semibold"
                    >
                        <Phone className="size-4" aria-hidden="true" />
                        Call {seller.phone}
                    </a>
                )}
            </div>

            <div className="grid gap-5 lg:grid-cols-2">
                <Block id="listings-title" title="Listings" empty="No listings." count={listings.length}>
                    <ul className="divide-brand-line mt-2 divide-y">
                        {listings.map((l) => (
                            <li key={l.id} className="py-3">
                                <Link href={`/admin/listings?q=${l.public_id}`} className="font-semibold underline">
                                    {l.address}
                                </Link>
                                <p className="text-brand-muted text-sm">
                                    {l.status}
                                    {l.package ? `, ${l.package}` : ', no package yet'}. Started {when(l.created)}.
                                </p>
                                <p className="text-sm">
                                    {l.enquiries === 1 ? '1 buyer enquiry' : `${l.enquiries} buyer enquiries`}
                                    {l.unanswered > 0 && <span className="font-semibold text-red-800">, {l.unanswered} not answered</span>}
                                </p>
                            </li>
                        ))}
                    </ul>
                </Block>

                <Block id="orders-title" title="Payments" empty="No payments yet." count={orders.length}>
                    <ul className="divide-brand-line mt-2 divide-y">
                        {orders.map((o) => (
                            <li key={o.id} className="flex flex-wrap items-baseline justify-between gap-2 py-3">
                                <span>
                                    <span className="block font-semibold">{formatPrice(o.total_cents)}</span>
                                    <span className="text-brand-muted text-sm">
                                        {o.kind === 'seller_package'
                                            ? 'Package'
                                            : o.kind === 'success_fee'
                                              ? 'Pay at settlement'
                                              : o.kind === 'extra_portals'
                                                ? 'Extra portals'
                                                : 'Other'}
                                        , {when(o.created)}
                                    </span>
                                </span>
                                <span className="text-sm">
                                    {ORDER_STATUS[o.status] ?? o.status}
                                    {o.refunded_cents > 0 ? `, ${formatPrice(o.refunded_cents)} refunded` : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <Link href="/admin/billing" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                        Refund or check a payment in Billing
                    </Link>
                </Block>

                <Block id="assisted-title" title="Asked for an agent" empty="This seller hasn't asked for an agent." count={assisted.length}>
                    <ul className="divide-brand-line mt-2 divide-y">
                        {assisted.map((a) => (
                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                <span>
                                    <span className="block font-semibold">{a.address || a.suburb}</span>
                                    <span className="text-brand-muted text-sm">
                                        Asked {when(a.received)}
                                        {a.agencies.length > 0 ? `. Connected to ${a.agencies.join(', ')}.` : '.'}
                                    </span>
                                </span>
                                <StatusPill status={a.status} />
                            </li>
                        ))}
                    </ul>
                </Block>

                <Block id="questions-title" title="Questions they sent us" empty="No questions from this seller." count={questions.length}>
                    <ul className="divide-brand-line mt-2 divide-y">
                        {questions.map((q) => (
                            <li key={q.id} className="py-3">
                                <p className="text-brand-muted text-sm">{when(q.received)}</p>
                                <p>{q.message}</p>
                            </li>
                        ))}
                    </ul>
                    <Link href="/admin/enquiries?type=seller" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                        Reply in Questions
                    </Link>
                </Block>
            </div>
        </BackOfficeShell>
    );
}
