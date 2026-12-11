import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';

interface AcceptInvitationProps {
    token: string;
    valid: boolean;
    agency: string | null;
    role: string | null;
    email: string | null;
    hasAccount: boolean;
    signedInAs: string | null;
}

/** Join an agency team from an emailed invitation. */
export default function AcceptInvitation({ token, valid, agency, role, email, hasAccount, signedInAs }: AcceptInvitationProps) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm({ name: '', password: '', password_confirmation: '' });

    const register: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/invitations/${token}/register`, { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    if (!valid) {
        return (
            <AuthLayout title="This invitation has expired" description="Invitation links work for 7 days and only once.">
                <Head title="Invitation expired" />
                <p className="text-center">Ask the person who invited you to send a new one.</p>
            </AuthLayout>
        );
    }

    const description = `You have been invited to join ${agency} as ${role}.`;
    const sameEmail = signedInAs !== null && signedInAs.toLowerCase() === email?.toLowerCase();

    return (
        <AuthLayout title={`Join ${agency}`} description={description} panel="sign-up">
            <Head title={`Join ${agency}`} />
            <InputError message={errors.invitation} className="text-center" />

            {signedInAs !== null ? (
                sameEmail ? (
                    <Button className="w-full" onClick={() => router.post(`/invitations/${token}/accept`)}>
                        Accept and join {agency}
                    </Button>
                ) : (
                    <p className="text-center">
                        You are signed in as {signedInAs}, but this invitation is for {email}.{' '}
                        <Link href="/logout" method="post" as="button" className="underline">
                            Sign out
                        </Link>{' '}
                        and sign in with that email.
                    </p>
                )
            ) : hasAccount ? (
                <p className="text-center">
                    You already have a SoldSolo account with {email}.{' '}
                    <Link href="/login" className="font-medium underline">
                        Sign in to accept
                    </Link>
                    .
                </p>
            ) : (
                <form onSubmit={register} className="flex flex-col gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input id="email" value={email ?? ''} disabled />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="name">Your name</Label>
                        <Input id="name" autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password">Choose a password</Label>
                        <PasswordInput
                            id="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                        <InputError message={form.errors.password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Confirm password</Label>
                        <PasswordInput
                            id="password_confirmation"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Join {agency}
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}
