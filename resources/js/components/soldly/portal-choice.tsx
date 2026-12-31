import { Check } from 'lucide-react';
import { useState } from 'react';

import { formatCentsExact } from '@/lib/money';

export interface PortalExtras {
    included: { key: string; name: string }[];
    optional: { key: string; name: string; cents: number | null; chosen: boolean }[];
    total_cents: number;
    to_quote: boolean;
    gst_percent: number;
    pending: { order: string; total_cents: number; portals: string[]; paid: boolean } | null;
}

const csrf = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/**
 * Where a private seller's home is listed (Sprint 71.3, Wes's minutes of 31 Dec 2026): socialrealestate.ai and
 * realestate.com.au come with every package; the other portals show their price first and are paid only after HQ
 * has checked the listing and confirmed the price.
 */
export function PortalChoice({ base, extras: initial, disabled }: { base: string; extras: PortalExtras; disabled?: boolean }) {
    const [extras, setExtras] = useState(initial);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const toggle = async (key: string) => {
        const chosen = extras.optional.filter((o) => (o.key === key ? !o.chosen : o.chosen)).map((o) => o.key);
        setSaving(true);
        setError(null);
        try {
            const res = await fetch(`${base}/extra-portals`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
                body: JSON.stringify({ portals: chosen }),
            });
            if (!res.ok) throw new Error();
            setExtras((await res.json()).portal_extras);
        } catch {
            setError('That didn’t save. Check your connection and try again.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <section aria-labelledby="portals-title" className="border-brand-line rounded-xl border bg-white p-4">
            <h3 id="portals-title" className="font-semibold">
                Where your home will be listed
            </h3>
            <ul className="mt-3 space-y-2">
                {extras.included.map((p) => (
                    <li key={p.key} className="bg-brand-mint/40 flex min-h-11 items-center justify-between gap-3 rounded-lg px-3">
                        <span className="flex items-center gap-2">
                            <Check className="text-brand-green size-4" aria-hidden="true" />
                            {p.name}
                        </span>
                        <span className="text-brand-green text-sm font-semibold">Included</span>
                    </li>
                ))}
                {extras.optional.map((p) => (
                    <li key={p.key}>
                        <label className="border-brand-line flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-lg border px-3">
                            <span className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={p.chosen}
                                    disabled={disabled || saving}
                                    onChange={() => void toggle(p.key)}
                                />
                                {p.name}
                            </span>
                            <span className="text-sm">{p.cents === null ? 'Price confirmed by us' : `+${formatCentsExact(p.cents)}`}</span>
                        </label>
                    </li>
                ))}
            </ul>
            {extras.optional.some((o) => o.chosen) && (
                <p className="text-brand-muted mt-3 text-sm" role="status">
                    {extras.total_cents > 0 && <>Extra: {formatCentsExact(extras.total_cents)}, plus GST. </>}
                    {extras.to_quote && 'We confirm any price not shown when we check your listing. '}
                    You pay only after we have checked your listing and confirmed the price.
                </p>
            )}
            {extras.pending && !extras.pending.paid && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mt-3 rounded-lg px-3 py-2 text-sm">
                    Price confirmed: {formatCentsExact(extras.pending.total_cents)}, including GST.{' '}
                    <a className="font-semibold underline" href={`/seller/orders/${extras.pending.order}`}>
                        Review and pay
                    </a>
                </p>
            )}
            {error && (
                <p className="text-tone-red-fg mt-2 text-sm" role="alert">
                    {error}
                </p>
            )}
        </section>
    );
}
