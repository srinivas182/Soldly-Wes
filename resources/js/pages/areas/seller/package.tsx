import { router, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { PackageChannels } from '@/components/soldly/package-channels';
import { PageHeader } from '@/components/soldly/page-header';
import { InclGst, SELLER_PRICES_NOTE, packageLines, useSellerPrice } from '@/components/soldly/price-cards';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

interface Pkg {
    included?: string[];
    /** Sprint 15C.4: the agency's fee when the home sells, in words. */
    success_fee?: string | null;
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    channels?: string[];
    available?: boolean;
    plus_gst?: boolean;
    charge_cents?: number;
}

/** What the seller pays for a package: Soldly's own add GST on top (Sprint 38.6). */
const charge = (p: { price_cents: number; charge_cents?: number }) => p.charge_cents ?? p.price_cents;

interface PackageProps {
    listing: { id: string; address: string; first?: boolean };
    packages: Pkg[];
    addons: Pkg[];
    current: { slug: string; name: string; price_cents: number; charge_cents?: number } | null;
    boughtAddons: string[];
    seller: string | null;
    canPay: boolean;
    cancelled: boolean;
    refundPolicy?: string;
    member?: { percent: number; member: boolean; join_url: string } | null;
    /** Sprint 48.3: pay at settlement through a partner the seller of the package connected. */
    payLater?: { partner: string; name: string; fee: string }[];
}

interface Quote {
    label: string;
    discount_cents: number;
    total_cents: number;
}

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Choose a package (or upgrade, paying the difference) and add-ons, then pay on Stripe. */
export default function ChoosePackage({
    listing,
    packages,
    addons,
    current,
    boughtAddons,
    seller,
    canPay,
    cancelled,
    refundPolicy,
    member = null,
    payLater = [],
}: PackageProps) {
    const sellerPrice = useSellerPrice();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const upgrades = packages.filter((p) => !current || p.price_cents > current.price_cents);
    // Sprint 75.2: "Upgrade" on My sale opens this page with that package picked (?package=slug).
    const [chosen, setChosen] = useState<string | null>(() => {
        const wanted = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('package') : null;
        if (wanted && packages.some((p) => p.slug === wanted && (!current || p.price_cents > current.price_cents))) {
            return wanted;
        }
        return current ? null : (packages.find((p) => p.highlighted)?.slug ?? packages[0]?.slug ?? null);
    });
    // Sprint 71.11: "Add more calls and texts" links here with ?addon=… ticked.
    const [extras, setExtras] = useState<string[]>(() => {
        if (typeof window === 'undefined') return [];
        const wanted = new URLSearchParams(window.location.search).get('addon');
        return wanted && addons.some((a) => a.slug === wanted) ? [wanted] : [];
    });
    const [promo, setPromo] = useState('');
    const [quote, setQuote] = useState<Quote | null>(null);
    const [promoError, setPromoError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [payWith, setPayWith] = useState('card');
    const [feeOk, setFeeOk] = useState(false);
    const fee = packages.find((p) => p.slug === chosen)?.success_fee ?? null;

    const subtotal = useMemo(() => {
        const pkg = packages.find((p) => p.slug === chosen);
        const packagePart = pkg ? charge(pkg) - (current ? charge(current) : 0) : 0;
        return packagePart + addons.filter((a) => extras.includes(a.slug)).reduce((sum, a) => sum + charge(a), 0);
    }, [chosen, extras, packages, addons, current]);
    const memberDiscount = member?.member ? Math.round((subtotal * member.percent) / 100) : 0;
    const total = quote ? quote.total_cents : subtotal - memberDiscount;
    const choice = { package: chosen, addons: extras };

    const applyPromo = async () => {
        setPromoError(null);
        setQuote(null);
        const response = await fetch(`/seller/listings/${listing.id}/quote`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
            body: JSON.stringify({ ...choice, promo_code: promo }),
        });
        const json = await response.json();
        if (response.ok) {
            setQuote(json as Quote);
        } else {
            setPromoError((json.errors?.promo_code ?? json.errors?.package ?? ['That promo code is not valid.'])[0]);
        }
    };

    const pay = () =>
        router.post(
            `/seller/listings/${listing.id}/checkout`,
            { ...choice, promo_code: quote ? promo : null, pay_with: payWith, success_fee_ok: feeOk },
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    const changeChoice = (fn: () => void) => {
        fn();
        setQuote(null);
    };

    return (
        <BackOfficeShell area="seller" title="Choose your package">
            <PageHeader
                title={current ? 'Upgrade or add extras' : 'Choose your package'}
                description={`${listing.address}. ${SELLER_PRICES_NOTE} No surcharges.${seller ? ` Paid to ${seller}.` : ''}`}
            />
            {cancelled && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Payment cancelled. Nothing was charged; choose again whenever you are ready.
                </p>
            )}
            {current && <p className="mb-4">You are on the {current.name} package. Moving to a bigger package costs only the difference.</p>}
            {!current && packages.length === 0 && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    {seller ?? 'This agency'} doesn’t sell private-sale packages. Please contact them about selling your home.
                </p>
            )}

            {upgrades.length > 0 && (
                <fieldset className="mb-6">
                    <legend className="mb-3 text-lg font-semibold">{current ? 'Bigger packages' : 'Packages'}</legend>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        {upgrades.map((p) => {
                            const price = p.price_cents - (current?.price_cents ?? 0);
                            return (
                                <label
                                    key={p.slug}
                                    className={`flex cursor-pointer flex-col rounded-2xl border bg-white p-5 ${chosen === p.slug ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                                >
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="font-semibold">{p.name}</span>
                                        <input
                                            type="radio"
                                            name="package"
                                            className="size-4"
                                            checked={chosen === p.slug}
                                            onChange={() => changeChoice(() => setChosen(p.slug))}
                                        />
                                    </span>
                                    {p.highlighted && <span className="text-brand-green text-xs font-semibold">Most popular</span>}
                                    <span className="mt-2 text-2xl font-bold">
                                        {price === 0 ? 'Free' : formatCentsExact(sellerPrice(price, p.plus_gst))}
                                        <InclGst show={p.plus_gst && price > 0} />
                                    </span>
                                    <span className="text-brand-muted text-sm">{current ? 'to upgrade' : p.billing_note}</span>
                                    <span className="text-brand-muted mt-2 text-sm">{p.summary}</span>
                                    <PackageChannels channels={p.channels} className="mt-2" />
                                    <ul className="mt-3 space-y-1 text-sm">
                                        {packageLines(p).map((f) => (
                                            <li key={f} className="flex gap-1.5">
                                                <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                                {f}
                                            </li>
                                        ))}
                                    </ul>
                                </label>
                            );
                        })}
                    </div>
                    {current && (
                        <button type="button" className="mt-3 text-sm underline" onClick={() => changeChoice(() => setChosen(null))}>
                            Stay on {current.name}
                        </button>
                    )}
                </fieldset>
            )}

            {addons.length > 0 && (
                <SectionCard title="Add-ons">
                    <ul className="space-y-3">
                        {addons.map((a) => {
                            const owned = boughtAddons.includes(a.slug);
                            const soon = a.available === false;
                            return (
                                <li key={a.slug}>
                                    <label className={`flex items-start gap-3 ${owned || soon ? 'opacity-60' : 'cursor-pointer'}`}>
                                        <input
                                            type="checkbox"
                                            className="mt-1 size-4"
                                            disabled={owned || soon}
                                            checked={owned || extras.includes(a.slug)}
                                            onChange={(e) =>
                                                changeChoice(() =>
                                                    setExtras(e.target.checked ? [...extras, a.slug] : extras.filter((s) => s !== a.slug)),
                                                )
                                            }
                                        />
                                        <span className="flex-1">
                                            <span className="font-medium">{a.name}</span> · {formatCentsExact(sellerPrice(a.price_cents, a.plus_gst))}
                                            <InclGst show={a.plus_gst} />
                                            {owned && <span className="text-brand-green text-sm"> · already yours</span>}
                                            {soon && !owned && <span className="text-brand-muted text-sm"> · available soon</span>}
                                            <span className="text-brand-muted block text-sm">{a.summary}</span>
                                        </span>
                                    </label>
                                </li>
                            );
                        })}
                    </ul>
                </SectionCard>
            )}

            <div className="border-brand-line mt-6 rounded-2xl border bg-white p-5">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="flex-1">
                        <label htmlFor="promo" className="font-medium">
                            Promo code
                        </label>
                        <input
                            id="promo"
                            className="border-brand-line mt-1.5 block w-full rounded-xl border px-4 py-2.5 font-mono uppercase"
                            value={promo}
                            onChange={(e) => changeChoice(() => setPromo(e.target.value))}
                        />
                    </div>
                    <button
                        type="button"
                        className="border-brand-line min-h-11 rounded-full border px-5 text-sm font-semibold"
                        disabled={promo.trim() === '' || subtotal === 0}
                        onClick={applyPromo}
                    >
                        Apply
                    </button>
                </div>
                <InputError message={promoError ?? undefined} className="mt-1" />
                {quote && (
                    <p role="status" className="text-tone-green-fg mt-2 text-sm">
                        {quote.label}: you save {formatCentsExact(quote.discount_cents)}.
                    </p>
                )}
                {member && !quote && subtotal > 0 && (
                    <p className="mt-2 text-sm">
                        {member.member ? (
                            <span className="text-tone-green-fg">socialrealestate.ai member price: you save {formatCentsExact(memberDiscount)}.</span>
                        ) : (
                            <>
                                socialrealestate.ai members pay {member.percent}% less.{' '}
                                <a href={member.join_url} className="text-brand-green font-semibold underline">
                                    Join socialrealestate.ai
                                </a>
                            </>
                        )}
                    </p>
                )}
                {payLater.length > 0 && total > 0 && (
                    <fieldset className="mt-4 text-sm">
                        <legend className="font-medium">How would you like to pay?</legend>
                        <label className="mt-2 flex items-start gap-2">
                            <input type="radio" name="pay-with" checked={payWith === 'card'} onChange={() => setPayWith('card')} className="mt-1" />
                            <span>Pay now by card</span>
                        </label>
                        {payLater.map((p) => (
                            <label key={p.partner} className="mt-2 flex items-start gap-2">
                                <input
                                    type="radio"
                                    name="pay-with"
                                    checked={payWith === p.partner}
                                    onChange={() => setPayWith(p.partner)}
                                    className="mt-1"
                                />
                                <span>
                                    Pay at settlement with {p.name}
                                    <span className="text-brand-muted block text-xs">
                                        {p.fee} You apply on {p.name}’s own form, and repay at settlement, if the home is withdrawn, or by {p.name}’s
                                        deadline, under their terms. We don’t recommend a lender or give credit advice.
                                    </span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                )}
                {fee && (
                    <label className="mt-4 flex items-start gap-2 text-sm">
                        <input type="checkbox" className="mt-1" checked={feeOk} onChange={(e) => setFeeOk(e.target.checked)} />
                        <span>
                            I agree to the success fee: {fee}. It is paid to {seller ?? 'the agency'} only if the home sells.
                        </span>
                    </label>
                )}
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p className="text-xl font-bold">
                        Total {formatCentsExact(total)} <span className="text-brand-muted text-sm font-normal">inc GST</span>
                    </p>
                    <button
                        type="button"
                        onClick={pay}
                        disabled={busy || (chosen === null && extras.length === 0) || (!canPay && total > 0) || (fee !== null && !feeOk)}
                        className="bg-brand-ink min-h-12 rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        {total === 0 ? 'Confirm' : payWith === 'card' ? 'Pay securely' : 'Apply to pay at settlement'}
                    </button>
                </div>
                <InputError message={errors.package ?? errors.addons ?? errors.promo_code ?? errors.success_fee_ok} className="mt-2" />
                {!canPay && total > 0 && <p className="text-tone-orange-fg mt-2 text-sm">{seller} is not taking card payments yet.</p>}
                {listing.first && (
                    <p className="mt-3 text-sm">
                        After you pay, a finished listing goes straight to a licensed agent to check. If anything is still missing, finish it and
                        choose "Submit for approval".
                    </p>
                )}
                {refundPolicy && <p className="mt-3 text-sm">Refunds: {refundPolicy}</p>}
                <p className="text-brand-muted mt-1 text-xs">Payments are handled by Stripe. Your card details are never stored by SoldSolo.</p>
            </div>
        </BackOfficeShell>
    );
}
