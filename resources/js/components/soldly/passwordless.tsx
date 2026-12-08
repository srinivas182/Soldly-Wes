import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useCallback } from 'react';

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

/** "Email me a sign-in link": the link works once and for 15 minutes. */
export function EmailLinkForm() {
    const { data, setData, post, processing, errors } = useForm({ email: '', 'cf-turnstile-response': '' });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/login/link', { preserveScroll: true });
    };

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
