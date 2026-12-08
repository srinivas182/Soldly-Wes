import { Head, router, useForm } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Two-step login', href: '/settings/two-factor' }];

interface TwoFactorProps {
    enabled: boolean;
    settingUp: boolean;
    required: boolean;
    qrCodeUri: string | null;
    secret: string | null;
    recoveryCodes: string[];
    status: string | null;
}

const statusMessages: Record<string, string> = {
    'two-factor-enabled': 'Two-step login is on. Keep your recovery codes somewhere safe.',
    'two-factor-disabled': 'Two-step login is off.',
    'recovery-codes-generated': 'New recovery codes created. Your old codes no longer work.',
    'two-factor-required': 'Your account needs two-step login before you can continue.',
};

export default function TwoFactor({ enabled, settingUp, required, qrCodeUri, secret, recoveryCodes, status }: TwoFactorProps) {
    const { data, setData, post, processing, errors, reset } = useForm({ code: '' });

    const confirm: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.confirm'), { preserveScroll: true, onFinish: () => reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Two-step login" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Two-step login"
                        description="Add a code from an authenticator app (such as Google Authenticator or Microsoft Authenticator) to every sign-in."
                    />

                    {status && statusMessages[status] && (
                        <p role="status" className="rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                            {statusMessages[status]}
                        </p>
                    )}

                    {!enabled && !settingUp && (
                        <div className="space-y-4">
                            <p className="text-muted-foreground text-sm">
                                {required ? 'Platform staff must use two-step login.' : 'Two-step login is off.'}
                            </p>
                            <Button onClick={() => router.post(route('two-factor.store'))}>Turn on two-step login</Button>
                        </div>
                    )}

                    {settingUp && qrCodeUri && (
                        <div className="space-y-6">
                            <ol className="list-decimal space-y-2 pl-5 text-sm">
                                <li>Scan this QR code with your authenticator app.</li>
                                <li>Enter the 6-digit code the app shows.</li>
                                <li>Save your recovery codes somewhere safe.</li>
                            </ol>
                            <div className="inline-block rounded-lg bg-white p-4">
                                <QRCodeSVG value={qrCodeUri} size={180} title="QR code for your authenticator app" />
                            </div>
                            {secret && (
                                <p className="text-sm">
                                    Can't scan it? Enter this key instead: <code className="font-mono font-semibold">{secret}</code>
                                </p>
                            )}
                            <form onSubmit={confirm} className="grid max-w-xs gap-2">
                                <Label htmlFor="code">6-digit code</Label>
                                <Input
                                    id="code"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                />
                                <InputError message={errors.code} />
                                <Button type="submit" disabled={processing}>
                                    Confirm
                                </Button>
                            </form>
                        </div>
                    )}

                    {recoveryCodes.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">Recovery codes</h3>
                            <p className="text-muted-foreground text-sm">Each code works once, if you lose access to your authenticator app.</p>
                            <ul className="bg-muted grid max-w-sm grid-cols-2 gap-1 rounded-md p-4 font-mono text-sm">
                                {recoveryCodes.map((code) => (
                                    <li key={code}>{code}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {enabled && (
                        <div className="flex flex-wrap gap-3">
                            <Button variant="outline" onClick={() => router.post(route('two-factor.recovery-codes'))}>
                                Create new recovery codes
                            </Button>
                            {!required && (
                                <Button variant="destructive" onClick={() => router.delete(route('two-factor.destroy'))}>
                                    Turn off two-step login
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
