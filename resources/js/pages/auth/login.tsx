import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Mail } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { DemoSignIn, type DemoInfo } from '@/components/soldly/demo-banner';
import { EmailLinkForm, GoogleButton } from '@/components/soldly/passwordless';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    googleEnabled?: boolean;
}

/** Sign in (Sprint 19.3): Google, email and password, or an emailed sign-in link. */
export default function Login({ status, canResetPassword, googleEnabled = false }: LoginProps) {
    const { demo, brand } = usePage<SharedData & { demo?: DemoInfo | null }>().props;
    const [withLink, setWithLink] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Welcome back" description="Sign in to your seller, buyer or agency account." panel="sign-in">
            <Head title="Sign in" />

            {status && (
                <p role="status" className="mb-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {status}
                </p>
            )}

            {googleEnabled && (
                <>
                    <GoogleButton href="/auth/google" />
                    <div className="text-brand-muted my-5 flex items-center gap-3 text-xs" aria-hidden="true">
                        <span className="bg-brand-line h-px flex-1" />
                        or with email
                        <span className="bg-brand-line h-px flex-1" />
                    </div>
                </>
            )}

            {withLink ? (
                <div className="space-y-4">
                    <EmailLinkForm />
                    <button
                        type="button"
                        onClick={() => setWithLink(false)}
                        className="text-brand-green w-full text-center text-sm font-medium hover:underline"
                    >
                        Sign in with your password instead
                    </button>
                </div>
            ) : (
                <form className="flex flex-col gap-5" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="name@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password">Password</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ml-auto text-sm">
                                    Forgot password?
                                </TextLink>
                            )}
                        </div>
                        <PasswordInput
                            id="password"
                            required
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center gap-3">
                        <Checkbox
                            id="remember"
                            name="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) => setData('remember', checked === true)}
                        />
                        <Label htmlFor="remember" className="font-normal">
                            Keep me signed in on this device
                        </Label>
                    </div>

                    <Button type="submit" size="lg" className="w-full" disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Sign in
                    </Button>

                    <button
                        type="button"
                        onClick={() => setWithLink(true)}
                        className="text-brand-green inline-flex items-center justify-center gap-2 text-sm font-medium hover:underline"
                    >
                        <Mail className="size-4" aria-hidden="true" />
                        Email me a sign-in link instead
                    </button>
                </form>
            )}

            <p className="text-brand-muted mt-6 text-center text-sm">
                New to {brand?.name ?? 'SoldSolo'}? <TextLink href={route('register')}>Create an account</TextLink>
            </p>

            {demo && (
                <div className="border-brand-line mt-6 border-t pt-6">
                    <DemoSignIn demo={demo} />
                </div>
            )}
        </AuthLayout>
    );
}
