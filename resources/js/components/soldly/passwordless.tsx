import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useCallback, useState } from 'react';

import InputError from '@/components/input-error';
import { Turnstile } from '@/components/soldly/turnstile';

/** Google's own "G" mark is not drawn here; a plain label keeps us within Google's branding rules. */
export function GoogleButton({ href, label = 'Continue with Google' }: { href: string; label?: string }) {
    return (
        <a
            href={href}
            className="border-brand-line hover:bg-brand-cream flex min-h-12 w-full items-center justify-center rounded-full border bg-white px-5 font-semibold"
        >
            {label}
        </a>
    );
}

/**
 * "Email me a sign-in link": the link works once and for 15 minutes. The email also carries a
 * six-digit code, for when it is opened on another device.
 */
export function EmailLinkForm({ redirect }: { redirect?: string }) {
    const { data, setData, post, processing, errors } = useForm({ email: '', redirect: redirect ?? '', 'cf-turnstile-response': '' });
    const code = useForm({ email: '', code: '' });
    const [sent, setSent] = useState(false);
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/login/link', { preserveScroll: true, onSuccess: () => setSent(true) });
    };
    const submitCode: FormEventHandler = (e) => {
        e.preventDefault();
        code.transform((d) => ({ ...d, email: data.email }));
        code.post('/login/code', { preserveScroll: true });
    };

    if (sent) {
        return (
            <form onSubmit={submitCode} className="space-y-3" aria-label="Sign in with your code" noValidate>
                <p role="status" className="text-sm">
                    Check your email at <strong>{data.email}</strong>. Use the button in it, or enter the 6-digit code here.
                </p>
                <label htmlFor="link-code" className="text-sm font-medium">
                    6-digit code
                </label>
                <input
                    id="link-code"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    className="border-brand-line focus-visible:ring-brand-green block w-full rounded-xl border bg-white px-4 py-3 tracking-widest outline-none focus-visible:ring-2"
                    value={code.data.code}
                    onChange={(e) => code.setData('code', e.target.value.replace(/[^0-9]/g, ''))}
                />
                <InputError message={code.errors.code ?? code.errors.email} />
                <button
                    type="submit"
                    disabled={code.processing || code.data.code.length !== 6}
                    className="bg-brand-ink min-h-11 w-full rounded-full px-5 font-semibold text-white disabled:opacity-60"
                >
                    Sign in
                </button>
                <button type="button" onClick={() => setSent(false)} className="min-h-11 w-full text-sm underline">
                    Use a different email
                </button>
            </form>
        );
    }

    return (
        <form onSubmit={submit} className="space-y-3" aria-label="Email me a sign-in link" noValidate>
            <label htmlFor="link-email" className="text-sm font-medium">
                Email address
            </label>
            <input
                id="link-email"
                type="email"
                autoComplete="email"
                className="border-brand-line focus-visible:ring-brand-green block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2"
                value={data.email}
                onChange={(e) => setData('email', e.target.value)}
            />
            <InputError message={errors.email ?? errors['cf-turnstile-response']} />
            <Turnstile onToken={onToken} />
            <button
                type="submit"
                disabled={processing}
                className="border-brand-ink min-h-11 w-full rounded-full border px-5 font-semibold disabled:opacity-60"
            >
                Email me a sign-in link
            </button>
        </form>
    );
}
