import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

import { SectionCard } from '@/components/soldly/section-card';

export interface PortalPriceRow {
    id?: number;
    portal_key: string;
    postcode_from: number | null;
    postcode_to: number | null;
    price_from: number | null;
    price_to: number | null;
    package_slug: string | null;
    amount_cents: number;
    note: string | null;
}

type Draft = {
    portal_key: string;
    postcode_from: string;
    postcode_to: string;
    price_from: string;
    price_to: string;
    package_slug: string;
    amount: string;
    note: string;
};

const toDraft = (r: PortalPriceRow): Draft => ({
    portal_key: r.portal_key,
    postcode_from: r.postcode_from?.toString() ?? '',
    postcode_to: r.postcode_to?.toString() ?? '',
    price_from: r.price_from?.toString() ?? '',
    price_to: r.price_to?.toString() ?? '',
    package_slug: r.package_slug ?? '',
    amount: (r.amount_cents / 100).toString(),
    note: r.note ?? '',
});
const num = (v: string) => (v.trim() === '' ? null : Number(v));
const cell = 'border-brand-line w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

/**
 * HQ's price table for extra portals (Sprint 71.3, Wes's minutes of 31 Dec 2026). A seller sees the price of the most
 * specific row that matches their postcode, asking price and package; with no match, HQ sets the price at approval.
 */
export function PortalPriceTable({
    prices,
    priceable,
    packages,
    gstPercent,
    canEdit,
}: {
    prices: PortalPriceRow[];
    priceable: { key: string; name: string }[];
    packages: { slug: string; name: string }[];
    gstPercent: number;
    canEdit: boolean;
}) {
    const form = useForm<{ rows: Draft[] }>({ rows: prices.map(toDraft) });
    const set = (i: number, patch: Partial<Draft>) =>
        form.setData(
            'rows',
            form.data.rows.map((r, j) => (j === i ? { ...r, ...patch } : r)),
        );
    const add = () =>
        form.setData('rows', [
            ...form.data.rows,
            {
                portal_key: priceable[0]?.key ?? 'domain',
                postcode_from: '',
                postcode_to: '',
                price_from: '',
                price_to: '',
                package_slug: '',
                amount: '',
                note: '',
            },
        ]);
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            rows: d.rows.map((r) => ({
                portal_key: r.portal_key,
                postcode_from: num(r.postcode_from),
                postcode_to: num(r.postcode_to),
                price_from: num(r.price_from),
                price_to: num(r.price_to),
                package_slug: r.package_slug || null,
                amount_cents: r.amount.trim() === '' ? null : Math.round(Number(r.amount) * 100),
                note: r.note || null,
            })),
        }));
        form.put('/admin/private-selling/portal-prices', { preserveScroll: true });
    };
    const errors = form.errors as Record<string, string>;

    return (
        <SectionCard title="Extra portal prices">
            <form onSubmit={save} className="space-y-3">
                <p className="text-brand-muted text-sm">
                    socialrealestate.ai and realestate.com.au come with every package. Sellers pay for these extra portals, priced before GST (
                    {gstPercent}% is added). Leave a box empty to mean any: a row with no postcodes covers all of Australia. The most specific row
                    that matches wins; with none, you set the price when you approve the listing.
                </p>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[760px] text-sm">
                        <thead>
                            <tr className="text-brand-muted text-left">
                                <th className="pb-1 font-medium">Portal</th>
                                <th className="pb-1 font-medium">Postcodes</th>
                                <th className="pb-1 font-medium">Asking price ($)</th>
                                <th className="pb-1 font-medium">Package</th>
                                <th className="pb-1 font-medium">Price before GST ($)</th>
                                <th className="pb-1 font-medium">Note</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {form.data.rows.map((r, i) => (
                                <tr key={i} className="align-top">
                                    <td className="py-1 pr-2">
                                        <select
                                            aria-label="Portal"
                                            className={cell}
                                            value={r.portal_key}
                                            disabled={!canEdit}
                                            onChange={(e) => set(i, { portal_key: e.target.value })}
                                        >
                                            {priceable.map((p) => (
                                                <option key={p.key} value={p.key}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                    </td>
                                    <td className="py-1 pr-2">
                                        <div className="flex gap-1">
                                            <input
                                                aria-label="First postcode"
                                                inputMode="numeric"
                                                className={cell}
                                                placeholder="Any"
                                                value={r.postcode_from}
                                                disabled={!canEdit}
                                                onChange={(e) => set(i, { postcode_from: e.target.value })}
                                            />
                                            <input
                                                aria-label="Last postcode"
                                                inputMode="numeric"
                                                className={cell}
                                                placeholder="Any"
                                                value={r.postcode_to}
                                                disabled={!canEdit}
                                                onChange={(e) => set(i, { postcode_to: e.target.value })}
                                            />
                                        </div>
                                    </td>
                                    <td className="py-1 pr-2">
                                        <div className="flex gap-1">
                                            <input
                                                aria-label="Lowest asking price"
                                                inputMode="numeric"
                                                className={cell}
                                                placeholder="Any"
                                                value={r.price_from}
                                                disabled={!canEdit}
                                                onChange={(e) => set(i, { price_from: e.target.value })}
                                            />
                                            <input
                                                aria-label="Highest asking price"
                                                inputMode="numeric"
                                                className={cell}
                                                placeholder="Any"
                                                value={r.price_to}
                                                disabled={!canEdit}
                                                onChange={(e) => set(i, { price_to: e.target.value })}
                                            />
                                        </div>
                                    </td>
                                    <td className="py-1 pr-2">
                                        <select
                                            aria-label="Package"
                                            className={cell}
                                            value={r.package_slug}
                                            disabled={!canEdit}
                                            onChange={(e) => set(i, { package_slug: e.target.value })}
                                        >
                                            <option value="">Any package</option>
                                            {packages.map((p) => (
                                                <option key={p.slug} value={p.slug}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                    </td>
                                    <td className="py-1 pr-2">
                                        <input
                                            aria-label="Price before GST"
                                            inputMode="decimal"
                                            className={cell}
                                            value={r.amount}
                                            disabled={!canEdit}
                                            onChange={(e) => set(i, { amount: e.target.value })}
                                        />
                                        {errors[`rows.${i}.amount_cents`] && (
                                            <span className="text-tone-red-fg text-xs" role="alert">
                                                {errors[`rows.${i}.amount_cents`]}
                                            </span>
                                        )}
                                    </td>
                                    <td className="py-1 pr-2">
                                        <input
                                            aria-label="Note"
                                            className={cell}
                                            value={r.note}
                                            disabled={!canEdit}
                                            onChange={(e) => set(i, { note: e.target.value })}
                                        />
                                    </td>
                                    <td className="py-1">
                                        {canEdit && (
                                            <button
                                                type="button"
                                                aria-label="Remove this row"
                                                className="hover:bg-tone-red-bg inline-flex size-9 items-center justify-center rounded-full"
                                                onClick={() =>
                                                    form.setData(
                                                        'rows',
                                                        form.data.rows.filter((_, j) => j !== i),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" aria-hidden="true" />
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {form.data.rows.length === 0 && (
                    <p className="text-brand-muted text-sm">No prices yet: you set each one when you approve a listing.</p>
                )}
                {canEdit && (
                    <div className="flex flex-wrap gap-3">
                        <button
                            type="button"
                            onClick={add}
                            className="border-brand-line inline-flex min-h-11 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold"
                        >
                            <Plus className="size-4" aria-hidden="true" /> Add a price
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Save prices
                        </button>
                        {form.recentlySuccessful && (
                            <span role="status" className="text-tone-green-fg self-center text-sm">
                                Saved.
                            </span>
                        )}
                    </div>
                )}
            </form>
        </SectionCard>
    );
}
