import { Link } from '@inertiajs/react';
import { PhoneCall } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PrivateSellingTabs } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface PrivateNumberRow {
    listing: string;
    address: string;
    number: string;
    kind: string;
    status: string;
    minutes: number;
    minutes_limit: number;
    forwarded_minutes: number;
    texts: number;
    texts_limit: number | null;
    cost_usd: number;
}

const usd = (n: number) => `US$${n.toFixed(2)}`;

/** HQ → Private selling → Private numbers (Sprint 71.5): each private seller's number, this month's use and cost. */
export default function PrivateNumbers({
    numbers,
    total_usd,
    prices,
    packages,
}: {
    numbers: PrivateNumberRow[];
    total_usd: number;
    prices: { number_month: number; receive_minute: number; forward_minute: number; text_out: number; text_in: number };
    packages: { name: string; minutes: number; texts: number }[];
}) {
    return (
        <BackOfficeShell area="admin" title="Private numbers">
            <PageHeader
                title="Private numbers"
                description="Buyers call and text these numbers instead of the seller's own mobile. Use and cost are for this month, at Twilio's list prices."
            />
            <PrivateSellingTabs current="Private numbers" />

            <div className="mb-6 grid gap-4 md:grid-cols-2">
                <section className="border-brand-line rounded-2xl border bg-white p-5" aria-labelledby="limits">
                    <h2 id="limits" className="font-semibold">
                        Monthly limits by package
                    </h2>
                    <ul className="mt-2 text-sm">
                        {packages.map((p) => (
                            <li key={p.name}>
                                {p.name}: {p.minutes} minutes and {p.texts} texts
                            </li>
                        ))}
                    </ul>
                    <Link href="/admin/pricing" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                        Change them in Pricing
                    </Link>
                </section>
                <section className="border-brand-line rounded-2xl border bg-white p-5" aria-labelledby="prices">
                    <h2 id="prices" className="font-semibold">
                        Prices used
                    </h2>
                    <ul className="mt-2 text-sm">
                        <li>Number of its own: {usd(prices.number_month)} a month</li>
                        <li>
                            Calls: {usd(prices.receive_minute)} a minute received, {usd(prices.forward_minute)} a minute put through
                        </li>
                        <li>
                            Texts: {usd(prices.text_out)} sent, {usd(prices.text_in)} received
                        </li>
                    </ul>
                    <p className="mt-2 text-sm font-semibold">This month so far: {usd(total_usd)}</p>
                </section>
            </div>

            {numbers.length === 0 ? (
                <div className="border-brand-line rounded-2xl border bg-white">
                    <EmptyState icon={PhoneCall} title="No private numbers yet">
                        A private seller's number is set up when their listing goes live, once they have agreed to the Privacy Notice.
                    </EmptyState>
                </div>
            ) : (
                <div className="border-brand-line overflow-x-auto rounded-2xl border bg-white">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Private numbers and their use this month</caption>
                        <thead className="bg-brand-mint">
                            <tr>
                                <th scope="col" className="p-3">
                                    Listing
                                </th>
                                <th scope="col" className="p-3">
                                    Number
                                </th>
                                <th scope="col" className="p-3">
                                    Minutes
                                </th>
                                <th scope="col" className="p-3">
                                    Texts
                                </th>
                                <th scope="col" className="p-3 text-right">
                                    Cost
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-brand-line divide-y">
                            {numbers.map((n) => (
                                <tr key={n.listing + n.number}>
                                    <td className="p-3">{n.address}</td>
                                    <td className="p-3">
                                        {n.number}
                                        <span className="text-brand-muted block text-xs">
                                            {n.kind === 'dedicated' ? 'Calls and texts' : 'Shared number: calls only'}
                                            {n.status !== 'active' ? ', off' : ''}
                                        </span>
                                    </td>
                                    <td className="p-3">
                                        {n.minutes} of {n.minutes_limit}
                                        <span className="text-brand-muted block text-xs">{n.forwarded_minutes} put through to the seller</span>
                                    </td>
                                    <td className="p-3">{n.texts_limit === null ? n.texts : `${n.texts} of ${n.texts_limit}`}</td>
                                    <td className="p-3 text-right">{usd(n.cost_usd)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </BackOfficeShell>
    );
}
