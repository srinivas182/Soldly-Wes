import { Link, useForm, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { type FormEventHandler, useCallback } from 'react';

import InputError from '@/components/input-error';
import { GoogleButton } from '@/components/soldly/passwordless';
import { Turnstile } from '@/components/soldly/turnstile';
import StorefrontLayout from '@/layouts/storefront-layout';
import { formatDollars } from '@/lib/money';
import { type SharedData } from '@/types';

import { PasswordInput } from '@/components/ui/password-input';
import { type EstimateData } from './estimate-result';

interface StartProps {
    estimate: EstimateData | null;
    googleEnabled: boolean;
    consentText: { collection: string; marketing: string };
    /** A buyer signing up from a listing sees buyer wording (story test, 29 Dec 2026). */
    audience?: 'buyer' | 'seller';
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

/**
 * Seller sign-up on a storefront. The estimate the person just saw becomes their draft
 * listing, so nothing has to be typed twice.
 */
export default function Start({ estimate, googleEnabled, consentText, audience = 'seller' }: StartProps) {
    const buyer = audience === 'buyer';
    const { storefront } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        collection_notice: false as boolean,
        marketing: false as boolean,
        estimate: estimate?.id ?? '',
        audience,
        'cf-turnstile-response': '',
    });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/register', { onFinish: () => reset('password', 'password_confirmation') });
    };

    const googleHref = `/auth/google?${new URLSearchParams({ ...(estimate ? { estimate: estimate.id } : {}), marketing: data.marketing ? '1' : '0' }).toString()}`;

    return (
        <StorefrontLayout
            title={buyer ? 'Create your free buyer account' : 'Start your free listing'}
            description={
                buyer
                    ? `Create your free ${storefront?.name ?? 'SoldSolo'} account to save homes, book inspections and make offers.`
                    : `Create your free ${storefront?.name ?? 'SoldSolo'} account and start your listing.`
            }
        >
            <section className="mx-auto grid max-w-5xl gap-10 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_1.1fr]">
                <div>
                    <h1 className="text-4xl font-bold tracking-tight">{buyer ? 'Create your free buyer account' : 'Start your free listing'}</h1>
                    <p className="text-brand-muted mt-3 text-lg">
                        {buyer
                            ? 'Free for buyers, always. Save homes, book inspections and make offers in one place.'
                            : 'No card needed. You only pay when you choose a package to publish.'}
                    </p>
                    {buyer ? null : estimate ? (
                        <div className="border-brand-line mt-6 rounded-2xl border bg-white p-5">
                            <p className="text-brand-muted text-sm">Your draft listing will start with</p>
                            <p className="mt-1 font-semibold">{estimate.address}</p>
                            <p className="text-brand-muted text-sm">
                                {[
                                    estimate.property_type_label,
                                    estimate.bedrooms !== null ? `${estimate.bedrooms} bed` : null,
                                    estimate.bathrooms !== null ? `${estimate.bathrooms} bath` : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            {estimate.low !== null && estimate.high !== null && (
                                <p className="mt-2 text-sm">
                                    {estimate.is_suburb_median ? 'Suburb guide' : 'Estimate'}: {formatDollars(estimate.low)} –{' '}
                                    {formatDollars(estimate.high)}
                                </p>
                            )}
                        </div>
                    ) : (
                        <p className="mt-6">
                            <Link href="/estimate" className="sf-text font-semibold underline">
                                Get your free price estimate first
                            </Link>{' '}
                            and we'll fill in your listing for you.
                        </p>
                    )}
                    <ul className="mt-6 space-y-2">
                        {(buyer
                            ? ['Save homes and hear when they change', 'Book inspections in a tap', 'Make offers and follow every one']
                            : ['Draft listing saved straight away', 'See buyers looking in your area', 'Help from a local agent whenever you want it']
                        ).map((point) => (
                            <li key={point} className="flex gap-2">
                                <Check className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                {point}
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="border-brand-line rounded-3xl border bg-white p-6 sm:p-8">
                    {googleEnabled && (
                        <>
                            <GoogleButton href={googleHref} />
                            <p className="text-brand-muted mt-2 text-center text-xs">
                                By continuing you confirm you have read our{' '}
                                <a href="/collection-notice" className="underline">
                                    collection notice
                                </a>
                                .
                            </p>
                            <p className="text-brand-muted my-5 text-center text-sm">or use your email</p>
                        </>
                    )}
                    <form onSubmit={submit} className="space-y-4" noValidate>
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
                                Email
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
                        <label htmlFor="collection_notice" className="flex items-start gap-2 text-sm">
                            <input
                                id="collection_notice"
                                type="checkbox"
                                className="mt-0.5 size-4"
                                checked={data.collection_notice}
                                onChange={(e) => setData('collection_notice', e.target.checked)}
                            />
                            <span>
                                {consentText.collection}{' '}
                                <a href="/collection-notice" className="underline">
                                    Read the collection notice
                                </a>
                            </span>
                        </label>
                        <InputError message={errors.collection_notice} />
                        <label htmlFor="marketing" className="flex items-start gap-2 text-sm">
                            <input
                                id="marketing"
                                type="checkbox"
                                className="mt-0.5 size-4"
                                checked={data.marketing}
                                onChange={(e) => setData('marketing', e.target.checked)}
                            />
                            <span>{consentText.marketing} (optional)</span>
                        </label>
                        <Turnstile onToken={onToken} />
                        <InputError message={errors['cf-turnstile-response']} />
                        <button
                            type="submit"
                            disabled={processing}
                            className="sf-bg min-h-12 w-full rounded-full px-6 font-semibold disabled:opacity-60"
                        >
                            {processing ? 'Creating your account…' : 'Create my free account'}
                        </button>
                        <p className="text-brand-muted text-center text-sm">
                            Already have an account?{' '}
                            <Link href="/login" className="underline">
                                Sign in
                            </Link>
                        </p>
                    </form>
                </div>
            </section>
        </StorefrontLayout>
    );
}
