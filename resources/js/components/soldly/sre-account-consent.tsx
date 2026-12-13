import { router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';

export interface SreAccountPanel {
    available: boolean;
    connected: boolean;
    created_by_soldly: boolean;
    account: string | null;
    details: Record<string, string | null>;
    shared: Record<string, string>;
}

/**
 * An agent's own socialrealestate.ai account (Sprint 31.3): exactly what would be shared, and nothing
 * is sent until the agent agrees.
 */
export function SreAccountConsent({ sre, action, disconnect }: { sre: SreAccountPanel; action: string; disconnect?: string }) {
    const form = useForm<{ agree: boolean }>({ agree: false });
    const errors = form.errors as Record<string, string | undefined>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(action, { preserveScroll: true });
    };

    if (sre.connected) {
        return (
            <section aria-labelledby="sre-account-title" className="border-brand-line rounded-2xl border bg-white p-4">
                <h3 id="sre-account-title" className="font-semibold">
                    Your socialrealestate.ai account
                </h3>
                <p className="mt-1 text-sm">
                    Connected{sre.account ? ` as ${sre.account}` : ''}.{' '}
                    {sre.created_by_soldly && 'Your profile is labelled "Soldly agent" and stays in step when you change your Soldly profile.'}
                </p>
                {disconnect && (
                    <button
                        type="button"
                        onClick={() => router.delete(disconnect, { preserveScroll: true })}
                        className="border-brand-line mt-3 inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                    >
                        Disconnect
                    </button>
                )}
            </section>
        );
    }

    return (
        <section aria-labelledby="sre-account-title" className="border-brand-line rounded-2xl border bg-white p-4">
            <h3 id="sre-account-title" className="font-semibold">
                Create your socialrealestate.ai account
            </h3>
            <p className="mt-1 text-sm">
                This listing goes to socialrealestate.ai under your name. We can create your account with these details from your Soldly profile.
                Nothing is sent until you agree.
            </p>
            <dl className="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                {Object.entries(sre.shared).map(([key, label]) => (
                    <div key={key} className="contents">
                        <dt className="text-brand-muted">{label}</dt>
                        <dd>{sre.details[key] ?? <span className="text-brand-muted">Not shared (not on your profile)</span>}</dd>
                    </div>
                ))}
            </dl>
            <form onSubmit={submit} className="mt-3 space-y-2">
                <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" className="mt-1" checked={form.data.agree} onChange={(e) => form.setData('agree', e.target.checked)} />
                    <span>
                        I agree to Soldly creating my socialrealestate.ai account with these details, labelled "Soldly agent", and keeping it up to
                        date. I can disconnect at any time; the account stays mine.
                    </span>
                </label>
                <InputError message={errors.agree ?? errors.sre} />
                <button
                    type="submit"
                    disabled={form.processing || !form.data.agree || !sre.available}
                    className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Create my account
                </button>
            </form>
        </section>
    );
}
