import { Receipt } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { PageNote, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

interface ReceiptsProps {
    orders: {
        id: string;
        paid_at: string | null;
        status: string;
        listing: string | null;
        description: string;
        total_cents: number;
        refunded_cents: number;
        documents: { id: string; number: string; title: string }[];
    }[];
}

/** Every payment the seller has made, with its tax invoice and any adjustment notes. */
export default function Receipts({ orders }: ReceiptsProps) {
    const paid = orders.reduce((sum, o) => sum + o.total_cents, 0);
    const refunded = orders.reduce((sum, o) => sum + o.refunded_cents, 0);
    return (
        <BackOfficeShell area="seller" title="Receipts">
            <PageHeader
                title="Receipts and tax invoices"
                description="Every payment for your sale, with a tax invoice you can download for your records or your accountant."
            />
            {orders.length > 0 && (
                <StatStrip
                    stats={[
                        { label: 'Payments', value: orders.length },
                        { label: 'Paid in all', value: formatCentsExact(paid) },
                        { label: 'Refunded', value: formatCentsExact(refunded) },
                        { label: 'Invoices', value: orders.reduce((n, o) => n + o.documents.length, 0) },
                    ]}
                />
            )}
            <SectionCard title="Payments">
                {orders.length === 0 ? (
                    <EmptyState icon={Receipt} title="No payments yet">
                        Your receipts and tax invoices appear here after you choose a package.
                    </EmptyState>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {orders.map((o) => (
                            <li key={o.id} className="py-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">{o.description}</p>
                                        <p className="text-brand-muted text-sm">
                                            {o.listing}
                                            {o.paid_at
                                                ? ` · ${new Date(o.paid_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}`
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-semibold">{formatCentsExact(o.total_cents)}</p>
                                        {o.refunded_cents > 0 && <StatusBadge tone="gray">Refunded {formatCentsExact(o.refunded_cents)}</StatusBadge>}
                                    </div>
                                </div>
                                <div className="mt-2 flex flex-wrap gap-4">
                                    {o.documents.map((d) => (
                                        <a
                                            key={d.id}
                                            href={`/invoices/${d.id}/pdf`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="text-brand-green text-sm font-medium underline"
                                            aria-label={`Download ${d.title.toLowerCase()} ${d.number} (opens in a new tab)`}
                                        >
                                            {d.title} {d.number}
                                        </a>
                                    ))}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            <PageNote>
                A question about a payment? Send a message from your{' '}
                <a href="/seller/inbox" className="text-brand-green font-medium underline">
                    inbox
                </a>{' '}
                and your agency will reply.
            </PageNote>
        </BackOfficeShell>
    );
}
