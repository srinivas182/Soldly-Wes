import { router } from '@inertiajs/react';

import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact as formatCents } from '@/lib/money';

export interface PaymentsReportData {
    period: string;
    methods: { method: string; label: string; orders: number; cents: number }[];
    sre: { paid_cents: number; paid: number; refunded_cents: number; waiting: number; cancelled: number };
    attention: { kind: string; text: string }[];
}

function monthName(period: string): string {
    const [y, m] = period.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' });
}

/** HQ's payments for a month (Sprint 48.4): how sellers paid, what went to SRE, what needs a look. */
export default function PaymentsReport({ report, months }: { report: PaymentsReportData; months: string[] }) {
    const total = report.methods.reduce((sum, m) => sum + m.cents, 0);

    return (
        <BackOfficeShell area="admin" title="Payments report">
            <PageHeader
                title="Payments report"
                description="SoldSolo’s own packages by how they were paid, money sent to socialrealestate.ai through Stripe, and anything that needs a look."
                actions={
                    <span className="flex gap-4">
                        <a href="/admin/sre-payments" className="text-brand-green font-medium underline">
                            SRE payments
                        </a>
                        <a href="/admin/pay-later" className="text-brand-green font-medium underline">
                            Pay at settlement
                        </a>
                    </span>
                }
            />
            <AdminMoneyTabs current="Payments report" />
            <div className="mb-5 flex flex-wrap items-end gap-4">
                <label className="block w-full max-w-xs text-sm font-medium">
                    Month
                    <select
                        className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm"
                        value={report.period}
                        onChange={(e) => router.get('/admin/payments-report', { period: e.target.value })}
                    >
                        {months.map((m) => (
                            <option key={m} value={m}>
                                {monthName(m)}
                            </option>
                        ))}
                    </select>
                </label>
                {/* PAYM-01 (QA round 2): every payment in the chosen month, GST in its own column. */}
                <a
                    href={`/admin/payments-report.csv?period=${report.period}`}
                    className="border-brand-line rounded-lg border bg-white px-4 py-2 text-sm font-semibold"
                    download
                >
                    Download {monthName(report.period)} (CSV)
                </a>
            </div>
            {report.attention.length > 0 && (
                <SectionCard title={`Needs a look (${report.attention.length})`} className="mb-5">
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        {report.attention.map((a, i) => (
                            <li key={i}>{a.text}</li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title={`How sellers paid in ${monthName(report.period)}`}>
                    {report.methods.length === 0 ? (
                        <p className="text-brand-muted text-sm">No paid orders this month.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <caption className="sr-only">Orders by payment method</caption>
                            <thead>
                                <tr className="border-brand-line border-b text-left">
                                    <th scope="col" className="py-1">
                                        Method
                                    </th>
                                    <th scope="col" className="py-1 text-right">
                                        Orders
                                    </th>
                                    <th scope="col" className="py-1 text-right">
                                        Amount
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.methods.map((m) => (
                                    <tr key={m.method} className="border-brand-line border-b last:border-0">
                                        <th scope="row" className="py-1 text-left font-normal">
                                            {m.label}
                                        </th>
                                        <td className="py-1 text-right">{m.orders}</td>
                                        <td className="py-1 text-right">{formatCents(m.cents)}</td>
                                    </tr>
                                ))}
                                <tr>
                                    <th scope="row" className="py-1 text-left">
                                        Total
                                    </th>
                                    <td />
                                    <td className="py-1 text-right font-semibold">{formatCents(total)}</td>
                                </tr>
                            </tbody>
                        </table>
                    )}
                </SectionCard>
                <SectionCard title="To socialrealestate.ai through Stripe">
                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt className="text-brand-muted">Paid ({report.sre.paid})</dt>
                            <dd className="text-lg font-bold">{formatCents(report.sre.paid_cents)}</dd>
                        </div>
                        <div>
                            <dt className="text-brand-muted">Refunded</dt>
                            <dd className="text-lg font-bold">{formatCents(report.sre.refunded_cents)}</dd>
                        </div>
                        <div>
                            <dt className="text-brand-muted">Waiting to be paid</dt>
                            <dd className="text-lg font-bold">{report.sre.waiting}</dd>
                        </div>
                        <div>
                            <dt className="text-brand-muted">Cancelled unpaid</dt>
                            <dd className="text-lg font-bold">{report.sre.cancelled}</dd>
                        </div>
                    </dl>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
