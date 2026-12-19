import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import DeveloperLayout from '@/layouts/developer-layout';

type Props = { signedIn: boolean; termsUrl: string; countries: Record<string, string> };

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

/** Developer sign-up (Sprint 13.1). Already signed in: only the business details. */
export default function DeveloperSignup({ signedIn, termsUrl, countries }: Props) {
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        business_name: '',
        abn: '',
        country: 'AU',
        website: '',
        privacy_email: '',
        terms: false as boolean,
    });
    const text = (
        key: 'name' | 'email' | 'password' | 'password_confirmation' | 'business_name' | 'abn' | 'website' | 'privacy_email',
        label: string,
        type = 'text',
        hint?: string,
    ) => (
        <label className="block text-sm font-medium">
            {label}
            <input
                type={type}
                className={field}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                aria-invalid={!!form.errors[key]}
            />
            {hint && <span className="text-brand-muted block text-xs font-normal">{hint}</span>}
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <DeveloperLayout title="Sign up">
            <h1 className="text-3xl font-bold">Create a developer account</h1>
            <p className="text-brand-muted mt-2">Free. You'll turn on two-factor authentication next, then make your first app.</p>
            <form
                className="mt-6 max-w-xl space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/signup');
                }}
                noValidate
            >
                {!signedIn && (
                    <>
                        {text('name', 'Your name')}
                        {text('email', 'Email', 'email')}
                        {text('password', 'Password', 'password')}
                        {text('password_confirmation', 'Password again', 'password')}
                    </>
                )}
                {text('business_name', 'Business or trading name')}
                {text('abn', 'ABN (optional)', 'text', 'Leave blank if you are an individual or outside Australia.')}
                <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                <label className="block text-sm font-medium">
                    Where you are based
                    <select className={field} value={form.data.country} onChange={(e) => form.setData('country', e.target.value)}>
                        {Object.entries(countries).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <span className="text-brand-muted block text-xs font-normal">Agencies see this before they approve your app.</span>
                </label>
                {text('website', 'Website (optional)', 'url')}
                {text('privacy_email', 'Privacy contact email (optional)', 'email', 'Needed before agencies can share buyers’ details with you.')}
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1 size-4"
                        checked={form.data.terms}
                        onChange={(e) => form.setData('terms', e.target.checked)}
                    />
                    <span>
                        I accept the{' '}
                        <a href={termsUrl} className="underline" target="_blank" rel="noreferrer">
                            partner terms<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                        , including using agencies' data only for them and deleting it when they disconnect.
                    </span>
                </label>
                <InputError message={form.errors.terms} />
                <button
                    type="submit"
                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                    disabled={form.processing}
                >
                    Create account
                </button>
            </form>
        </DeveloperLayout>
    );
}
