import { Link, useForm, usePage } from '@inertiajs/react';
import { HandCoins, ShieldCheck } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { emptyTerms, field, OfferTermsFields, type OfferTermsData } from '@/components/soldly/offer-terms';
import { SimplePage } from '@/components/soldly/simple-page';
import { TestMobileHint } from '@/components/soldly/test-mobile-hint';
import { type SharedData } from '@/types';

interface MakeOfferProps {
    listing: { address: string; url: string; price: string; sale_method: string | null; photo: string | null };
    closed: string | null;
    notices: {
        general: string;
        state: string | null;
        transparency: string;
        sealed: string | null;
        require_id: 'offer' | 'accept' | null;
        vendor_instruction?: string | null;
    };
    conditions: Record<string, string>;
    prefill: { name: string; email: string; phone: string; conveyancer?: string; mobile_confirmed?: boolean };
}

type OfferForm = OfferTermsData & { name: string; email: string; phone: string; code: string; understood: boolean; website: string };

/** "Make an offer": two minutes on a phone. The buyer's mobile is confirmed with a code. */
export default function MakeOffer({ listing, closed, notices, conditions, prefill }: MakeOfferProps) {
    const { flash } = usePage<SharedData & { flash: { code_sent?: string | null } }>().props;
    const form = useForm<OfferForm>({
        ...emptyTerms,
        buyer_names: [prefill.name],
        conveyancer: prefill.conveyancer ?? '',
        name: prefill.name,
        email: prefill.email,
        phone: prefill.phone,
        code: '',
        understood: false,
        website: '',
    });
    const code = useForm({ phone: '', email: '' });
    const codeSent = typeof flash.code_sent === 'string';
    // A signed-in buyer with a confirmed mobile needs no code, as long as they keep that mobile.
    const mobileConfirmed = prefill.mobile_confirmed === true && form.data.phone.replace(/\s/g, '') === prefill.phone.replace(/\s/g, '');

    const sendCode = () => {
        code.transform(() => ({ phone: form.data.phone, email: form.data.email }));
        code.post(`${listing.url}/offer-code`, { preserveScroll: true, preserveState: true });
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${listing.url}/offers`);
    };

    return (
        <SimplePage title={`Make an offer: ${listing.address}`}>
            <p className="text-sm">
                <Link href={listing.url} className="underline">
                    Back to the listing
                </Link>
            </p>
            <h1 className="mt-3 flex items-center gap-2 text-2xl font-bold">
                <HandCoins className="size-6" aria-hidden /> Make an offer
            </h1>
            <p className="mt-1 font-semibold">{listing.address}</p>
            <p className="text-brand-muted text-sm">
                {listing.price}
                {listing.sale_method ? ` · ${listing.sale_method}` : ''}
            </p>

            {closed ? (
                <p role="status" className="mt-6 rounded-xl bg-white p-4">
                    {closed}
                </p>
            ) : (
                <form onSubmit={submit} className="mt-6 grid gap-6" noValidate>
                    <section aria-labelledby="you-title" className="grid gap-4 rounded-2xl bg-white p-5">
                        <h2 id="you-title" className="text-lg font-semibold">
                            About you
                        </h2>
                        <label className="block text-sm font-medium">
                            Your name
                            <input
                                className={field}
                                autoComplete="name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                            <InputError message={form.errors.name} />
                        </label>
                        <label className="block text-sm font-medium">
                            Email
                            <input
                                type="email"
                                className={field}
                                autoComplete="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                            <InputError message={form.errors.email} />
                        </label>
                        <div className="grid gap-2">
                            <label className="block text-sm font-medium">
                                Mobile
                                <input
                                    type="tel"
                                    className={field}
                                    autoComplete="tel"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                />
                            </label>
                            <InputError message={form.errors.phone ?? code.errors.phone ?? code.errors.email} />
                            <TestMobileHint onUse={(m) => form.setData('phone', m)} />
                            {mobileConfirmed ? (
                                <p className="text-brand-muted text-sm">Your mobile is confirmed on your account, so no code is needed.</p>
                            ) : (
                                <>
                                    <button
                                        type="button"
                                        onClick={sendCode}
                                        disabled={code.processing || form.data.phone.trim() === ''}
                                        className="border-brand-line justify-self-start rounded-full border px-4 py-2 text-sm font-semibold disabled:opacity-60"
                                    >
                                        {codeSent ? 'Send the code again' : 'Text me a code'}
                                    </button>
                                    {codeSent && (
                                        <p role="status" className="text-sm">
                                            {flash.code_sent === 'email' ? 'We emailed you a 6-digit code.' : 'We texted you a 6-digit code.'}
                                        </p>
                                    )}
                                    <label className="block text-sm font-medium">
                                        6-digit code
                                        <input
                                            className={field}
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={6}
                                            value={form.data.code}
                                            onChange={(e) => form.setData('code', e.target.value.replace(/[^0-9]/g, ''))}
                                        />
                                        <InputError message={form.errors.code} />
                                    </label>
                                </>
                            )}
                        </div>
                        <input
                            type="text"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            className="hidden"
                            aria-hidden
                            value={form.data.website}
                            onChange={(e) => form.setData('website', e.target.value)}
                        />
                    </section>

                    <section aria-labelledby="offer-title" className="grid gap-4 rounded-2xl bg-white p-5">
                        <h2 id="offer-title" className="text-lg font-semibold">
                            Your offer
                        </h2>
                        <OfferTermsFields data={form.data} setData={form.setData} errors={form.errors} conditions={conditions} />
                    </section>

                    <section aria-labelledby="how-title" className="grid gap-3 rounded-2xl bg-white p-5 text-sm">
                        <h2 id="how-title" className="flex items-center gap-2 text-lg font-semibold">
                            <ShieldCheck className="size-5" aria-hidden /> How offers work
                        </h2>
                        <p>{notices.general}</p>
                        {notices.state && <p>{notices.state}</p>}
                        <p>{notices.transparency}</p>
                        {notices.sealed && <p>{notices.sealed}</p>}
                        {notices.vendor_instruction && <p className="font-medium">{notices.vendor_instruction}</p>}
                        {notices.require_id === 'offer' && (
                            <p>
                                The seller asks buyers to verify their ID before an offer is sent. After you send it, verify with your bank in about a
                                minute.
                            </p>
                        )}
                        {notices.require_id === 'accept' && <p>The seller asks buyers to verify their ID before an offer is accepted.</p>}
                        <label className="flex items-start gap-2">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={form.data.understood}
                                onChange={(e) => form.setData('understood', e.target.checked)}
                            />
                            <span>I have read how offers work and this is a genuine offer.</span>
                        </label>
                        <InputError message={form.errors.understood} />
                    </section>

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink inline-flex min-h-12 items-center justify-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        {form.processing ? 'Sending…' : 'Send my offer'}
                    </button>
                </form>
            )}
        </SimplePage>
    );
}
