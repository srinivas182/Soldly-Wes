import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useCallback } from 'react';

import InputError from '@/components/input-error';
import { type AgencyPlanData, PlanCards } from '@/components/soldly/price-cards';
import { Turnstile } from '@/components/soldly/turnstile';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';

const options = [
    { title: 'Your profile on a Soldly site', text: 'A one-page site with your name, profile, listings and appraisal form, on a Soldly address.' },
    { title: 'Your own branded one-page site', text: 'The same, with your own branding and your own domain.' },
    { title: 'A multi-page agency website', text: 'Home, buy, rent, sold, team, about and contact pages, edited with drag and drop and AI help.' },
    {
        title: 'A customised Soldly-style website',
        text: 'The full Soldly website with your branding, domain and changes, quoted before any work starts.',
    },
];

/** Websites for agents and agencies (Sprint 29.7): the tiers and prices arrive in Sprint 30. */
export default function Websites({ plans }: { plans: AgencyPlanData[] }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        type: 'partner',
        name: '',
        email: '',
        phone: '',
        agency_name: '',
        message: 'Interested in a website on Soldly.',
        'cf-turnstile-response': '',
    });
    const { setData } = form;
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);
    const errors = form.errors as Record<string, string | undefined>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/enquiries', { preserveScroll: true });
    };

    return (
        <PlatformLayout title="Websites for agents and agencies">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Websites for agents and agencies</h1>
                <p className="text-brand-muted mt-2 max-w-3xl text-lg">
                    Run your own website, CRM and listing distribution on Soldly, without building or maintaining your own system. Keep your usual way
                    of working: private sales are optional.
                </p>

                <ul className="mt-8 grid gap-4 sm:grid-cols-2">
                    {options.map((o) => (
                        <li key={o.title} className="border-brand-line rounded-2xl border bg-white p-5">
                            <p className="font-semibold">{o.title}</p>
                            <p className="text-brand-muted mt-1 text-sm">{o.text}</p>
                        </li>
                    ))}
                </ul>

                <div className="mt-10 grid gap-8 lg:grid-cols-[1fr_24rem]">
                    <div>
                        <h2 className="text-2xl font-bold">Agency plans available today</h2>
                        <p className="text-brand-muted mt-1 text-sm">
                            Each includes a branded website. Website-only prices per agent are coming soon. Prices are before GST; GST is added when
                            you pay.
                        </p>
                        <div className="mt-4">
                            <PlanCards plans={plans} />
                        </div>
                    </div>
                    <aside className="border-brand-line rounded-2xl border bg-white p-5 lg:self-start">
                        <h2 className="text-xl font-bold">Tell me when website prices are ready</h2>
                        {flash?.status === 'enquiry-sent' ? (
                            <p role="status" className="mt-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                                Thanks. We'll be in touch within one business day.
                            </p>
                        ) : (
                            <form onSubmit={submit} className="mt-3 space-y-3">
                                <label className="block text-sm font-medium">
                                    Name
                                    <input
                                        className={field}
                                        value={form.data.name}
                                        maxLength={120}
                                        autoComplete="name"
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                    <InputError message={errors.name} />
                                </label>
                                <label className="block text-sm font-medium">
                                    Email
                                    <input
                                        type="email"
                                        className={field}
                                        value={form.data.email}
                                        maxLength={190}
                                        autoComplete="email"
                                        onChange={(e) => form.setData('email', e.target.value)}
                                    />
                                    <InputError message={errors.email} />
                                </label>
                                <label className="block text-sm font-medium">
                                    Phone
                                    <input
                                        type="tel"
                                        className={field}
                                        value={form.data.phone}
                                        maxLength={30}
                                        autoComplete="tel"
                                        onChange={(e) => form.setData('phone', e.target.value)}
                                    />
                                    <InputError message={errors.phone} />
                                </label>
                                <label className="block text-sm font-medium">
                                    Agency or your business name
                                    <input
                                        className={field}
                                        value={form.data.agency_name}
                                        maxLength={160}
                                        onChange={(e) => form.setData('agency_name', e.target.value)}
                                    />
                                    <InputError message={errors.agency_name} />
                                </label>
                                <Turnstile onToken={onToken} />
                                <InputError message={errors['cf-turnstile-response']} />
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 text-sm font-semibold text-white"
                                >
                                    Register my interest
                                </button>
                            </form>
                        )}
                    </aside>
                </div>
            </section>
        </PlatformLayout>
    );
}
