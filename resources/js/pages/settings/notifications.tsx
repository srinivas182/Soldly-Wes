import { router } from '@inertiajs/react';

import HeadingSmall from '@/components/heading-small';
import SettingsLayout from '@/layouts/settings/layout';

export interface PhoneNotificationsProps {
    kinds: { key: string; label: string }[];
    preferences: Record<string, boolean>;
    devices: { id: number; label: string; last_seen: string | null; this_one: boolean }[];
    push_ready: boolean;
}

/** Settings → Phone notifications (Sprint 15B.2): which kinds reach the app, and which phones get them. */
export default function PhoneNotifications({ kinds, preferences, devices, push_ready }: PhoneNotificationsProps) {
    const save = (key: string, on: boolean) =>
        router.put('/settings/notifications', { preferences: { ...preferences, [key]: on } }, { preserveScroll: true });

    return (
        <SettingsLayout title="Phone notifications">
            <div className="space-y-6">
                <HeadingSmall
                    title="Phone notifications"
                    description="What the app tells you straight away. Emails and the bell still show everything. Between 9pm and 7am (Sydney time) notifications wait until morning, except offers."
                />
                {!push_ready && (
                    <p role="status" className="rounded-md bg-neutral-100 p-3 text-sm text-neutral-700">
                        Phone notifications are being set up. Your choices are saved and start working as soon as they are ready.
                    </p>
                )}
                <fieldset className="space-y-3">
                    <legend className="sr-only">Send me</legend>
                    {kinds.map((k) => (
                        <label key={k.key} className="flex items-center gap-3 text-sm">
                            <input type="checkbox" checked={preferences[k.key] ?? true} onChange={(e) => save(k.key, e.target.checked)} />
                            <span>{k.label}</span>
                        </label>
                    ))}
                </fieldset>

                <div>
                    <h3 className="text-sm font-semibold">Your phones</h3>
                    {devices.length === 0 ? (
                        <p className="mt-2 text-sm text-neutral-600">
                            None yet. Sign in to the app on your phone and allow notifications when it asks.
                        </p>
                    ) : (
                        <ul className="mt-2 divide-y divide-neutral-100">
                            {devices.map((d) => (
                                <li key={d.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span>
                                        {d.label}
                                        {d.this_one ? ' (this phone)' : ''}
                                        {d.last_seen ? <span className="text-neutral-600"> · last used {d.last_seen}</span> : null}
                                    </span>
                                    <button
                                        type="button"
                                        className="text-brand-green font-medium underline"
                                        onClick={() => router.delete(`/settings/notifications/devices/${d.id}`, { preserveScroll: true })}
                                    >
                                        Stop notifications
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </SettingsLayout>
    );
}
