import { router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Statement {
    period: string;
    revenue: { kind: string; label: string; orders: number; total_cents: number; gst_cents: number }[];
    gross_cents: number;
    application_fees_cents: number;
    refunds_cents: number;
    refunds: number;
    gst_cents: number;
    stripe_fees_cents: number;
    net_cents: number;
    partners: { name: string; percent: number; cents: number }[];
    reconciliation: {
        stripe_available: boolean;
        stripe_charges_cents: number;
        soldsolo_orders_cents: number;
        difference_cents: number | null;
        payouts_cents: number;
        payouts: number;
    };
    generated_at: string;
    sent_at: string | null;
}

export interface PartnerStatementsProps {
    period: string;
    statement: Statement | null;
    periods: { period: string; generated_at: string; sent_at: string | null }[];
    settings: { partner_a_name: string; partner_a_email: string; partner_b_name: string; partner_b_email: string; split_a_percent: number };
}

const money = (cents: number) =>
    (cents < 0 ? '−$' : '$') + (Math.abs(cents) / 100).toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';

function Row({ label, cents, strong = false, note }: { label: string; cents: number; strong?: boolean; note?: string }) {
    return (
        <tr className="border-brand-line border-t">
            <th scope="row" className={`py-2 pr-3 text-left ${strong ? 'font-semibold' : 'font-normal'}`}>
                {label}
                {note && <span className="text-brand-muted block text-xs font-normal">{note}</span>}
            </th>
            <td className={`py-2 text-right tabular-nums ${strong ? 'font-semibold' : ''}`}>{money(cents)}</td>
        </tr>
    );
}

/** Admin → Partner revenue statement (Sprint 35.8). */
export default function PartnerStatements({ period, statement, periods, settings }: PartnerStatementsProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const form = useForm({ ...settings, split_a_percent: String(settings.split_a_percent) });
    const rec = statement?.reconciliation;

    return (
        <BackOfficeShell area="admin" title="Partner revenue statement">
            <PageHeader
                title="Partner revenue statement"
                description="SoldSolo's revenue each month and each partner's share, checked against Stripe. Worked out and emailed to both partners on the 2nd."
            />
            <AdminMoneyTabs current="Partner statements" />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="mb-5 flex flex-wrap items-end gap-3 text-sm">
                <label>
                    <span className="font-medium">Month</span>
                    <input
                        type="month"
                        className={field}
                        value={period}
                        onChange={(e) => e.target.value && router.get('/admin/partner-statements', { period: e.target.value })}
                    />
                </label>
                <button
                    type="button"
                    className={button}
                    onClick={() => router.post(`/admin/partner-statements/${period}`, {}, { preserveScroll: true })}
                >
                    {statement ? 'Work it out again' : 'Work it out'}
                </button>
                {statement && (
                    <>
                        <a href={`/admin/partner-statements/${period}.csv`} className={ghost}>
                            Download CSV
                        </a>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/admin/partner-statements/${period}/send`, {}, { preserveScroll: true })}
                        >
                            Email to both partners
                        </button>
                    </>
                )}
            </div>
            <div className="grid gap-5 lg:grid-cols-[1fr_22rem]">
                <SectionCard title={`Statement for ${period}`}>
                    {!statement ? (
                        <p className="text-brand-muted text-sm">Not worked out yet.</p>
                    ) : (
                        <>
                            <table className="w-full text-sm">
                                <caption className="sr-only">Partner revenue statement for {period}</caption>
                                <tbody>
                                    {statement.revenue.map((r) => (
                                        <Row key={r.kind} label={`${r.label} (${r.orders})`} cents={r.total_cents} note="Including GST" />
                                    ))}
                                    <Row label="Platform fees from agency sales" cents={statement.application_fees_cents} />
                                    <Row label={`Refunds (${statement.refunds})`} cents={-statement.refunds_cents} />
                                    <Row label="GST" cents={-statement.gst_cents} note="Owed to the ATO" />
                                    <Row label="Stripe fees" cents={-statement.stripe_fees_cents} />
                                    <Row label="Amount to share" cents={statement.net_cents} strong />
                                    {statement.partners.map((p) => (
                                        <Row key={p.name} label={`${p.name} (${p.percent}%)`} cents={p.cents} strong />
                                    ))}
                                </tbody>
                            </table>
                            {rec && (
                                <div className="mt-5 text-sm">
                                    <h3 className="font-semibold">Checked against Stripe</h3>
                                    {!rec.stripe_available ? (
                                        <p className="text-tone-red-fg mt-1">
                                            Stripe’s figures weren’t available, so Stripe fees and platform fees show as $0. Work it out again later.
                                        </p>
                                    ) : (
                                        <ul className="mt-1 space-y-1">
                                            <li>Charges in Stripe: {money(rec.stripe_charges_cents)}</li>
                                            <li>Orders in SoldSolo: {money(rec.soldsolo_orders_cents)}</li>
                                            <li className={rec.difference_cents ? 'text-tone-red-fg font-semibold' : ''}>
                                                Difference: {money(rec.difference_cents ?? 0)}
                                                {rec.difference_cents ? ' (look into this before relying on the figures)' : ' (they match)'}
                                            </li>
                                            <li>
                                                Payouts to the bank: {money(rec.payouts_cents)} ({rec.payouts})
                                            </li>
                                        </ul>
                                    )}
                                </div>
                            )}
                            <p className="text-brand-muted mt-4 text-xs">
                                Worked out {new Date(statement.generated_at).toLocaleString('en-AU')}
                                {statement.sent_at ? `, emailed ${new Date(statement.sent_at).toLocaleString('en-AU')}` : ''}. For the partners’
                                records; your accountant confirms the final figures.
                            </p>
                        </>
                    )}
                </SectionCard>
                <div className="space-y-5">
                    <SectionCard title="Partners">
                        <form
                            className="space-y-3 text-sm"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post('/admin/partner-statements/settings', { preserveScroll: true });
                            }}
                        >
                            {(['a', 'b'] as const).map((k) => (
                                <fieldset key={k} className="space-y-2">
                                    <legend className="font-semibold">Partner {k === 'a' ? 1 : 2}</legend>
                                    <label className="block">
                                        <span className="font-medium">Name</span>
                                        <input
                                            className={field}
                                            value={form.data[`partner_${k}_name`]}
                                            onChange={(e) => form.setData(`partner_${k}_name`, e.target.value)}
                                        />
                                    </label>
                                    <label className="block">
                                        <span className="font-medium">Email for the statement</span>
                                        <input
                                            type="email"
                                            className={field}
                                            value={form.data[`partner_${k}_email`]}
                                            onChange={(e) => form.setData(`partner_${k}_email`, e.target.value)}
                                        />
                                        <InputError message={form.errors[`partner_${k}_email`]} />
                                    </label>
                                </fieldset>
                            ))}
                            <label className="block">
                                <span className="font-medium">Partner 1’s share (%)</span>
                                <input
                                    inputMode="numeric"
                                    className={field}
                                    value={form.data.split_a_percent}
                                    onChange={(e) => form.setData('split_a_percent', e.target.value)}
                                />
                                <InputError message={form.errors.split_a_percent} />
                            </label>
                            <button type="submit" className={button} disabled={form.processing}>
                                Save
                            </button>
                        </form>
                    </SectionCard>
                    {periods.length > 0 && (
                        <SectionCard title="Earlier months">
                            <ul className="space-y-1 text-sm">
                                {periods.map((p) => (
                                    <li key={p.period}>
                                        <a href={`/admin/partner-statements?period=${p.period}`} className="underline">
                                            {p.period}
                                        </a>{' '}
                                        <span className="text-brand-muted">{p.sent_at ? '· emailed' : '· not emailed'}</span>
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                </div>
            </div>
        </BackOfficeShell>
    );
}
