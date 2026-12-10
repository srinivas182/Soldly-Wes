import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import AuthLayout from '@/layouts/auth-layout';
import { monthlyFee } from '@/pages/storefront/network-join';
import { type SharedData } from '@/types';

type Props = {
    token: string;
    member: { name: string; email: string; type: string; fee_cents: number; trial_days: number; signed: boolean; status: string };
    network: { name: string };
    agreement: { title: string; body: string; version: number };
    account: { email: string; matches: boolean } | null;
    has_account: boolean;
};

const field = 'border-brand-line mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 font-normal';
const button = 'bg-brand-ink min-h-11 w-full rounded-full px-6 font-semibold text-white disabled:opacity-60';

/** An approved agent finishes joining a network (Sprint 18.1): account, agreement, then card. */
export default function FinishJoining({ token, member, network, agreement, account, has_account }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const register = useForm({ name: member.name, password: '', password_confirmation: '' });
    const sign = useForm<{ name: string; agree: boolean }>({ name: '', agree: false });
    const pay = useForm({});
    const base = `/network/join/${token}`;
    const step = account === null || !account.matches ? 1 : !member.signed ? 2 : 3;

    const submitRegister: FormEventHandler = (e) => {
        e.preventDefault();
        register.post(`${base}/register`, { onFinish: () => register.reset('password', 'password_confirmation') });
    };
    const submitSign: FormEventHandler = (e) => {
        e.preventDefault();
        sign.post(`${base}/sign`, { preserveScroll: true });
    };

    return (
        <AuthLayout title={`Join ${network.name}`} description={`${member.type}, ${monthlyFee(member.fee_cents).toLowerCase()}`}>
            <Head title={`Join ${network.name}`} />
            <ol className="text-brand-muted mb-4 flex justify-between text-sm" aria-label="Steps">
                {['Your account', 'Agreement', member.fee_cents > 0 ? 'Monthly fee' : 'Done'].map((label, i) => (
                    <li
                        key={label}
                        aria-current={step === i + 1 ? 'step' : undefined}
                        className={step === i + 1 ? 'text-brand-ink font-semibold' : ''}
                    >
                        {i + 1}. {label}
                    </li>
                ))}
            </ol>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-brand-cream mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            {step === 1 &&
                (account !== null ? (
                    <p className="text-center">
                        You’re signed in as {account.email}, but the network approved {member.email}.{' '}
                        <Link href="/logout" method="post" as="button" className="underline">
                            Sign out
                        </Link>{' '}
                        and sign in with that email.
                    </p>
                ) : has_account ? (
                    <p className="text-center">
                        You already have a Soldly account with {member.email}.{' '}
                        <Link href={`${base}/continue`} className="font-medium underline">
                            Sign in to continue
                        </Link>
                        .
                    </p>
                ) : (
                    <form onSubmit={submitRegister} className="grid gap-4">
                        <label className="font-medium">
                            Email
                            <input className={field} value={member.email} disabled />
                        </label>
                        <label className="font-medium">
                            Your name
                            <input
                                className={field}
                                autoComplete="name"
                                value={register.data.name}
                                onChange={(e) => register.setData('name', e.target.value)}
                            />
                            <InputError message={register.errors.name} />
                        </label>
                        <label className="font-medium">
                            Choose a password
                            <input
                                type="password"
                                className={field}
                                autoComplete="new-password"
                                value={register.data.password}
                                onChange={(e) => register.setData('password', e.target.value)}
                            />
                            <InputError message={register.errors.password} />
                        </label>
                        <label className="font-medium">
                            Password again
                            <input
                                type="password"
                                className={field}
                                autoComplete="new-password"
                                value={register.data.password_confirmation}
                                onChange={(e) => register.setData('password_confirmation', e.target.value)}
                            />
                        </label>
                        <button type="submit" className={button} disabled={register.processing}>
                            Create my account
                        </button>
                    </form>
                ))}

            {step === 2 && (
                <form onSubmit={submitSign} className="grid gap-4">
                    <h2 className="text-lg font-semibold">{agreement.title}</h2>
                    <div
                        className="border-brand-line max-h-72 overflow-y-auto rounded-xl border bg-white p-4 text-sm whitespace-pre-line"
                        tabIndex={0}
                        aria-label="Agreement text"
                    >
                        {agreement.body}
                    </div>
                    <p className="text-brand-muted text-xs">Version {agreement.version}. You’ll get a copy by email when you’ve signed.</p>
                    <label className="font-medium">
                        Type your full name to sign
                        <input className={field} autoComplete="name" value={sign.data.name} onChange={(e) => sign.setData('name', e.target.value)} />
                        <InputError message={sign.errors.name} />
                    </label>
                    <label className="flex items-start gap-2 text-sm">
                        <input type="checkbox" className="mt-1" checked={sign.data.agree} onChange={(e) => sign.setData('agree', e.target.checked)} />
                        <span>I agree to this agreement, and that typing my name is my signature.</span>
                    </label>
                    <InputError message={sign.errors.agree} />
                    <button type="submit" className={button} disabled={sign.processing}>
                        Sign the agreement
                    </button>
                </form>
            )}

            {step === 3 && (
                <div className="grid gap-4">
                    <p>
                        Last step: add a card for your monthly fee of {monthlyFee(member.fee_cents).toLowerCase().replace(' a month', '')}
                        {member.trial_days > 0 ? `, starting after your ${member.trial_days} free days` : ''}. Payments go to {network.name} through
                        Stripe.
                    </p>
                    <InputError message={errors.payment} />
                    <button type="button" className={button} disabled={pay.processing} onClick={() => pay.post(`${base}/pay`)}>
                        Add my card
                    </button>
                </div>
            )}
        </AuthLayout>
    );
}
