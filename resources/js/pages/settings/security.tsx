import { Link, router, useForm } from '@inertiajs/react';
import { Laptop, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import SettingsLayout from '@/layouts/settings/layout';

export interface SecurityDevice {
    id: number;
    label: string;
    ip: string | null;
    last_used_at: string | null;
    first_seen_at: string | null;
    trusted_until: string | null;
    current: boolean;
}

interface SecurityProps {
    devices: SecurityDevice[];
    twoFactor: boolean;
    canTrust: boolean;
    trustDays: number;
    status: string | null;
}

/** "Just now", "12 minutes ago", "3 days ago", then the date. */
export function lastUsed(iso: string | null, now = Date.now()): string {
    if (!iso) return 'Not used yet';
    const minutes = Math.round((now - new Date(iso).getTime()) / 60_000);
    if (minutes < 2) return 'Active now';
    if (minutes < 60) return `${minutes} minutes ago`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return hours === 1 ? '1 hour ago' : `${hours} hours ago`;
    const days = Math.round(hours / 24);
    if (days < 14) return days === 1 ? 'Yesterday' : `${days} days ago`;
    return new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });
}

function trustedLabel(iso: string): string {
    return `Two-step code skipped until ${new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}`;
}

/** Settings → Security (Sprint 62.2): where you're signed in, sign out one or all, trusted devices. */
export default function Security({ devices, twoFactor, canTrust, trustDays, status }: SecurityProps) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ password: '' });
    const others = devices.filter((d) => !d.current).length;

    const signOutOthers: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('security.sign-out-others'), {
            preserveScroll: true,
            onSuccess: () => setConfirming(false),
            onFinish: () => form.reset(),
        });
    };

    return (
        <SettingsLayout title="Security">
            <div className="space-y-6">
                <HeadingSmall
                    title="Where you're signed in"
                    description="Browsers and phones signed in to your account. Sign out any you don't recognise."
                />

                {status && (
                    <p role="status" className="rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        {status}
                    </p>
                )}

                {devices.length === 0 ? (
                    <p className="text-brand-muted text-sm">No devices yet. They appear here the next time you sign in.</p>
                ) : (
                    <ul className="divide-brand-line border-brand-line divide-y rounded-xl border">
                        {devices.map((d) => (
                            <li key={d.id} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex min-w-0 gap-3">
                                    <Laptop aria-hidden className="text-brand-muted mt-0.5 size-5 shrink-0" />
                                    <div className="min-w-0">
                                        <p className="text-brand-ink font-medium">
                                            {d.label}
                                            {d.current && (
                                                <span className="ml-2 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800">
                                                    This device
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            {d.current ? 'Active now' : lastUsed(d.last_used_at)}
                                            {d.ip ? `, IP ${d.ip}` : ''}
                                        </p>
                                        {d.trusted_until && (
                                            <p className="mt-1 inline-flex items-center gap-1 text-sm text-emerald-800">
                                                <ShieldCheck aria-hidden className="size-4" />
                                                {trustedLabel(d.trusted_until)}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex shrink-0 flex-wrap gap-2">
                                    {d.trusted_until && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => router.post(route('security.device.stop-trusting', d.id), {}, { preserveScroll: true })}
                                        >
                                            Stop trusting
                                        </Button>
                                    )}
                                    {!d.current && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`Sign out ${d.label}`}
                                            onClick={() => router.post(route('security.device.sign-out', d.id), {}, { preserveScroll: true })}
                                        >
                                            Sign out
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {others > 0 &&
                    (confirming ? (
                        <form onSubmit={signOutOthers} className="border-brand-line space-y-3 rounded-xl border p-4">
                            <Label htmlFor="password">Enter your password to sign out every other device</Label>
                            <PasswordInput
                                id="password"
                                autoComplete="current-password"
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                            />
                            <InputError message={form.errors.password} />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={form.processing}>
                                    Sign out everywhere else
                                </Button>
                                <Button type="button" variant="ghost" onClick={() => setConfirming(false)}>
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <Button variant="outline" onClick={() => setConfirming(true)}>
                            Sign out everywhere else
                        </Button>
                    ))}
            </div>

            <div className="space-y-3">
                <HeadingSmall title="Keeping your account safe" />
                <ul className="text-brand-muted list-disc space-y-1 pl-5 text-sm">
                    <li>We email you when your account signs in on a new device, with a button to secure it if it wasn't you.</li>
                    <li>Changing your password signs out every other device.</li>
                    {canTrust && twoFactor && <li>At the two-step code, you can trust a device for {trustDays} days so it doesn't ask each time.</li>}
                </ul>
                {!twoFactor && (
                    <p className="text-sm">
                        <Link href="/settings/two-factor" className="text-brand-green font-medium underline underline-offset-4">
                            Turn on two-step login
                        </Link>{' '}
                        for the strongest protection.
                    </p>
                )}
            </div>
        </SettingsLayout>
    );
}
