// Components
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface VerifyEmailProps {
    status?: string;
    email?: string;
    /** The test site accepts 123456 (Sprint 53.2). */
    testCode?: boolean;
}

/**
 * Confirm your email (Sprint 53.2, owner test 1g): with a six-digit code, sent on request, or with the link in the
 * email we sent at sign-up. On the test site 123456 works.
 */
export default function VerifyEmail({ status, email, testCode = false }: VerifyEmailProps) {
    const code = useForm({ code: '' });
    const send = useForm({});
    const link = useForm({});

    const submitCode: FormEventHandler = (e) => {
        e.preventDefault();
        code.post(route('verification.code'));
    };
    const sendCode: FormEventHandler = (e) => {
        e.preventDefault();
        send.post(route('verification.code.send'), { preserveScroll: true });
    };
    const resendLink: FormEventHandler = (e) => {
        e.preventDefault();
        link.post(route('verification.send'));
    };

    return (
        <AuthLayout
            title="Confirm your email"
            description={`Enter the 6-digit code we email to ${email ?? 'you'}, or open the link we sent when you signed up.`}
            panel="secure"
        >
            <Head title="Confirm your email" />

            {status === 'verification-link-expired' && (
                <div role="status" className="mb-4 text-center text-sm font-medium">
                    That link has expired or was already used. Use a code instead, or ask for a new link.
                </div>
            )}
            {status === 'verification-link-sent' && (
                <div role="status" className="mb-4 text-center text-sm font-medium text-green-700">
                    A new link is on its way to your email.
                </div>
            )}
            {status === 'verification-code-sent' && (
                <div role="status" className="mb-4 text-center text-sm font-medium text-green-700">
                    We emailed you a 6-digit code. It works for 15 minutes.
                </div>
            )}

            <form onSubmit={submitCode} className="space-y-3">
                <Label htmlFor="code">6-digit code</Label>
                <Input
                    id="code"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    value={code.data.code}
                    onChange={(e) => {
                        code.setData('code', e.target.value.replace(/\D/g, ''));
                        code.clearErrors('code');
                    }}
                    aria-invalid={code.errors.code ? true : undefined}
                    aria-describedby={testCode ? 'code-hint' : undefined}
                />
                {testCode && (
                    <p id="code-hint" className="text-muted-foreground text-sm">
                        Test site: you can also enter 123456.
                    </p>
                )}
                <InputError message={code.errors.code} />
                <Button className="w-full" disabled={code.processing}>
                    {code.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Confirm my email
                </Button>
            </form>

            <div className="mt-6 space-y-3 text-center">
                <form onSubmit={sendCode}>
                    <Button variant="secondary" disabled={send.processing}>
                        {send.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Email me a code
                    </Button>
                </form>
                <form onSubmit={resendLink}>
                    <button type="submit" disabled={link.processing} className="text-sm underline underline-offset-4">
                        Send the link again instead
                    </button>
                </form>
                <TextLink href={route('logout')} method="post" className="mx-auto block text-sm">
                    Log out
                </TextLink>
            </div>
        </AuthLayout>
    );
}
