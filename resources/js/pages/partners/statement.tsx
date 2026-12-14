import { Head } from '@inertiajs/react';

import { formatCentsExact } from '@/lib/money';

interface Props {
    number: string;
    date: string;
    status: string;
    rcti: boolean;
    recipient: { name: string; abn: string | null };
    supplier: { name: string; abn: string | null };
    lines: { agency: string; kind: string; date: string; base_cents: number; rate: number; amount_cents: number }[];
    total_cents: number;
    gst_cents: number;
}

/** A partner's payout statement (Sprint 40.3), printable. A recipient-created tax invoice when they're registered for GST. */
export default function PartnerStatementPage({ number, date, status, rcti, recipient, supplier, lines, total_cents, gst_cents }: Props) {
    const title = rcti ? 'Recipient-created tax invoice' : 'Referral commission statement';

    return (
        <main className="mx-auto max-w-3xl bg-white p-8 text-sm print:p-0">
            <Head title={`${title} ${number}`} />
            <div className="flex items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">{title}</h1>
                    <p>
                        {number} · {date}
                        {status !== 'paid' ? ` · ${status}` : ''}
                    </p>
                </div>
                <button type="button" onClick={() => window.print()} className="border-brand-line rounded-full border px-4 py-2 print:hidden">
                    Print or save as PDF
                </button>
            </div>
            <div className="mt-6 grid gap-4 sm:grid-cols-2">
                <div>
                    <p className="text-brand-muted text-xs uppercase">Supplier</p>
                    <p className="font-semibold">{supplier.name}</p>
                    {supplier.abn && <p>ABN {supplier.abn}</p>}
                </div>
                <div>
                    <p className="text-brand-muted text-xs uppercase">Recipient (issued by)</p>
                    <p className="font-semibold">{recipient.name}</p>
                    {recipient.abn && <p>ABN {recipient.abn}</p>}
                </div>
            </div>
            <table className="mt-6 w-full text-left">
                <thead className="border-b">
                    <tr>
                        <th className="py-2">Referred agency</th>
                        <th className="py-2">Paid</th>
                        <th className="py-2 text-right">Fee before GST</th>
                        <th className="py-2 text-right">Rate</th>
                        <th className="py-2 text-right">Commission</th>
                    </tr>
                </thead>
                <tbody>
                    {lines.map((l, i) => (
                        <tr key={i} className="border-b">
                            <td className="py-2">
                                {l.agency}
                                {l.kind === 'reversal' ? ' (refund)' : ''}
                            </td>
                            <td className="py-2">{l.date}</td>
                            <td className="py-2 text-right">{formatCentsExact(l.base_cents)}</td>
                            <td className="py-2 text-right">{l.rate}%</td>
                            <td className="py-2 text-right">{formatCentsExact(l.amount_cents)}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    {rcti && (
                        <tr>
                            <td colSpan={4} className="pt-3 text-right">
                                GST included
                            </td>
                            <td className="pt-3 text-right">{formatCentsExact(gst_cents)}</td>
                        </tr>
                    )}
                    <tr>
                        <td colSpan={4} className="pt-2 text-right font-bold">
                            Total paid
                        </td>
                        <td className="pt-2 text-right font-bold">{formatCentsExact(total_cents)}</td>
                    </tr>
                </tfoot>
            </table>
            {rcti && (
                <p className="text-brand-muted mt-6 text-xs">
                    The recipient and the supplier have agreed that the recipient issues tax invoices for these supplies, and the supplier won’t issue
                    its own.
                </p>
            )}
        </main>
    );
}
