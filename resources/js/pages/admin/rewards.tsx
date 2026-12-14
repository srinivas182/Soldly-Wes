import { router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface RewardsProps {
    rules: {
        idea_shipped: number;
        problem_confirmed: number;
        security_confirmed: number;
        monthly_cap: number;
        credit_months: number;
        founding_until: string;
    };
    posts: { id: number; title: string; post: string | null; who: string | null }[];
    given: { who: string; amount: number; reason: string; note: string | null; at: string }[];
    founding: number;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';
const LABELS: Record<keyof Omit<RewardsProps['rules'], 'founding_until'>, string> = {
    idea_shipped: 'Credits when an idea ships',
    problem_confirmed: 'Credits when a problem is confirmed',
    security_confirmed: 'Credits when a security problem is confirmed',
    monthly_cap: 'Most credits one person can earn a month',
    credit_months: 'Months before credits expire',
};

/** HQ: reward rules, credits by hand, and the thank-you posts people said yes to (Sprint 35.2). */
export default function Rewards({ rules, posts, given, founding }: RewardsProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const ruleForm = useForm({ ...rules });
    const giveForm = useForm({ email: '', amount: 50, note: '' });

    return (
        <BackOfficeShell area="admin" title="Rewards">
            <PageHeader
                title="Rewards"
                description={`AI credits for ideas that ship and problems we confirm. ${founding} founding contributors so far.`}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="Rules">
                    <form
                        className="grid gap-3 text-sm sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            ruleForm.put('/admin/rewards/rules', { preserveScroll: true });
                        }}
                    >
                        {(Object.keys(LABELS) as (keyof typeof LABELS)[]).map((k) => (
                            <label key={k} className="block">
                                <span className="font-medium">{LABELS[k]}</span>
                                <input
                                    type="number"
                                    min={0}
                                    className={field}
                                    value={ruleForm.data[k]}
                                    onChange={(e) => ruleForm.setData(k, Number(e.target.value))}
                                />
                                <InputError message={ruleForm.errors[k]} />
                            </label>
                        ))}
                        <label className="block">
                            <span className="font-medium">Founding contributor badge until</span>
                            <input
                                type="date"
                                className={field}
                                value={ruleForm.data.founding_until}
                                onChange={(e) => ruleForm.setData('founding_until', e.target.value)}
                            />
                        </label>
                        <div className="sm:col-span-2">
                            <button type="submit" className={button} disabled={ruleForm.processing}>
                                Save rules
                            </button>
                        </div>
                    </form>
                </SectionCard>
                <SectionCard title="Give credits">
                    <p className="text-brand-muted text-sm">For a referral, or anything else worth thanking.</p>
                    <form
                        className="mt-2 space-y-3 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            giveForm.post('/admin/rewards/give', { preserveScroll: true, onSuccess: () => giveForm.reset() });
                        }}
                    >
                        <label className="block">
                            <span className="font-medium">Their email</span>
                            <input
                                type="email"
                                className={field}
                                value={giveForm.data.email}
                                onChange={(e) => giveForm.setData('email', e.target.value)}
                            />
                            <InputError message={giveForm.errors.email} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Credits</span>
                            <input
                                type="number"
                                min={1}
                                className={field}
                                value={giveForm.data.amount}
                                onChange={(e) => giveForm.setData('amount', Number(e.target.value))}
                            />
                            <InputError message={giveForm.errors.amount} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Why (they see this)</span>
                            <input
                                className={field}
                                value={giveForm.data.note}
                                onChange={(e) => giveForm.setData('note', e.target.value)}
                                placeholder="Thanks for referring Bay Realty"
                            />
                            <InputError message={giveForm.errors.note} />
                        </label>
                        <button type="submit" className={button} disabled={giveForm.processing}>
                            Give credits
                        </button>
                    </form>
                </SectionCard>
            </div>
            <SectionCard title={`Thank-you posts to share (${posts.length})`} className="mt-5">
                {posts.length === 0 ? (
                    <p className="text-brand-muted text-sm">None waiting. Posts appear here once the person says yes.</p>
                ) : (
                    <ul className="space-y-3 text-sm">
                        {posts.map((p) => (
                            <li key={p.id} className="border-brand-line rounded-xl border p-3">
                                <p className="font-medium">
                                    {p.who} · {p.title}
                                </p>
                                <p className="mt-1">{p.post}</p>
                                <div className="mt-2 flex gap-2">
                                    <button type="button" className={ghost} onClick={() => void navigator.clipboard?.writeText(p.post ?? '')}>
                                        Copy the post
                                    </button>
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() => router.post(`/admin/rewards/posts/${p.id}`, {}, { preserveScroll: true })}
                                    >
                                        Mark as posted
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title="Credits given" className="mt-5">
                {given.length === 0 ? (
                    <p className="text-brand-muted text-sm">None yet.</p>
                ) : (
                    <ul className="space-y-1 text-sm">
                        {given.map((g, i) => (
                            <li key={i}>
                                +{g.amount} to {g.who} · {g.reason.replace('_', ' ')}
                                {g.note && `: ${g.note}`} · {new Date(g.at).toLocaleDateString('en-AU')}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
