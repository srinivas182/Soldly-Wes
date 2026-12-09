import { router, usePage } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

interface ManageProps {
    token: string;
    label: string;
    summary: string;
    frequency: string;
    live: boolean;
    emails_stopped: boolean;
    focus_all: boolean;
}

const options = [
    { value: 'instant', label: 'Straight away', help: 'An email as soon as a matching home is listed.' },
    { value: 'daily', label: 'Once a day', help: 'One email each morning with new homes.' },
    { value: 'weekly', label: 'Once a week', help: 'One email on Saturday morning.' },
    { value: 'off', label: 'Pause', help: 'Nothing is sent until you choose again.' },
];

/** Every alert email links here: change how often, stop this alert, or stop every email. */
export default function BuyerAlertManage({ token, label, summary, frequency, live, emails_stopped, focus_all }: ManageProps) {
    const { flash } = usePage<SharedData & { flash: { status?: unknown } }>().props;

    return (
        <StorefrontLayout title="Your home alert">
            <section className="mx-auto max-w-xl px-4 py-12 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">Your home alert</h1>
                <p className="mt-3 text-lg font-semibold">{label}</p>
                {label !== summary && <p className="text-brand-muted">{summary}</p>}
                {typeof flash.status === 'string' && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-6 rounded-xl p-4">
                        {flash.status}
                    </p>
                )}

                {!live ? (
                    <p className="border-brand-line mt-6 rounded-2xl border bg-white p-5">
                        This alert has stopped. Sign in to your account to turn it back on.
                    </p>
                ) : (
                    <fieldset className="border-brand-line mt-6 rounded-2xl border bg-white p-5">
                        <legend className="px-1 font-semibold">How often should we email you?</legend>
                        <div className="mt-2 grid gap-2">
                            {options.map((o) => (
                                <button
                                    key={o.value}
                                    type="button"
                                    aria-pressed={frequency === o.value}
                                    onClick={() => router.post(`/buyer-alerts/${token}/frequency`, { frequency: o.value }, { preserveScroll: true })}
                                    className={`min-h-12 rounded-xl border px-4 py-3 text-left ${frequency === o.value ? 'border-brand-ink bg-brand-cream font-semibold' : 'border-brand-line'}`}
                                >
                                    {o.label}
                                    <span className="text-brand-muted block text-sm font-normal">{o.help}</span>
                                </button>
                            ))}
                        </div>
                    </fieldset>
                )}

                <div className="mt-6 grid gap-3">
                    {live && (
                        <a
                            href={`/buyer-alerts/${token}/stop`}
                            className="border-brand-ink inline-flex min-h-12 items-center justify-center rounded-full border px-6 font-semibold"
                        >
                            Stop this alert
                        </a>
                    )}
                    {emails_stopped ? (
                        <p className="text-brand-muted text-sm">All alert emails are stopped.</p>
                    ) : (
                        <button
                            type="button"
                            autoFocus={focus_all}
                            onClick={() => router.post(`/buyer-alerts/${token}/stop-all`)}
                            className="min-h-12 rounded-full px-6 font-semibold underline"
                        >
                            Stop all alert emails
                        </button>
                    )}
                </div>
            </section>
        </StorefrontLayout>
    );
}
