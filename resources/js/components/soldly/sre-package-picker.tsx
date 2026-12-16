import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';

export interface SrePackageOption {
    id: string;
    name: string;
    price_cents: number;
    summary: string;
}

export interface SreListingPackages {
    packages: SrePackageOption[];
    orders: { id: number; name: string; price_cents: number; status: string; at: string | null }[];
    default: string | null;
    feed: boolean;
}

const money = (cents: number) => `$${(cents / 100).toLocaleString('en-AU', { minimumFractionDigits: cents % 100 === 0 ? 0 : 2 })}`;

/** SRE packages for a listing (Sprint 31.2): order one; socialrealestate.ai invoices the agent directly. */
export function SrePackagePicker({ sre, base }: { sre: SreListingPackages; base: string }) {
    const form = useForm({ package: sre.default ?? sre.packages[0]?.id ?? '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/sre-order`, { preserveScroll: true });
    };

    return (
        <section aria-labelledby="sre-packages-title" className="border-brand-line rounded-2xl border bg-white p-4">
            <h3 id="sre-packages-title" className="font-semibold">
                socialrealestate.ai packages
            </h3>
            {!sre.feed && (
                <p className="text-brand-muted mt-1 text-sm">
                    This listing isn't going to socialrealestate.ai: its package doesn't include it, or your agency's SRE feed is off.
                </p>
            )}
            {sre.orders.length > 0 && (
                <ul className="mt-2 space-y-1 text-sm">
                    {sre.orders.map((o) => (
                        <li key={o.id}>
                            {o.name} · {money(o.price_cents)} ·{' '}
                            {o.status === 'active'
                                ? 'Active'
                                : o.status === 'ordered'
                                  ? 'Ordered'
                                  : o.status === 'awaiting_payment'
                                    ? 'Waiting to be paid'
                                    : o.status === 'paid'
                                      ? 'Paid, sending to SRE'
                                      : o.status === 'cancelled'
                                        ? 'Cancelled'
                                        : o.status}
                        </li>
                    ))}
                </ul>
            )}
            {sre.packages.length > 0 && (
                <form onSubmit={submit} className="mt-3 space-y-2">
                    <fieldset>
                        <legend className="text-sm font-medium">Add a package</legend>
                        {sre.packages.map((p) => (
                            <label key={p.id} className="flex items-start gap-2 py-1 text-sm">
                                <input
                                    type="radio"
                                    name="sre-package"
                                    className="mt-1"
                                    checked={form.data.package === p.id}
                                    onChange={() => form.setData('package', p.id)}
                                />
                                <span>
                                    <span className="font-medium">
                                        {p.name} · {money(p.price_cents)}
                                    </span>
                                    {p.id === sre.default && <span className="text-brand-muted"> (your agency's default)</span>}
                                    <span className="text-brand-muted block">{p.summary}</span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                    <InputError message={(form.errors as Record<string, string | undefined>).package} />
                    <p className="text-brand-muted text-xs">socialrealestate.ai invoices you directly for packages.</p>
                    <button
                        type="submit"
                        disabled={form.processing || form.data.package === ''}
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        Order package
                    </button>
                </form>
            )}
        </section>
    );
}
