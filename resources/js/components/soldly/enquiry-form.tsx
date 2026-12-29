import { Req } from '@/components/soldly/required-mark';
import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useCallback } from 'react';

import InputError from '@/components/input-error';
import { Turnstile } from '@/components/soldly/turnstile';
import { type SharedData } from '@/types';

const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

interface EnquiryFormProps {
    type: 'partner' | 'general';
    submitLabel: string;
    /** Pre-filled message, for example the plan the agency picked. */
    initialMessage?: string;
}

const fieldClass =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 text-base outline-none focus-visible:ring-2';

/**
 * Demo or trial request from an agency, or a question from the contact page. Includes the
 * bot check and a hidden field that people never see.
 */
export function EnquiryForm({ type, submitLabel, initialMessage = '' }: EnquiryFormProps) {
    const { flash } = usePage<SharedData>().props;
    const partner = type === 'partner';
    const { data, setData, post, processing, errors, reset } = useForm({
        type: type as 'partner' | 'general' | 'seller',
        name: '',
        email: '',
        phone: '',
        agency_name: '',
        offices: '',
        state: '',
        message: initialMessage,
        website: '',
        'cf-turnstile-response': '',
    });

    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/enquiries', { preserveScroll: true, onSuccess: () => reset() });
    };

    if (flash.status === 'enquiry-sent') {
        return (
            <div role="status" className="bg-tone-green-bg text-tone-green-fg rounded-2xl p-6">
                <p className="text-lg font-semibold">Thanks, we've got it.</p>
                <p className="mt-1">We'll be in touch within one business day.</p>
            </div>
        );
    }

    return (
        <form onSubmit={submit} className="space-y-5" noValidate>
            {/* Sprint 54.1 (QA, 22 Dec 2026): required fields marked as on the sign-up form. */}
            <p className="text-brand-muted text-sm">
                Fields marked <span className="text-tone-red-fg">*</span> are required.
            </p>
            {!partner && (
                // Sprint 69.5: questions about selling a home go to HQ's private selling desk.
                <fieldset>
                    <legend className="font-medium">What is it about?</legend>
                    <div className="mt-2 grid gap-2 sm:grid-cols-2">
                        {(
                            [
                                ['general', 'My agency or work as an agent'],
                                ['seller', 'Selling my own home'],
                            ] as const
                        ).map(([value, label]) => (
                            <label
                                key={value}
                                className={`flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border px-4 ${data.type === value ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                            >
                                <input type="radio" name="type" value={value} checked={data.type === value} onChange={() => setData('type', value)} />
                                {label}
                            </label>
                        ))}
                    </div>
                </fieldset>
            )}
            <div className="grid gap-5 sm:grid-cols-2">
                <div>
                    <label htmlFor="name" className="font-medium">
                        Your name
                        <Req />
                    </label>
                    <input
                        id="name"
                        autoComplete="name"
                        required
                        className={fieldClass}
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                    <InputError message={errors.name} className="mt-1" />
                </div>
                <div>
                    <label htmlFor="email" className="font-medium">
                        Email
                        <Req />
                    </label>
                    <input
                        id="email"
                        type="email"
                        autoComplete="email"
                        required
                        className={fieldClass}
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                    <InputError message={errors.email} className="mt-1" />
                </div>
                <div>
                    <label htmlFor="phone" className="font-medium">
                        Phone{partner ? <Req /> : ' (optional)'}
                    </label>
                    <input
                        id="phone"
                        type="tel"
                        autoComplete="tel"
                        required={partner}
                        className={fieldClass}
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                    />
                    <InputError message={errors.phone} className="mt-1" />
                </div>
                {partner && (
                    <div>
                        <label htmlFor="agency_name" className="font-medium">
                            Agency name
                            <Req />
                        </label>
                        <input
                            id="agency_name"
                            autoComplete="organization"
                            required
                            className={fieldClass}
                            value={data.agency_name}
                            onChange={(e) => setData('agency_name', e.target.value)}
                        />
                        <InputError message={errors.agency_name} className="mt-1" />
                    </div>
                )}
                {partner && (
                    <div>
                        <label htmlFor="offices" className="font-medium">
                            Number of offices (optional)
                        </label>
                        <input
                            id="offices"
                            type="number"
                            inputMode="numeric"
                            min={1}
                            className={fieldClass}
                            value={data.offices}
                            onChange={(e) => setData('offices', e.target.value)}
                        />
                        <InputError message={errors.offices} className="mt-1" />
                    </div>
                )}
                {partner && (
                    <div>
                        <label htmlFor="state" className="font-medium">
                            State (optional)
                        </label>
                        <select id="state" className={fieldClass} value={data.state} onChange={(e) => setData('state', e.target.value)}>
                            <option value="">Choose a state</option>
                            {STATES.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.state} className="mt-1" />
                    </div>
                )}
            </div>
            <div>
                <label htmlFor="message" className="font-medium">
                    {partner ? (
                        'Anything we should know? (optional)'
                    ) : (
                        <>
                            Your question
                            <Req />
                        </>
                    )}
                </label>
                <textarea
                    id="message"
                    rows={4}
                    required={!partner}
                    className={fieldClass}
                    value={data.message}
                    onChange={(e) => setData('message', e.target.value)}
                />
                <InputError message={errors.message} className="mt-1" />
            </div>
            <div className="absolute -left-[9999px]" aria-hidden="true">
                <label htmlFor="website">Leave this empty</label>
                <input id="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
            </div>
            <Turnstile onToken={onToken} />
            <InputError message={errors['cf-turnstile-response']} />
            <p className="text-brand-muted text-sm">
                We use these details only to reply to you. See our{' '}
                <a href="/collection-notice" className="underline">
                    collection notice
                </a>
                .
            </p>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-7 font-semibold text-white disabled:opacity-60"
            >
                {processing ? 'Sending…' : submitLabel}
            </button>
        </form>
    );
}
