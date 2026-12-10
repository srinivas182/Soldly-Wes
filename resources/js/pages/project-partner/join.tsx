import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import AuthLayout from '@/layouts/auth-layout';

const field = 'border-brand-line mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 font-normal';

/** A developer opens their project login (Sprint 18.4). */
export default function ProjectPartnerJoin({
    token,
    project,
    network,
    email,
    signed_in_as,
    has_account,
}: {
    token: string;
    project: string;
    network: string;
    email: string;
    signed_in_as: string | null;
    has_account: boolean;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm({ name: '', password: '', password_confirmation: '' });

    return (
        <AuthLayout title={project} description={`Follow sales by ${network}'s agents.`}>
            <Head title={project} />
            <InputError message={errors.email} className="text-center" />
            {signed_in_as !== null ? (
                signed_in_as.toLowerCase() === email ? (
                    <button
                        type="button"
                        className="bg-brand-ink min-h-11 w-full rounded-full font-semibold text-white"
                        onClick={() => router.post(`/project-partner/join/${token}`)}
                    >
                        Open {project}
                    </button>
                ) : (
                    <p className="text-center">
                        You’re signed in as {signed_in_as}, but this is for {email}.{' '}
                        <Link href="/logout" method="post" as="button" className="underline">
                            Sign out
                        </Link>
                        .
                    </p>
                )
            ) : has_account ? (
                <p className="text-center">
                    <Link href={`/project-partner/join/${token}/continue`} className="font-medium underline">
                        Sign in as {email} to continue
                    </Link>
                </p>
            ) : (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/project-partner/join/${token}/register`, { onFinish: () => form.reset('password', 'password_confirmation') });
                    }}
                >
                    <label className="font-medium">
                        Email
                        <input className={field} value={email} disabled />
                    </label>
                    <label className="font-medium">
                        Your name
                        <input className={field} autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </label>
                    <label className="font-medium">
                        Choose a password
                        <input
                            type="password"
                            autoComplete="new-password"
                            className={field}
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                        <InputError message={form.errors.password} />
                    </label>
                    <label className="font-medium">
                        Password again
                        <input
                            type="password"
                            autoComplete="new-password"
                            className={field}
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                    </label>
                    <button type="submit" className="bg-brand-ink min-h-11 rounded-full font-semibold text-white" disabled={form.processing}>
                        Create my login
                    </button>
                </form>
            )}
        </AuthLayout>
    );
}
