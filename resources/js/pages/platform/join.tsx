import { Link, useForm, usePage } from '@inertiajs/react';
import { Check, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useCallback, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import { Turnstile } from '@/components/soldly/turnstile';
import { PasswordInput } from '@/components/ui/password-input';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents } from '@/lib/money';
import { type TierPricing, plusGst, priceUnit } from '@/lib/plan-pricing';

interface Plan extends TierPricing {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    trial_days: number;
    max_offices: number | null;
    max_members: number | null;
    features: string[];
    highlighted: boolean;
}

interface AbnDetails {
    entity_name: string;
    active: boolean;
    gst_registered: boolean;
    business_names: string[];
}

interface JoinProps {
    plans: Plan[];
    selectedPlan: string | null;
    interval: 'month' | 'year';
    states: string[];
    abnLookup: boolean;
    signedIn: boolean;
    refCode?: string | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

/** Agency self sign-up: choose a plan, tell us about the agency, start a card-free trial. */
export default function Join({ plans, selectedPlan, interval, states, abnLookup, signedIn, refCode = null }: JoinProps) {
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    const { data, setData, post, processing, errors } = useForm({
        plan: selectedPlan ?? plans[0]?.slug ?? '',
        interval,
        agency_name: '',
        abn: '',
        legal_name: '',
        gst_registered: true as boolean,
        licence_number: '',
        licence_state: '',
        phone: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        terms: false as boolean,
        sre_feed: true as boolean, // auto-publish to socialrealestate.ai, on unless they untick it (Sprint 38.1)
        ref: refCode ?? '', // the partner who referred them (Sprint 40.1)
        website: '',
        'cf-turnstile-response': '',
    });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);
    const [abn, setAbn] = useState<{ state: 'idle' | 'checking' | 'found' | 'invalid' | 'unknown'; details?: AbnDetails }>({ state: 'idle' });

    // Check the ABN with the Australian Business Register once 11 digits are typed.
    useEffect(() => {
        const digits = data.abn.replace(/\D/g, '');
        if (digits.length !== 11) {
            setAbn({ state: 'idle' });
            return;
        }
        setAbn({ state: 'checking' });
        const controller = new AbortController();
        fetch(`/agencies/abn?abn=${digits}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((r) => r.json())
            .then((json: { valid: boolean; details: AbnDetails | null }) => {
                if (!json.valid) {
                    setAbn({ state: 'invalid' });
                } else if (json.details) {
                    setAbn({ state: 'found', details: json.details });
                } else {
                    setAbn({ state: 'unknown' });
                }
            })
            .catch(() => undefined);
        return () => controller.abort();
    }, [data.abn]);

    const plan = plans.find((p) => p.slug === data.plan);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/agencies/join');
    };

    return (
        <PlatformLayout
            audience="agents"
            title="Start your free trial"
            description="Start a 14-day free trial of SoldSolo for your agency. No card needed, no setup fee."
        >
            <form onSubmit={submit} noValidate className="mx-auto grid max-w-6xl gap-10 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_1.1fr]">
                <div>
                    <h1 className="text-4xl font-bold tracking-tight">Start your {plan?.trial_days ?? 14}-day free trial</h1>
                    <p className="text-brand-muted mt-3 text-lg">No card needed. No setup fee. Cancel any time.</p>

                    <fieldset className="mt-8">
                        <legend className="font-semibold">Choose a plan</legend>
                        <div className="mt-3 inline-flex rounded-full border p-1" role="radiogroup" aria-label="Billing period">
                            {(['month', 'year'] as const).map((i) => (
                                <button
                                    key={i}
                                    type="button"
                                    role="radio"
                                    aria-checked={data.interval === i}
                                    onClick={() => setData('interval', i)}
                                    className={`min-h-10 rounded-full px-4 text-sm font-medium ${data.interval === i ? 'bg-brand-ink text-white' : ''}`}
                                >
                                    {i === 'month' ? 'Monthly' : 'Yearly (2 months free)'}
                                </button>
                            ))}
                        </div>
                        <div className="mt-4 space-y-3">
                            {plans.map((p) => (
                                <label
                                    key={p.slug}
                                    className={`flex cursor-pointer gap-3 rounded-2xl border bg-white p-4 ${data.plan === p.slug ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                                >
                                    <input
                                        type="radio"
                                        name="plan"
                                        value={p.slug}
                                        checked={data.plan === p.slug}
                                        onChange={() => setData('plan', p.slug)}
                                        className="mt-1 size-4"
                                    />
                                    <span className="flex-1">
                                        <span className="flex flex-wrap items-baseline justify-between gap-2">
                                            <span className="font-semibold">{p.name}</span>
                                            <span>
                                                <span className="font-bold">
                                                    {formatCents(data.interval === 'year' ? p.yearly_price_cents : p.monthly_price_cents)}
                                                </span>
                                                <span className="text-brand-muted text-sm">
                                                    {' '}
                                                    {priceUnit(p, data.interval === 'year' ? 'year' : 'month', formatCents)}
                                                    {plusGst(gstPercent)}
                                                </span>
                                            </span>
                                        </span>
                                        <span className="text-brand-muted block text-sm">{p.summary}</span>
                                        <span className="text-brand-muted block text-sm">
                                            {p.max_offices === null
                                                ? 'Unlimited offices'
                                                : `${p.max_offices} office${p.max_offices === 1 ? '' : 's'}`}{' '}
                                            · {p.max_members === null ? 'unlimited team' : `${p.max_members} team members`} · unlimited sellers
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.plan} className="mt-2" />
                    </fieldset>

                    <ul className="mt-8 space-y-2">
                        {[
                            'Your branded storefront is ready straight away',
                            'Invite your team and add your logo in minutes',
                            'We check your licence, then your listings can go to the portals',
                            'We remind you before your trial ends',
                        ].map((point) => (
                            <li key={point} className="flex gap-2">
                                <Check className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                {point}
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="border-brand-line h-fit space-y-4 rounded-3xl border bg-white p-6 sm:p-8">
                    <h2 className="text-xl font-semibold">Your agency</h2>
                    <div>
                        <label htmlFor="agency_name" className="font-medium">
                            Agency name
                        </label>
                        <input
                            id="agency_name"
                            autoComplete="organization"
                            className={field}
                            value={data.agency_name}
                            onChange={(e) => setData('agency_name', e.target.value)}
                        />
                        <InputError message={errors.agency_name} className="mt-1" />
                    </div>
                    <div>
                        <label htmlFor="abn" className="font-medium">
                            ABN
                        </label>
                        <input
                            id="abn"
                            inputMode="numeric"
                            className={field}
                            value={data.abn}
                            onChange={(e) => setData('abn', e.target.value)}
                            aria-describedby="abn-status"
                        />
                        <p id="abn-status" className="text-brand-muted mt-1 text-sm" aria-live="polite">
                            {abn.state === 'checking' && (
                                <span className="inline-flex items-center gap-1">
                                    <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> Checking the ABN…
                                </span>
                            )}
                            {abn.state === 'invalid' && <span className="text-tone-red-fg">That is not a valid ABN.</span>}
                            {abn.state === 'found' && abn.details && (
                                <span className={abn.details.active ? 'text-tone-green-fg' : 'text-tone-red-fg'}>
                                    {abn.details.entity_name} · {abn.details.active ? 'Active' : 'Cancelled'} ·{' '}
                                    {abn.details.gst_registered ? 'Registered for GST' : 'Not registered for GST'}
                                </span>
                            )}
                        </p>
                        <InputError message={errors.abn} className="mt-1" />
                        <TestAbnHint onUse={(v) => setData('abn', v)} />
                    </div>
                    {(!abnLookup || abn.state === 'unknown') && (
                        <>
                            <div>
                                <label htmlFor="legal_name" className="font-medium">
                                    Legal business name
                                </label>
                                <input
                                    id="legal_name"
                                    className={field}
                                    value={data.legal_name}
                                    onChange={(e) => setData('legal_name', e.target.value)}
                                />
                                <InputError message={errors.legal_name} className="mt-1" />
                            </div>
                            <label htmlFor="gst_registered" className="flex items-center gap-2">
                                <input
                                    id="gst_registered"
                                    type="checkbox"
                                    className="size-4"
                                    checked={data.gst_registered}
                                    onChange={(e) => setData('gst_registered', e.target.checked)}
                                />
                                Registered for GST
                            </label>
                        </>
                    )}
                    <div className="grid gap-4 sm:grid-cols-[1fr_9rem]">
                        <div>
                            <label htmlFor="licence_number" className="font-medium">
                                Agency licence number
                            </label>
                            <input
                                id="licence_number"
                                className={field}
                                value={data.licence_number}
                                onChange={(e) => setData('licence_number', e.target.value)}
                            />
                            <InputError message={errors.licence_number} className="mt-1" />
                        </div>
                        <div>
                            <label htmlFor="licence_state" className="font-medium">
                                State
                            </label>
                            <select
                                id="licence_state"
                                className={field}
                                value={data.licence_state}
                                onChange={(e) => setData('licence_state', e.target.value)}
                            >
                                <option value="">Choose</option>
                                {states.map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.licence_state} className="mt-1" />
                        </div>
                    </div>
                    <div>
                        <label htmlFor="phone" className="font-medium">
                            Office phone
                        </label>
                        <input
                            id="phone"
                            type="tel"
                            autoComplete="tel"
                            className={field}
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                        />
                        <InputError message={errors.phone} className="mt-1" />
                    </div>

                    {!signedIn && (
                        <>
                            <h2 className="pt-2 text-xl font-semibold">You</h2>
                            <div>
                                <label htmlFor="name" className="font-medium">
                                    Your name
                                </label>
                                <input
                                    id="name"
                                    autoComplete="name"
                                    className={field}
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                />
                                <InputError message={errors.name} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="email" className="font-medium">
                                    Work email
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    className={field}
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                />
                                <InputError message={errors.email} className="mt-1" />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="password" className="font-medium">
                                        Password
                                    </label>
                                    <PasswordInput
                                        id="password"
                                        autoComplete="new-password"
                                        className={field}
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                    />
                                    <InputError message={errors.password} className="mt-1" />
                                </div>
                                <div>
                                    <label htmlFor="password_confirmation" className="font-medium">
                                        Confirm password
                                    </label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        autoComplete="new-password"
                                        className={field}
                                        value={data.password_confirmation}
                                        onChange={(e) => setData('password_confirmation', e.target.value)}
                                    />
                                </div>
                            </div>
                        </>
                    )}

                    <div className="hidden" aria-hidden="true">
                        <label htmlFor="website">Website</label>
                        <input
                            id="website"
                            tabIndex={-1}
                            autoComplete="off"
                            value={data.website}
                            onChange={(e) => setData('website', e.target.value)}
                        />
                    </div>

                    <label htmlFor="terms" className="flex items-start gap-2 text-sm">
                        <input
                            id="terms"
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={data.terms}
                            onChange={(e) => setData('terms', e.target.checked)}
                        />
                        <span>
                            I agree to the{' '}
                            <a href="/terms" className="underline">
                                terms
                            </a>{' '}
                            and{' '}
                            <a href="/privacy" className="underline">
                                privacy policy
                            </a>
                            .
                        </span>
                    </label>
                    <InputError message={errors.terms} />
                    <label htmlFor="ref" className="block text-sm">
                        <span className="font-medium">Referral code (optional)</span>
                        <input
                            id="ref"
                            className="border-brand-line mt-1 block min-h-11 w-full max-w-xs rounded-xl border px-3 uppercase"
                            maxLength={16}
                            value={data.ref}
                            onChange={(e) => setData('ref', e.target.value)}
                        />
                    </label>
                    <label htmlFor="sre_feed" className="flex items-start gap-2 text-sm">
                        <input
                            id="sre_feed"
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={data.sre_feed}
                            onChange={(e) => setData('sre_feed', e.target.checked)}
                        />
                        <span>
                            <strong>Auto-publish my listings to socialrealestate.ai</strong>. Free on your plan; switch it off any time in Billing.
                        </span>
                    </label>
                    {!signedIn && <Turnstile onToken={onToken} />}
                    <InputError message={errors['cf-turnstile-response']} />
                    <button
                        type="submit"
                        disabled={processing}
                        className="bg-brand-ink min-h-12 w-full rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        {processing ? 'Setting up your agency…' : 'Start my free trial'}
                    </button>
                    {!signedIn && (
                        <p className="text-brand-muted text-center text-sm">
                            Already on SoldSolo?{' '}
                            <Link href="/login" className="underline">
                                Sign in first
                            </Link>
                        </p>
                    )}
                </div>
            </form>
        </PlatformLayout>
    );
}
