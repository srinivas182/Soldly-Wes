import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useCallback } from 'react';

import InputError from '@/components/input-error';
import { Turnstile } from '@/components/soldly/turnstile';
import PlatformLayout from '@/layouts/platform-layout';
import { formatPrice } from '@/lib/money';

interface Props {
    enabled: boolean;
    rate: number;
    agencyRate: number;
    agentRate: number;
    termMonths: number | null;
    holdDays: number;
    minPayoutCents: number;
    signedIn: boolean;
}

const field = 'border-brand-line mt-1 block min-h-11 w-full rounded-xl border bg-white px-3';

/** The referral programme, for anyone (Sprint 40.4); socialrealestate.ai members especially. */
export default function Partners({ enabled, rate, agencyRate, agentRate, termMonths, holdDays, minPayoutCents, signedIn }: Props) {
    const brand = usePage<{ brand?: { name: string } }>().props.brand?.name ?? 'Soldly';
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '', terms: false as boolean, 'cf-turnstile-response': '' });
    const onToken = useCallback((t: string) => form.setData('cf-turnstile-response', t), []); // eslint-disable-line react-hooks/exhaustive-deps
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(signedIn ? '/partners/join' : '/partners/sign-up');
    };
    const term = termMonths ? `for ${termMonths} months` : 'for as long as they remain a paying customer';
    const bothRates =
        agencyRate === agentRate ? `Agencies and agents both earn ${agencyRate}%` : `Agencies earn ${agencyRate}% and agents earn ${agentRate}%`;

    return (
        <PlatformLayout title={`Refer an agency. Earn ${rate}% of every monthly fee.`}>
            <section className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
                <p className="bg-brand-mint text-brand-green inline-block rounded-full px-4 py-1.5 text-sm font-semibold">Referral partners</p>
                <h1 className="mt-4 max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl">Refer an agency. Earn {rate}% of every monthly fee.</h1>
                <p className="text-brand-muted mt-4 max-w-2xl text-lg">
                    Share your referral link with agencies in your network. When one joins, you&apos;ll earn{' '}
                    <strong className="text-brand-ink">{rate}%</strong> of every monthly fee {term}. It&apos;s free to join, and your earnings are
                    paid straight to your bank account.
                </p>
                {!enabled && <p className="mt-4 rounded-xl bg-amber-50 p-3 text-sm">The programme is paused right now. You can still join.</p>}
                <div className="mt-10 grid gap-6 md:grid-cols-3">
                    {[
                        ['1. Join free and get your link', 'Get a personal referral link, code and QR code, ready to share anywhere.'],
                        ['2. Share it and track every referral', 'See your clicks, leads, free trials and paying agencies in one dashboard.'],
                        [
                            '3. Earn every month',
                            `Earn ${rate}% of every monthly fee, paid to your bank. Payments are held for ${holdDays} days to allow for refunds, then paid once your balance reaches ${formatPrice(minPayoutCents)}.`,
                        ],
                    ].map(([t, b]) => (
                        <div key={t} className="border-brand-line rounded-2xl border bg-white p-6">
                            <h2 className="text-lg font-semibold">{t}</h2>
                            <p className="text-brand-muted mt-2">{b}</p>
                        </div>
                    ))}
                </div>
                <div className="bg-brand-cream mt-10 rounded-2xl p-6">
                    <h2 className="text-xl font-bold">
                        Already on <strong>socialrealestate.ai</strong>?
                    </h2>
                    <p className="mt-2 max-w-3xl">
                        Agencies on {brand} can publish their listings automatically to <strong>socialrealestate.ai</strong>, so each one you refer
                        can help grow the network you&apos;re part of.
                    </p>
                    <p className="mt-2 max-w-3xl">
                        Already using {brand}? You&apos;re a partner too. {bothRates}, and your referral link is ready on your Refer and earn page.
                    </p>
                </div>
                <form onSubmit={submit} className="border-brand-line mt-10 max-w-xl space-y-3 rounded-2xl border bg-white p-6">
                    <h2 className="text-xl font-bold">Join as a partner</h2>
                    {!signedIn && (
                        <>
                            <label className="block text-sm font-medium">
                                Your name
                                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="block text-sm font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                            <label className="block text-sm font-medium">
                                Password
                                <input
                                    type="password"
                                    className={field}
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                />
                                <InputError message={form.errors.password} />
                            </label>
                            <label className="block text-sm font-medium">
                                Password again
                                <input
                                    type="password"
                                    className={field}
                                    value={form.data.password_confirmation}
                                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                                />
                            </label>
                        </>
                    )}
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={form.data.terms}
                            onChange={(e) => form.setData('terms', e.target.checked)}
                        />
                        <span>
                            I agree to the{' '}
                            <a href="/partner-terms" className="underline">
                                Partner Terms
                            </a>
                            . I understand that commission is paid only on fees agencies have actually paid, and that I must provide my ABN before my
                            first payout.
                        </span>
                    </label>
                    <InputError message={form.errors.terms} />
                    {!signedIn && <Turnstile onToken={onToken} />}
                    <InputError message={form.errors['cf-turnstile-response']} />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink min-h-12 rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        {signedIn ? 'Join with my account' : 'Join free'}
                    </button>
                </form>
            </section>
        </PlatformLayout>
    );
}
