import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

export type MembershipTypeOption = {
    id: number;
    name: string;
    description: string | null;
    monthly_fee_cents: number;
    trial_days: number;
    can_list: boolean;
};

export type StateRules = { code: string; name: string; own: string[]; registered: string };

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 font-normal outline-none focus-visible:ring-2';

export function monthlyFee(cents: number): string {
    if (cents === 0) return 'No monthly fee';
    const dollars = cents / 100;

    return `$${dollars.toLocaleString('en-AU', { minimumFractionDigits: cents % 100 === 0 ? 0 : 2, maximumFractionDigits: 2 })} a month`;
}

type JoinForm = {
    membership_type_id: string;
    name: string;
    email: string;
    mobile: string;
    state: string;
    licence_basis: string;
    licence_kind: string;
    licence_number: string;
    licence_expires_at: string;
    other_agency: string;
    abn: string;
    pi_insurer: string;
    pi_expires_at: string;
    agree: boolean;
    ref: string;
};

/** "Join our network" (Sprint 18.1): membership types, then one application form. */
export default function NetworkJoin({
    network,
    types,
    states,
    licensed_states,
    ref = null,
}: {
    network: { name: string; intro: string | null };
    types: MembershipTypeOption[];
    states: StateRules[];
    licensed_states: string[];
    ref?: string | null;
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<JoinForm>({
        membership_type_id: types.length === 1 ? String(types[0].id) : '',
        name: '',
        email: '',
        mobile: '',
        state: '',
        licence_basis: 'own',
        licence_kind: '',
        licence_number: '',
        licence_expires_at: '',
        other_agency: '',
        abn: '',
        pi_insurer: '',
        pi_expires_at: '',
        agree: false,
        ref: ref ?? '',
    });
    const rules = states.find((s) => s.code === form.data.state);
    const kinds = rules ? (form.data.licence_basis === 'own' ? rules.own : [rules.registered]) : [];
    const canRegister = licensed_states.includes(form.data.state);
    const sent = typeof flash.status === 'string' && flash.status.startsWith('Thanks');

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/join-our-network', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <StorefrontLayout title="Join our network">
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Join {network.name}</h1>
                <p className="text-brand-muted mt-3 text-lg whitespace-pre-line">
                    {network.intro ??
                        'Work as an independent agent with our brand, tools and support. You pay your own monthly fee, and you can keep your own agency where your licence allows it.'}
                </p>

                <h2 className="mt-8 text-2xl font-semibold">Ways to join</h2>
                <ul className="mt-3 grid gap-3 sm:grid-cols-2">
                    {types.map((t) => (
                        <li key={t.id} className="border-brand-line rounded-xl border bg-white p-4">
                            <p className="font-semibold">{t.name}</p>
                            <p className="mt-1 text-lg font-bold">{monthlyFee(t.monthly_fee_cents)}</p>
                            {t.trial_days > 0 && <p className="text-brand-muted text-sm">First {t.trial_days} days free</p>}
                            {t.description && <p className="mt-2 text-sm">{t.description}</p>}
                            {!t.can_list && (
                                <p className="text-brand-muted mt-2 text-sm">
                                    For referrals only: you pass on buyers and sellers, you don’t list homes.
                                </p>
                            )}
                        </li>
                    ))}
                </ul>

                {sent ? (
                    <p role="status" className="bg-brand-cream mt-8 rounded-xl p-4 font-semibold">
                        {String(flash.status)}
                    </p>
                ) : (
                    <form onSubmit={submit} className="mt-8 grid gap-4" noValidate>
                        <h2 className="text-2xl font-semibold">Apply</h2>
                        <label className="font-medium">
                            Membership type
                            <select
                                className={field}
                                value={form.data.membership_type_id}
                                onChange={(e) => form.setData('membership_type_id', e.target.value)}
                            >
                                <option value="">Choose…</option>
                                {types.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}, {monthlyFee(t.monthly_fee_cents).toLowerCase()}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.membership_type_id} />
                        </label>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="font-medium">
                                Full name
                                <input
                                    className={field}
                                    autoComplete="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                            <label className="font-medium">
                                Mobile
                                <input
                                    type="tel"
                                    className={field}
                                    autoComplete="tel"
                                    value={form.data.mobile}
                                    onChange={(e) => form.setData('mobile', e.target.value)}
                                />
                                <InputError message={form.errors.mobile} />
                            </label>
                            <label className="font-medium">
                                State you work in
                                <select
                                    className={field}
                                    value={form.data.state}
                                    onChange={(e) => form.setData((d) => ({ ...d, state: e.target.value, licence_kind: '' }))}
                                >
                                    <option value="">Choose…</option>
                                    {states.map((s) => (
                                        <option key={s.code} value={s.code}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.state} />
                            </label>
                        </div>

                        <fieldset className="grid gap-2">
                            <legend className="font-medium">Your licence</legend>
                            <label className="flex min-h-11 items-center gap-2">
                                <input
                                    type="radio"
                                    name="licence_basis"
                                    checked={form.data.licence_basis === 'own'}
                                    onChange={() => form.setData((d) => ({ ...d, licence_basis: 'own', licence_kind: '' }))}
                                />
                                I hold my own agent’s licence
                            </label>
                            <label className="flex min-h-11 items-center gap-2">
                                <input
                                    type="radio"
                                    name="licence_basis"
                                    checked={form.data.licence_basis === 'registered'}
                                    disabled={form.data.state !== '' && !canRegister}
                                    onChange={() =>
                                        form.setData((d) => ({ ...d, licence_basis: 'registered', licence_kind: rules?.registered ?? '' }))
                                    }
                                />
                                I’m registered to work under a licensed agent
                            </label>
                            {form.data.state !== '' && !canRegister && (
                                <p className="text-brand-muted text-sm">
                                    The network can’t take registered agents in {rules?.name} yet: you’ll need your own licence there.
                                </p>
                            )}
                            {form.data.licence_basis === 'registered' && (
                                <p className="text-brand-muted text-sm">
                                    You’ll be the network’s employee, supervised by its licensee in charge, and you can’t work for another agency at
                                    the same time.
                                </p>
                            )}
                            <InputError message={form.errors.licence_basis} />
                        </fieldset>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="font-medium">
                                Licence or registration type
                                <select
                                    className={field}
                                    value={form.data.licence_kind}
                                    onChange={(e) => form.setData('licence_kind', e.target.value)}
                                    disabled={!rules}
                                >
                                    <option value="">{rules ? 'Choose…' : 'Choose your state first'}</option>
                                    {kinds.map((k) => (
                                        <option key={k} value={k}>
                                            {k}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.licence_kind} />
                            </label>
                            <label className="font-medium">
                                Licence or registration number
                                <input
                                    className={field}
                                    value={form.data.licence_number}
                                    onChange={(e) => form.setData('licence_number', e.target.value)}
                                />
                                <InputError message={form.errors.licence_number} />
                            </label>
                            <label className="font-medium">
                                Expiry date
                                <input
                                    type="date"
                                    className={field}
                                    value={form.data.licence_expires_at}
                                    onChange={(e) => form.setData('licence_expires_at', e.target.value)}
                                />
                                <InputError message={form.errors.licence_expires_at} />
                            </label>
                            {form.data.licence_basis === 'own' && (
                                <label className="font-medium">
                                    Agency you also work with (optional)
                                    <input
                                        className={field}
                                        value={form.data.other_agency}
                                        onChange={(e) => form.setData('other_agency', e.target.value)}
                                    />
                                    <InputError message={form.errors.other_agency} />
                                </label>
                            )}
                            <label className="font-medium">
                                ABN (optional)
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={form.data.abn}
                                    onChange={(e) => form.setData('abn', e.target.value)}
                                />
                                <InputError message={form.errors.abn} />
                                <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                            </label>
                            <label className="font-medium">
                                Professional indemnity insurer (optional)
                                <input className={field} value={form.data.pi_insurer} onChange={(e) => form.setData('pi_insurer', e.target.value)} />
                                <InputError message={form.errors.pi_insurer} />
                            </label>
                            {form.data.pi_insurer !== '' && (
                                <label className="font-medium">
                                    Insurance expiry date
                                    <input
                                        type="date"
                                        className={field}
                                        value={form.data.pi_expires_at}
                                        onChange={(e) => form.setData('pi_expires_at', e.target.value)}
                                    />
                                    <InputError message={form.errors.pi_expires_at} />
                                </label>
                            )}
                        </div>

                        <label className="flex items-start gap-2">
                            <input
                                type="checkbox"
                                className="mt-1.5"
                                checked={form.data.agree}
                                onChange={(e) => form.setData('agree', e.target.checked)}
                            />
                            <span>My details are correct, and the network can check my licence on the public register.</span>
                        </label>
                        <InputError message={form.errors.agree} />
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-11 w-fit rounded-full px-6 font-semibold text-white"
                        >
                            Send application
                        </button>
                    </form>
                )}
            </section>
        </StorefrontLayout>
    );
}
