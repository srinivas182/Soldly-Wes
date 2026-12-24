import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

type ChallengeForm = {
    code: string;
    recovery_code: string;
    trust_device: boolean;
};

interface ChallengeProps {
    testSite?: boolean;
    /** Sprint 62.2: trust this device so it skips the code (never for HQ staff). */
    canTrust?: boolean;
    trustDays?: number;
}

export default function TwoFactorChallenge({ testSite = false, canTrust = false, trustDays = 30 }: ChallengeProps) {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<ChallengeForm>({
        code: '',
        recovery_code: '',
        trust_device: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.login.store'), { onFinish: () => reset('code', 'recovery_code') });
    };

    const toggle = () => {
        setUseRecovery(!useRecovery);
        reset('code', 'recovery_code');
    };

    return (
        <AuthLayout
            title="Two-step login"
            panel="secure"
            description={
                useRecovery
                    ? 'Enter one of your recovery codes.'
                    : testSite
                      ? 'Test site: enter the test code you were given.'
                      : 'Enter the 6-digit code from your authenticator app.'
            }
        >
            <Head title="Two-step login" />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                {useRecovery ? (
                    <div className="grid gap-2">
                        <Label htmlFor="recovery_code">Recovery code</Label>
                        <Input
                            id="recovery_code"
                            autoFocus
                            autoComplete="off"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                            placeholder="XXXXX-XXXXX"
                        />
                        <InputError message={errors.recovery_code} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="code">Authentication code</Label>
                        <Input
                            id="code"
                            autoFocus
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={6}
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            placeholder="123456"
                        />
                        <InputError message={errors.code} />
                    </div>
                )}

                {canTrust && (
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="trust_device"
                            checked={data.trust_device}
                            onCheckedChange={(checked) => setData('trust_device', checked === true)}
                        />
                        <Label htmlFor="trust_device" className="leading-snug font-normal">
                            Trust this device for {trustDays} days
                            <span className="text-muted-foreground block text-sm">
                                Only on a device you don't share. It won't ask for a code here until then.
                            </span>
                        </Label>
                    </div>
                )}

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Continue
                </Button>

                <button type="button" onClick={toggle} className="text-muted-foreground text-center text-sm underline underline-offset-4">
                    {useRecovery ? 'Use an authentication code instead' : 'Use a recovery code instead'}
                </button>
            </form>
        </AuthLayout>
    );
}
