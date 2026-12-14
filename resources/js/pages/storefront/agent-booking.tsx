import { router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type SlotDay, SlotPicker } from '@/components/soldly/slot-picker';
import StorefrontLayout from '@/layouts/storefront-layout';

export interface AgentBookingProps {
    agent: { name: string; site_path: string };
    away: { name: string; until: string | null } | null;
    kinds: { key: string; label: string; minutes: number }[];
    kind: string | null;
    days: SlotDay[];
    timezone: string;
    book_url: string;
}

const field = 'border-brand-line mt-1 block min-h-11 w-full rounded-xl border bg-white px-4 py-2.5';

/** Book a call, a video call or an appraisal straight into an agent's free times (Sprint 33.3). */
export default function AgentBooking({ agent, away, kinds, kind, days, timezone, book_url }: AgentBookingProps) {
    const form = useForm({ kind: kind ?? '', starts_at: '', name: '', email: '', mobile: '', address: '', notes: '', website: '' });
    const first = agent.name.split(' ')[0];
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(book_url, { preserveScroll: true });
    };

    return (
        <StorefrontLayout title={`Book a time with ${agent.name}`} bot={false}>
            <div className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold">Book a time with {agent.name}</h1>
                {away && (
                    <p className="bg-brand-cream mt-3 rounded-xl p-3 text-sm">
                        {away.name} is away{away.until ? ` until ${new Date(away.until).toLocaleDateString('en-AU', { dateStyle: 'long' })}` : ''}, so
                        you’re booking with {agent.name}, who is looking after their clients.
                    </p>
                )}
                {kinds.length === 0 ? (
                    <p className="mt-4">
                        {first} isn’t taking bookings online right now.{' '}
                        <a href={agent.site_path} className="underline">
                            Send a message instead
                        </a>
                        .
                    </p>
                ) : (
                    <form onSubmit={submit} className="mt-6 grid gap-6" noValidate>
                        <fieldset>
                            <legend className="font-semibold">What would you like?</legend>
                            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                                {kinds.map((k) => (
                                    <label
                                        key={k.key}
                                        className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border p-3 text-sm ${form.data.kind === k.key ? 'border-brand-green bg-tone-green-bg' : 'border-brand-line bg-white'}`}
                                    >
                                        <input
                                            type="radio"
                                            name="kind"
                                            value={k.key}
                                            checked={form.data.kind === k.key}
                                            onChange={() => router.get(book_url, { kind: k.key }, { preserveScroll: true, preserveState: false })}
                                        />
                                        <span>
                                            {k.label}
                                            <span className="text-brand-muted block text-xs">{k.minutes} minutes</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>

                        <fieldset>
                            <legend className="font-semibold">When?</legend>
                            <p className="text-brand-muted mb-2 text-xs">Times are in {timezone.replace('Australia/', '').replace('_', ' ')} time.</p>
                            <SlotPicker days={days} value={form.data.starts_at || null} onChange={(s) => form.setData('starts_at', s)} />
                            <InputError message={form.errors.starts_at} />
                        </fieldset>

                        <fieldset className="grid gap-3">
                            <legend className="font-semibold">Your details</legend>
                            <label className="text-sm font-medium">
                                Name
                                <input
                                    className={field}
                                    autoComplete="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="text-sm font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                            <label className="text-sm font-medium">
                                Mobile (for a text reminder)
                                <input
                                    type="tel"
                                    className={field}
                                    autoComplete="tel"
                                    value={form.data.mobile}
                                    onChange={(e) => form.setData('mobile', e.target.value)}
                                />
                                <InputError message={form.errors.mobile} />
                            </label>
                            {form.data.kind === 'appraisal' && (
                                <label className="text-sm font-medium">
                                    Address of the home
                                    <input
                                        className={field}
                                        autoComplete="street-address"
                                        value={form.data.address}
                                        onChange={(e) => form.setData('address', e.target.value)}
                                    />
                                    <InputError message={form.errors.address} />
                                </label>
                            )}
                            <label className="text-sm font-medium">
                                Anything {first} should know? (optional)
                                <textarea
                                    rows={3}
                                    className={field}
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </label>
                            <label className="sr-only" aria-hidden="true">
                                Leave this empty
                                <input
                                    tabIndex={-1}
                                    autoComplete="off"
                                    value={form.data.website}
                                    onChange={(e) => form.setData('website', e.target.value)}
                                />
                            </label>
                        </fieldset>

                        <div>
                            <button
                                type="submit"
                                disabled={form.processing || form.data.starts_at === ''}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                            >
                                Book this time
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </StorefrontLayout>
    );
}
