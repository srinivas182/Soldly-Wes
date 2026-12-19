import { router, useForm, usePage } from '@inertiajs/react';

import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';

export interface PayLaterPartnerRow {
    partner: 'property_credit' | 'campaignagent';
    name: string;
    website: string;
    enabled: boolean;
    has_key: boolean;
    application_url: string;
    fee_note: string;
    notify_email: string;
}

export interface PayLaterOrderRow {
    id: string;
    buyer: string;
    listing: string | null;
    amount_cents: number;
    partner: string;
    status: string | null;
    reference: string | null;
    notified: boolean;
    date: string;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const STATUS: Record<string, string> = { awaiting: 'Waiting for approval', approved: 'Approved', declined: 'Declined' };

/** Pay at settlement (Sprint 48.3): connect partners and confirm applications. */
export default function PayLaterPage({
    area,
    partners,
    orders,
}: {
    area: 'admin' | 'agency';
    partners: PayLaterPartnerRow[];
    orders: PayLaterOrderRow[];
}) {
    const { flash } = usePage<SharedData>().props;
    const base = area === 'admin' ? '/admin/pay-later' : '/agency/payments/pay-later';

    return (
        <BackOfficeShell area={area} title="Pay at settlement">
            <PageHeader
                title="Pay at settlement"
                description={
                    area === 'admin'
                        ? 'Let private sellers pay for SoldSolo packages at settlement through a partner. The seller chooses; we don’t recommend a lender.'
                        : 'Let your vendors pay for your packages at settlement through a partner. The vendor chooses; you don’t recommend a lender.'
                }
            />
            {area === 'admin' && <AdminMoneyTabs current="Pay at settlement" />}
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="mb-5 grid gap-5 lg:grid-cols-2">
                {partners.map((p) => (
                    <PartnerForm key={p.partner} partner={p} base={base} />
                ))}
            </div>
            <SectionCard title="Applications">
                {orders.length === 0 ? (
                    <p className="text-brand-muted text-sm">No one has chosen to pay at settlement yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {orders.map((o) => (
                            <OrderRow key={o.id} order={o} base={base} />
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

function PartnerForm({ partner, base }: { partner: PayLaterPartnerRow; base: string }) {
    const form = useForm({
        enabled: partner.enabled,
        integration_key: '',
        application_url: partner.application_url,
        fee_note: partner.fee_note,
        notify_email: partner.notify_email,
    });
    const errors = form.errors as Record<string, string>;

    return (
        <SectionCard title={partner.name}>
            <form
                className="grid gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`${base}/partners/${partner.partner}`, { preserveScroll: true, onSuccess: () => form.setData('integration_key', '') });
                }}
            >
                <p className="text-brand-muted text-xs">
                    Sign up with {partner.name} first (
                    <a href={partner.website} className="underline" target="_blank" rel="noreferrer">
                        {partner.website.replace('https://', '')}
                    </a>
                    ). They give you the link vendors apply on and, if they have one, an integration key.
                </p>
                <label className="text-sm font-medium">
                    Link vendors apply on
                    <input
                        type="url"
                        className={field}
                        value={form.data.application_url}
                        onChange={(e) => form.setData('application_url', e.target.value)}
                    />
                    {errors.application_url && <span className="text-tone-red-fg block text-xs">{errors.application_url}</span>}
                </label>
                <label className="text-sm font-medium">
                    The cost, in {partner.name}’s own words
                    <input
                        className={field}
                        placeholder="For example: a flat 6.9% fee, no interest, repaid at settlement"
                        value={form.data.fee_note}
                        onChange={(e) => form.setData('fee_note', e.target.value)}
                    />
                    {errors.fee_note && <span className="text-tone-red-fg block text-xs">{errors.fee_note}</span>}
                </label>
                <label className="text-sm font-medium">
                    Email for applications and settlement notices
                    <input
                        type="email"
                        className={field}
                        value={form.data.notify_email}
                        onChange={(e) => form.setData('notify_email', e.target.value)}
                    />
                    {errors.notify_email && <span className="text-tone-red-fg block text-xs">{errors.notify_email}</span>}
                </label>
                <label className="text-sm font-medium">
                    Integration key {partner.has_key && <span className="text-brand-muted font-normal">(saved; leave empty to keep it)</span>}
                    <input
                        type="password"
                        autoComplete="off"
                        className={field}
                        value={form.data.integration_key}
                        onChange={(e) => form.setData('integration_key', e.target.value)}
                    />
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked)} />
                    Offer {partner.name} at checkout
                </label>
                <div>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Save
                    </button>
                </div>
            </form>
        </SectionCard>
    );
}

function OrderRow({ order, base }: { order: PayLaterOrderRow; base: string }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-2 py-3">
            <span>
                <span className="font-medium">
                    {order.buyer} · {formatCents(order.amount_cents)}
                </span>
                <span className="text-brand-muted block text-xs">
                    {[
                        order.listing,
                        order.partner,
                        order.date,
                        order.reference ? `ref ${order.reference}` : null,
                        order.notified ? 'partner told of the sale or withdrawal' : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </span>
            </span>
            <span className="flex items-center gap-3">
                <span>{STATUS[order.status ?? ''] ?? order.status}</span>
                {order.status === 'awaiting' && (
                    <>
                        <button
                            type="button"
                            className="text-sm font-medium underline"
                            onClick={() => {
                                const reference = window.prompt(`${order.partner} approved it? Enter their reference:`);
                                if (reference) router.post(`${base}/orders/${order.id}/approve`, { reference }, { preserveScroll: true });
                            }}
                        >
                            Approved<span className="sr-only"> for {order.buyer}</span>
                        </button>
                        <button
                            type="button"
                            className="text-sm underline"
                            onClick={() => router.post(`${base}/orders/${order.id}/decline`, {}, { preserveScroll: true })}
                        >
                            Declined<span className="sr-only"> for {order.buyer}</span>
                        </button>
                    </>
                )}
            </span>
        </li>
    );
}
