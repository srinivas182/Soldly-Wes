import { Head, Link, router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

interface SecureAccountProps {
    device: string;
    when: string | null;
    ip: string | null;
    confirmUrl: string | null;
    done: boolean;
}

/** "This wasn't me" from the new-device email (Sprint 62.2): confirm, then every device is signed out. */
export default function SecureAccount({ device, when, ip, confirmUrl, done }: SecureAccountProps) {
    const [processing, setProcessing] = useState(false);

    if (done) {
        return (
            <AuthLayout
                title="Your account is secured"
                panel="secure"
                description="Every device is signed out, including the one you didn't recognise."
            >
                <Head title="Account secured" />
                <div className="space-y-4 text-sm">
                    <p>We've emailed you a link to set a new password. Use it before you sign in again.</p>
                    <p>If you use the same password anywhere else, change it there too.</p>
                    <Button asChild className="w-full">
                        <Link href="/login">Go to sign in</Link>
                    </Button>
                </div>
            </AuthLayout>
        );
    }

    const secure = () => {
        if (!confirmUrl) return;
        setProcessing(true);
        router.post(confirmUrl, {}, { onFinish: () => setProcessing(false) });
    };

    return (
        <AuthLayout title="Secure your account" panel="secure" description="Someone signed in to your account on a device it hadn't used before.">
            <Head title="Secure your account" />
            <div className="space-y-4 text-sm">
                <dl className="border-brand-line space-y-1 rounded-xl border p-4">
                    <div>
                        <dt className="text-brand-muted inline">Device: </dt>
                        <dd className="inline font-medium">{device}</dd>
                    </div>
                    {when && (
                        <div>
                            <dt className="text-brand-muted inline">When: </dt>
                            <dd className="inline">{when} (Sydney time)</dd>
                        </div>
                    )}
                    {ip && (
                        <div>
                            <dt className="text-brand-muted inline">IP address: </dt>
                            <dd className="inline">{ip}</dd>
                        </div>
                    )}
                </dl>
                <p>If this wasn't you, secure your account. We'll sign out every device and email you a link to set a new password.</p>
                <Button className="w-full" onClick={secure} disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Secure my account
                </Button>
                <p className="text-brand-muted">If it was you, you can close this page.</p>
            </div>
        </AuthLayout>
    );
}
