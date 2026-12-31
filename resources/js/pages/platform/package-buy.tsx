import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { AddressCombobox, type AddressOption } from '@/components/soldly/address-combobox';
import { PackageChannels } from '@/components/soldly/package-channels';
import { EveryPackage, InclGst, SELLER_PRICES_NOTE, packageLines, useSellerPrice } from '@/components/soldly/price-cards';
import { SuburbInput } from '@/components/soldly/suburb-input';
import PlatformLayout from '@/layouts/platform-layout';
import { formatPrice } from '@/lib/money';

interface PackageOption {
    included?: string[];
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    channels?: string[];
    includes_sre?: boolean;
    plus_gst?: boolean;
    charge_cents?: number;
}

interface PackageBuyProps {
    packages: PackageOption[];
    chosen: string;
    /** Landlord packages, to rent out a home privately (Sprint 30.8). */
    rent?: boolean;
    agencies: { id: number; name: string }[];
    cancelled: boolean;
    /** Tools every private seller has (Sprint 47.0). */
    everyPackage?: { title: string; body: string }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block min-h-11 w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

async function fetchMainAddresses(query: string): Promise<AddressOption[]> {
    try {
        const response = await fetch(`/suggest/addresses?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
        return response.ok ? ((await response.json()) as { data: AddressOption[] }).data : [];
    } catch {
        return [];
    }
}

/**
 * Buy a package for your property (Sprint 30.3): the address first, then the package. Use it to list
 * the property yourself, or give it to any agent.
 */
export default function PackageBuy({ packages, chosen, rent = false, agencies, cancelled, everyPackage = [] }: PackageBuyProps) {
    const sellerPrice = useSellerPrice();
    const form = useForm({
        package: packages.some((p) => p.slug === chosen) ? chosen : (packages.find((p) => p.highlighted)?.slug ?? packages[0]?.slug ?? ''),
        street_address: '',
        place: '',
        agency: '' as string,
        promo_code: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    form.transform((d) => ({ ...d, agency: d.agency === '' ? null : Number(d.agency), promo_code: d.promo_code || null }));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/packages/buy');
    };
    const picked = packages.find((p) => p.slug === form.data.package);

    return (
        <PlatformLayout title={rent ? 'Rent out your property privately' : 'Buy a package for your property'}>
            <section className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">{rent ? 'Rent out your property privately' : 'Buy a package for your property'}</h1>
                <p className="text-brand-muted mt-2">
                    {rent
                        ? "Pay once for the property you're renting out, then list it yourself. It stays listed until it's leased. Use it within 12 months; it's refundable until the listing starts."
                        : "Pay once for the property you're selling. Then list it yourself, or give the package to any agent on our site to list it for you. It's yours for 12 months, and refundable until the listing starts."}
                </p>
                {cancelled && (
                    <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mt-5 rounded-2xl px-5 py-4 font-medium">
                        Payment cancelled. Nothing was charged.
                    </p>
                )}

                <form onSubmit={submit} className="mt-8 space-y-6" noValidate>
                    <fieldset className="border-brand-line space-y-4 rounded-2xl border bg-white p-5">
                        {/* Floated so it sits inside the card, not on its top border (retest 31 Dec 2026). */}
                        <legend className="float-left mb-1 w-full font-semibold">1. The property</legend>
                        <div className="clear-both text-sm font-medium">
                            <AddressCombobox
                                fetchSuggestions={fetchMainAddresses}
                                onSelect={(option) => {
                                    if (!option) return;
                                    form.setData((d) => ({
                                        ...d,
                                        street_address: option.street_address ?? d.street_address,
                                        place: `${option.suburb} ${option.state} ${option.postcode}`,
                                    }));
                                }}
                            />
                            <p className="text-brand-muted mt-1 font-normal">Start typing and pick the address, or fill in the boxes below.</p>
                        </div>
                        <label className="block text-sm font-medium">
                            Street address
                            <input
                                className={field}
                                value={form.data.street_address}
                                maxLength={160}
                                autoComplete="street-address"
                                onChange={(e) => form.setData('street_address', e.target.value)}
                            />
                            <InputError message={errors.street_address} />
                        </label>
                        <div>
                            <SuburbInput
                                label="Suburb and postcode"
                                labelClassName="block text-sm font-medium"
                                className={field}
                                value={form.data.place}
                                suggestUrl="/suggest/suburbs"
                                placeholder="For example, Manly NSW 2095"
                                onChange={(place) => form.setData('place', place)}
                            />
                            <InputError message={errors.place} />
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend className="mb-3 font-semibold">2. The package</legend>
                        <div className="grid gap-4 md:grid-cols-3">
                            {packages.map((p) => (
                                <label
                                    key={p.slug}
                                    className={`flex cursor-pointer flex-col rounded-2xl border bg-white p-5 ${form.data.package === p.slug ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                                >
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="text-lg font-bold">{p.name}</span>
                                        <input
                                            type="radio"
                                            name="package"
                                            className="size-4"
                                            checked={form.data.package === p.slug}
                                            onChange={() => form.setData('package', p.slug)}
                                        />
                                    </span>
                                    <span className="mt-2 text-2xl font-extrabold">
                                        {formatPrice(sellerPrice(p.price_cents, p.plus_gst))}
                                        <InclGst show={p.plus_gst} />
                                    </span>
                                    <span className="text-brand-muted text-sm">{p.billing_note}</span>
                                    <span className="text-brand-muted mt-2 text-sm">{p.summary}</span>
                                    <PackageChannels channels={p.channels} className="mt-2" />
                                    {p.includes_sre && <span className="text-brand-green mt-1 text-sm font-medium">Includes SRE FlexSale</span>}
                                    <ul className="mt-3 space-y-1 text-sm">
                                        {packageLines(p).map((f) => (
                                            <li key={f} className="flex gap-1.5">
                                                <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                                {f}
                                            </li>
                                        ))}
                                    </ul>
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.package} className="mt-2" />
                    </fieldset>
                    <EveryPackage items={everyPackage} />

                    {agencies.length > 0 && (
                        <label className="block text-sm font-medium">
                            Buying as
                            <select className={field} value={form.data.agency} onChange={(e) => form.setData('agency', e.target.value)}>
                                <option value="">Myself, for my own property</option>
                                {agencies.map((a) => (
                                    <option key={a.id} value={String(a.id)}>
                                        An agent at {a.name}, to launch a listing
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.agency} />
                        </label>
                    )}

                    <label className="block max-w-xs text-sm font-medium">
                        Promo code (optional)
                        <input
                            className={field}
                            value={form.data.promo_code}
                            maxLength={40}
                            onChange={(e) => form.setData('promo_code', e.target.value)}
                        />
                        <InputError message={errors.promo_code} />
                    </label>

                    <button
                        type="submit"
                        disabled={form.processing || !picked}
                        className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        {picked ? `Pay ${formatPrice(picked.charge_cents ?? picked.price_cents)}` : 'Choose a package'}
                    </button>
                    <p className="text-brand-muted text-xs">{SELLER_PRICES_NOTE} Payments are handled by Stripe.</p>
                </form>
            </section>
        </PlatformLayout>
    );
}
