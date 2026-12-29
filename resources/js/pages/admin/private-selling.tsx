import { Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, ArrowRight, CheckCircle2 } from 'lucide-react';

import { PrivateSellingTabs } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';

interface AssistedRow {
    id: number;
    name: string;
    suburb: string;
    type: string | null;
    timing: string | null;
    status: string;
    received: string | null;
}

export interface PrivateSellingProps {
    open: boolean;
    /** Super admins open and close private selling (Sprint 69.5). */
    canSwitch?: boolean;
    counts: {
        live: number;
        awaiting: number;
        drafts: number;
        sold: number;
        orders_month: number;
        revenue_month_cents: number;
        assisted_open: number;
        nobody_yet: number;
        questions: number;
        unanswered: number;
        call_seller?: number;
    };
    needs: { label: string; href: string; tone: 'alert' | 'normal' }[];
    stages: { label: string; count: number }[];
    assisted: AssistedRow[];
    questions: { id: number; name: string; message: string; received: string | null }[];
}

/** Everything HQ does for private sellers (Sprint 69.5; own pages for sellers and assisted sellers in 69.6). */
const DESK: { label: string; href: string; text: string }[] = [
    { label: 'Sellers', href: '/admin/private-selling/sellers', text: 'Every private seller, with their whole story on one page.' },
    { label: 'Listings to check', href: '/admin/approvals', text: 'Approve new listings, or send them back with a reason.' },
    { label: 'Questions from home owners', href: '/admin/enquiries?type=seller', text: 'The contact form and website chat, sellers only.' },
    { label: 'Get Help tasks', href: '/admin/marketplace', text: 'Jobs sellers book with local agents.' },
    { label: 'Orders and refunds', href: '/admin/billing', text: 'Package payments, refunds and pay at settlement.' },
    { label: 'Portal publishing', href: '/admin/storefront/portals', text: 'HQ’s realestate.com.au and Domain accounts.' },
    { label: 'Packages and lead fee', href: '/admin/pricing', text: 'Seller packages and what agencies pay per lead.' },
];

const STATUS_TONE: Record<string, string> = {
    'No agency yet': 'bg-red-50 text-red-800',
    'Waiting for an agency': 'bg-amber-50 text-amber-900',
    'Agency connected': 'bg-brand-mint text-brand-green',
    Closed: 'bg-gray-100 text-gray-700',
};

const when = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';

function OpenSwitch({ open, canSwitch }: { open: boolean; canSwitch: boolean }) {
    const status = usePage<{ flash?: { status?: string } }>().props.flash?.status;
    const toggle = () => {
        const next = !open;
        const ask = next
            ? 'Open private selling? Home owners will see the private seller pages and can buy packages.'
            : 'Close private selling? The private seller pages are hidden and no new packages can be bought. Paid listings keep working.';
        if (window.confirm(ask)) router.put('/admin/private-selling/open', { open: next }, { preserveScroll: true });
    };

    return (
        <section
            aria-labelledby="open-title"
            className={cn(
                'mb-5 flex flex-wrap items-center gap-4 rounded-2xl border px-5 py-4',
                open ? 'border-brand-green bg-brand-mint' : 'border-amber-300 bg-amber-50',
            )}
        >
            <div className="flex-1">
                <h2 id="open-title" className="font-semibold">
                    {open ? 'Private selling is open' : 'Private selling is closed'}
                </h2>
                <p className="text-sm">
                    {open
                        ? 'Home owners see the private seller pages, the Private sellers tab on Pricing and Why us, and can buy packages.'
                        : 'The private seller pages are hidden and no new packages can be bought. Paid listings and orders keep working.'}
                </p>
                {status === 'private-selling-opened' && <p className="mt-1 text-sm font-semibold">Opened. The website shows it now.</p>}
                {status === 'private-selling-closed' && <p className="mt-1 text-sm font-semibold">Closed. The website hides it now.</p>}
            </div>
            {canSwitch ? (
                <button
                    type="button"
                    onClick={toggle}
                    className={cn('min-h-11 rounded-full px-5 font-semibold', open ? 'border-brand-ink border bg-white' : 'bg-brand-ink text-white')}
                >
                    {open ? 'Close private selling' : 'Open private selling'}
                </button>
            ) : (
                <p className="text-brand-muted text-sm">A super admin can open or close it.</p>
            )}
        </section>
    );
}

export default function PrivateSelling({ open, canSwitch = false, counts, needs, stages, assisted, questions }: PrivateSellingProps) {
    const total = Math.max(
        1,
        stages.reduce((n, s) => n + s.count, 0),
    );

    return (
        <BackOfficeShell area="admin" title="Private selling desk">
            <PageHeader
                title="Private selling desk"
                description="Home owners who sell with us directly: their listings, questions, assisted sales and payments, in one place. Buyer enquiries go to the seller; you only see the ones left unanswered."
            />
            <PrivateSellingTabs current="Desk" />
            <OpenSwitch open={open} canSwitch={canSwitch} />

            <StatStrip
                stats={[
                    { label: 'Live listings', value: counts.live },
                    { label: 'Packages sold this month', value: counts.orders_month },
                    { label: 'Package revenue this month', value: formatCents(counts.revenue_month_cents) },
                    { label: 'Assisted sellers waiting', value: counts.assisted_open, tone: counts.nobody_yet > 0 ? 'alert' : 'normal' },
                ]}
            />

            <div className="grid gap-5 lg:grid-cols-[1.1fr_.9fr]">
                <section aria-labelledby="needs-title" className="border-brand-line rounded-2xl border bg-white p-5">
                    <h2 id="needs-title" className="text-lg font-bold">
                        Needs you now
                    </h2>
                    {needs.length === 0 ? (
                        <p className="text-brand-muted mt-3 flex items-center gap-2">
                            <CheckCircle2 className="text-brand-green size-5" aria-hidden="true" /> Nothing is waiting. Well done.
                        </p>
                    ) : (
                        <ul className="mt-3 space-y-2">
                            {needs.map((n) => (
                                <li key={n.label}>
                                    <Link
                                        href={n.href}
                                        className={cn(
                                            'flex min-h-12 items-center gap-3 rounded-xl px-4 py-2 font-medium',
                                            n.tone === 'alert' ? 'bg-red-50 text-red-900' : 'bg-brand-cream',
                                        )}
                                    >
                                        <AlertCircle className="size-5 shrink-0" aria-hidden="true" />
                                        <span className="flex-1">{n.label}</span>
                                        <ArrowRight className="size-4" aria-hidden="true" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    <h3 className="mt-6 font-semibold">Where every private listing is</h3>
                    <div className="mt-3 flex h-3 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                        {stages.map((s, i) => (
                            <span
                                key={s.label}
                                style={{ width: `${(s.count / total) * 100}%` }}
                                className={['bg-gray-300', 'bg-amber-400', 'bg-brand-green', 'bg-brand-ink'][i]}
                            />
                        ))}
                    </div>
                    <dl className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                        {stages.map((s, i) => (
                            <div key={s.label} className="flex items-center gap-2">
                                <span
                                    className={cn('size-2.5 rounded-full', ['bg-gray-300', 'bg-amber-400', 'bg-brand-green', 'bg-brand-ink'][i])}
                                    aria-hidden="true"
                                />
                                <dt className="text-brand-muted">{s.label}</dt>
                                <dd className="font-semibold">{s.count}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section aria-labelledby="desk-title" className="border-brand-line rounded-2xl border bg-white p-5">
                    <h2 id="desk-title" className="text-lg font-bold">
                        Everything for private sellers
                    </h2>
                    <ul className="divide-brand-line mt-2 divide-y">
                        {DESK.map((d) => (
                            <li key={d.label}>
                                <Link href={d.href} className="flex min-h-14 items-center gap-3 py-2">
                                    <span className="flex-1">
                                        <span className="block font-semibold">{d.label}</span>
                                        <span className="text-brand-muted block text-sm">{d.text}</span>
                                    </span>
                                    <ArrowRight className="text-brand-muted size-4" aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            <section aria-labelledby="assisted-title" className="border-brand-line mt-5 rounded-2xl border bg-white p-5">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="assisted-title" className="text-lg font-bold">
                        Assisted sellers
                    </h2>
                    <Link href="/admin/private-selling/assisted" className="text-brand-green text-sm font-semibold underline">
                        Open all assisted sellers
                    </Link>
                </div>
                {assisted.length === 0 ? (
                    <p className="text-brand-muted mt-3">No assisted sellers yet.</p>
                ) : (
                    <div className="mt-3 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-brand-muted">
                                <tr>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Seller
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Suburb
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Home
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Timing
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Received
                                    </th>
                                    <th scope="col" className="py-2 font-medium">
                                        Status
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-brand-line divide-y">
                                {assisted.map((a) => (
                                    <tr key={a.id}>
                                        <td className="py-2.5 pr-3 font-semibold">{a.name}</td>
                                        <td className="py-2.5 pr-3">{a.suburb}</td>
                                        <td className="py-2.5 pr-3 capitalize">{a.type ?? ''}</td>
                                        <td className="py-2.5 pr-3">{a.timing ?? ''}</td>
                                        <td className="py-2.5 pr-3">{when(a.received)}</td>
                                        <td className="py-2.5">
                                            <span
                                                className={cn(
                                                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                                                    STATUS_TONE[a.status] ?? 'bg-gray-100',
                                                )}
                                            >
                                                {a.status}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section aria-labelledby="questions-title" className="border-brand-line mt-5 rounded-2xl border bg-white p-5">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="questions-title" className="text-lg font-bold">
                        New questions from home owners
                    </h2>
                    <Link href="/admin/enquiries?type=seller" className="text-brand-green text-sm font-semibold underline">
                        Open all questions
                    </Link>
                </div>
                {questions.length === 0 ? (
                    <p className="text-brand-muted mt-3">No new questions.</p>
                ) : (
                    <ul className="divide-brand-line mt-2 divide-y">
                        {questions.map((q) => (
                            <li key={q.id} className="py-3">
                                <p className="font-semibold">
                                    {q.name} <span className="text-brand-muted text-sm font-normal">{when(q.received)}</span>
                                </p>
                                <p className="text-brand-muted">{q.message}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </BackOfficeShell>
    );
}
