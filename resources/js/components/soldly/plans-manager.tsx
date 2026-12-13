import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';
import { type SharedData } from '@/types';

export interface PlanStep {
    type: 'email' | 'sms' | 'task' | 'wait';
    subject?: string;
    body?: string;
    title?: string;
    days?: number;
    marketing?: boolean;
}

export interface PlanRow {
    id: number;
    name: string;
    trigger: string;
    trigger_label: string;
    steps: PlanStep[];
    active: boolean;
    approved: boolean;
    ready_made: boolean;
    owner: string | null;
    can_edit: boolean;
    on_plan: number;
    sent_30: number;
    preview: { id: number; name: string; why: string }[];
}

export interface PlansPageProps {
    plans: PlanRow[];
    triggers: Record<string, string>;
    can_approve: boolean;
    waiting: number;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const stepLabel: Record<PlanStep['type'], string> = { email: 'Email', sms: 'Text', task: 'Task for you', wait: 'Wait' };
const MERGE = '{first_name}, {agent_name}, {agent_mobile}, {property}, {agency}';

/** One line describing a step, for the plan summary. */
export function describeStep(step: PlanStep): string {
    switch (step.type) {
        case 'wait':
            return `Wait ${plural(step.days ?? 1, 'day')}`;
        case 'email':
            return `Email: ${step.subject ?? ''}${step.marketing ? ' (marketing)' : ''}`;
        case 'sms':
            return `Text: ${step.body ?? ''}${step.marketing ? ' (marketing)' : ''}`;
        default:
            return `Task: ${step.title ?? ''}`;
    }
}

function Editor({
    area,
    plan,
    triggers,
    onDone,
}: {
    area: 'agent' | 'agency';
    plan: PlanRow | null;
    triggers: Record<string, string>;
    onDone: () => void;
}) {
    const [name, setName] = useState(plan?.name ?? '');
    const [trigger, setTrigger] = useState(plan?.trigger ?? 'manual');
    const [steps, setSteps] = useState<PlanStep[]>(plan?.steps ?? [{ type: 'email', subject: '', body: '' }]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const set = (i: number, patch: Partial<PlanStep>) => setSteps(steps.map((s, j) => (j === i ? { ...s, ...patch } : s)));
    const move = (i: number, by: number) => {
        const next = [...steps];
        const [s] = next.splice(i, 1);
        next.splice(i + by, 0, s);
        setSteps(next);
    };
    const save = () => {
        setBusy(true);
        const data = { name, trigger, steps: steps as unknown as Record<string, string | number | boolean>[] };
        const options = { preserveScroll: true, onError: setErrors, onSuccess: onDone, onFinish: () => setBusy(false) };
        if (plan) {
            router.put(`/${area}/plans/${plan.id}`, data, options);
        } else {
            router.post(`/${area}/plans`, data, options);
        }
    };

    return (
        <div className="grid gap-4">
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-medium">
                    Plan name
                    <input className={field} value={name} onChange={(e) => setName(e.target.value)} maxLength={120} />
                    <InputError message={errors.name} />
                </label>
                <label className="text-sm font-medium">
                    Starts when
                    <select className={field} value={trigger} onChange={(e) => setTrigger(e.target.value)}>
                        {Object.entries(triggers).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <p className="text-brand-muted text-sm">
                You can use {MERGE}. The plan stops by itself when the person replies, books a time, makes an offer or unsubscribes.
            </p>
            <ol className="grid gap-3">
                {steps.map((s, i) => (
                    <li key={i} className="border-brand-line rounded-xl border p-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-sm font-semibold">Step {i + 1}</span>
                            <label className="sr-only" htmlFor={`step-type-${i}`}>
                                Step {i + 1} type
                            </label>
                            <select
                                id={`step-type-${i}`}
                                className="border-brand-line rounded-lg border bg-white px-2 py-1 text-sm"
                                value={s.type}
                                onChange={(e) => set(i, { type: e.target.value as PlanStep['type'] })}
                            >
                                {Object.entries(stepLabel).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            <span className="ml-auto flex gap-1">
                                <button
                                    type="button"
                                    className={ghost}
                                    disabled={i === 0}
                                    onClick={() => move(i, -1)}
                                    aria-label={`Move step ${i + 1} up`}
                                >
                                    Up
                                </button>
                                <button
                                    type="button"
                                    className={ghost}
                                    disabled={i === steps.length - 1}
                                    onClick={() => move(i, 1)}
                                    aria-label={`Move step ${i + 1} down`}
                                >
                                    Down
                                </button>
                                <button
                                    type="button"
                                    className={ghost}
                                    disabled={steps.length === 1}
                                    onClick={() => setSteps(steps.filter((_, j) => j !== i))}
                                    aria-label={`Remove step ${i + 1}`}
                                >
                                    Remove
                                </button>
                            </span>
                        </div>
                        {s.type === 'wait' && (
                            <label className="mt-2 block text-sm">
                                Days to wait
                                <input
                                    type="number"
                                    min={1}
                                    max={400}
                                    className={field}
                                    value={s.days ?? 1}
                                    onChange={(e) => set(i, { days: Number(e.target.value) })}
                                />
                            </label>
                        )}
                        {s.type === 'task' && (
                            <label className="mt-2 block text-sm">
                                Task
                                <input className={field} value={s.title ?? ''} maxLength={200} onChange={(e) => set(i, { title: e.target.value })} />
                            </label>
                        )}
                        {s.type === 'email' && (
                            <label className="mt-2 block text-sm">
                                Subject
                                <input
                                    className={field}
                                    value={s.subject ?? ''}
                                    maxLength={150}
                                    onChange={(e) => set(i, { subject: e.target.value })}
                                />
                            </label>
                        )}
                        {(s.type === 'email' || s.type === 'sms') && (
                            <>
                                <label className="mt-2 block text-sm">
                                    {s.type === 'sms' ? 'Text (keep it short)' : 'Email'}
                                    <textarea
                                        className={field}
                                        rows={s.type === 'sms' ? 2 : 5}
                                        maxLength={s.type === 'sms' ? 320 : 5000}
                                        value={s.body ?? ''}
                                        onChange={(e) => set(i, { body: e.target.value })}
                                    />
                                </label>
                                <label className="mt-2 flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={!!s.marketing} onChange={(e) => set(i, { marketing: e.target.checked })} />
                                    This is marketing (only goes to people who agreed to marketing)
                                </label>
                            </>
                        )}
                        <InputError message={errors[`steps.${i}`]} />
                    </li>
                ))}
            </ol>
            <InputError message={errors.steps} />
            <div className="flex flex-wrap gap-2">
                <button type="button" className={ghost} disabled={steps.length >= 12} onClick={() => setSteps([...steps, { type: 'wait', days: 3 }])}>
                    Add a step
                </button>
                <button type="button" className={button} disabled={busy} onClick={save}>
                    Save plan
                </button>
                <button type="button" className={ghost} onClick={onDone}>
                    Cancel
                </button>
            </div>
        </div>
    );
}

/** Follow-up plans: the agency's ready-made plans and any of your own (Sprint 33.4). */
export function PlansManager({ area, plans, triggers, can_approve, waiting }: PlansPageProps & { area: 'agent' | 'agency' }) {
    const { flash } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [open, setOpen] = useState<number | null>(null);
    const post = (url: string, data: Record<string, boolean> = {}) => router.post(url, data, { preserveScroll: true });

    return (
        <BackOfficeShell area={area} title="Follow-up plans">
            <PageHeader
                title="Follow-up plans"
                description={
                    area === 'agency'
                        ? 'Ready-made follow-ups that go from each agent, in their name. Nothing is sent until you approve the wording.'
                        : 'Follow-ups that go out in your name, so nobody is forgotten. They stop the moment someone replies.'
                }
                actions={
                    <>
                        <Link href={`/${area}/contacts`} className={ghost}>
                            Contacts
                        </Link>
                        <button type="button" className={button} onClick={() => setEditing('new')}>
                            New plan
                        </button>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {can_approve && waiting > 0 && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    {plural(waiting, 'plan')} waiting for you to approve the wording. Read each one, then approve it.
                </p>
            )}
            {editing === 'new' && (
                <SectionCard title="New plan" className="mb-5">
                    <Editor area={area} plan={null} triggers={triggers} onDone={() => setEditing(null)} />
                </SectionCard>
            )}
            <div className="grid gap-4">
                {plans.map((p) => (
                    <SectionCard key={p.id} title={p.name}>
                        {editing === p.id ? (
                            <Editor area={area} plan={p} triggers={triggers} onDone={() => setEditing(null)} />
                        ) : (
                            <div className="grid gap-3 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span>{p.trigger_label}</span>
                                    <span className="text-brand-muted">·</span>
                                    <span>{p.owner ? `${p.owner}’s own plan` : p.ready_made ? 'Ready-made' : 'Agency plan'}</span>
                                    <span
                                        className={`rounded-full px-2 py-0.5 text-xs font-semibold ${
                                            !p.approved
                                                ? 'bg-tone-orange-bg text-tone-orange-fg'
                                                : p.active
                                                  ? 'bg-tone-green-bg text-tone-green-fg'
                                                  : 'bg-tone-gray-bg text-tone-gray-fg'
                                        }`}
                                    >
                                        {!p.approved ? 'Waiting for approval' : p.active ? 'On' : 'Off'}
                                    </span>
                                    <span className="text-brand-muted">
                                        {plural(p.on_plan, 'person', 'people')} on it · {plural(p.sent_30, 'message')} sent in 30 days
                                    </span>
                                </div>
                                <ol className="list-decimal pl-5">
                                    {p.steps.map((s, i) => (
                                        <li key={i} className="truncate">
                                            {describeStep(s)}
                                        </li>
                                    ))}
                                </ol>
                                <div className="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        className={ghost}
                                        aria-expanded={open === p.id}
                                        onClick={() => setOpen(open === p.id ? null : p.id)}
                                    >
                                        {open === p.id ? 'Hide wording' : 'Read wording'}
                                    </button>
                                    {can_approve && !p.approved && (
                                        <button type="button" className={button} onClick={() => post(`/${area}/plans/${p.id}/approve`)}>
                                            Approve wording
                                        </button>
                                    )}
                                    {p.can_edit && (
                                        <>
                                            <button type="button" className={ghost} onClick={() => setEditing(p.id)}>
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() => post(`/${area}/plans/${p.id}/active`, { active: !p.active })}
                                            >
                                                {p.active ? 'Switch off' : 'Switch on'}
                                            </button>
                                        </>
                                    )}
                                    {p.can_edit && !p.ready_made && (
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => router.delete(`/${area}/plans/${p.id}`, { preserveScroll: true })}
                                        >
                                            Delete
                                        </button>
                                    )}
                                </div>
                                {open === p.id && (
                                    <div className="grid gap-3">
                                        {p.steps
                                            .filter((s) => s.type === 'email' || s.type === 'sms')
                                            .map((s, i) => (
                                                <div key={i} className="bg-brand-cream rounded-xl p-3">
                                                    {s.subject && <p className="font-semibold">{s.subject}</p>}
                                                    <p className="whitespace-pre-line">{s.body}</p>
                                                </div>
                                            ))}
                                        {p.preview.length > 0 && (
                                            <div>
                                                <p className="font-medium">Who it would reach (recent examples)</p>
                                                <ul className="mt-1">
                                                    {p.preview.map((c) => (
                                                        <li key={c.id}>
                                                            <Link href={`/${area}/contacts/${c.id}`} className="underline">
                                                                {c.name}
                                                            </Link>{' '}
                                                            <span className="text-brand-muted">{c.why}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                    </SectionCard>
                ))}
            </div>
        </BackOfficeShell>
    );
}
