import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { RecordTasks } from '@/components/soldly/my-day';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface ContactProps {
    contact: {
        id: number;
        name: string | null;
        email: string | null;
        mobile: string | null;
        kind: string;
        notes: string | null;
        source: string;
        created_at: string | null;
        opted_out_at: string | null;
    };
    kinds: Record<string, string>;
    consents: { purpose: string; channel: string | null; source: string; given_at: string; withdrawn_at: string | null }[];
    conversations: { id: number; subject: string | null; status: string; last_at: string | null; messages: number }[];
    tasks?: { id: number; title: string; due_at: string | null; who: string | null }[];
    repeats?: Record<string, string>;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

function day(iso: string): string {
    return new Date(iso).toLocaleDateString('en-AU', { dateStyle: 'medium' });
}

/** One contact: details, marketing consent with its record, and every conversation. */
export default function ContactPage({ contact, kinds, consents, conversations, tasks = [], repeats = {} }: ContactProps) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm({
        name: contact.name ?? '',
        email: contact.email ?? '',
        mobile: contact.mobile ?? '',
        kind: contact.kind,
        notes: contact.notes ?? '',
    });
    const [confirm, setConfirm] = useState(false);
    const [duplicate, setDuplicate] = useState('');
    const active = consents.some((c) => c.purpose === 'marketing' && c.withdrawn_at === null) && contact.opted_out_at === null;

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.patch(`/agency/contacts/${contact.id}`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title={contact.name ?? 'Contact'}>
            <PageHeader
                title={contact.name ?? contact.email ?? 'Contact'}
                description={`Added from ${contact.source}${contact.created_at ? ` on ${day(contact.created_at)}` : ''}.`}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.2fr_1fr]">
                <SectionCard title="Details">
                    <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm font-medium">
                            Name
                            <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        </label>
                        <label className="text-sm font-medium">
                            Type
                            <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                {Object.entries(kinds).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-sm font-medium">
                            Email
                            <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                            <InputError message={form.errors.email} />
                        </label>
                        <label className="text-sm font-medium">
                            Mobile
                            <input type="tel" className={field} value={form.data.mobile} onChange={(e) => form.setData('mobile', e.target.value)} />
                        </label>
                        <label className="text-sm font-medium sm:col-span-2">
                            Notes
                            <textarea rows={3} className={field} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </label>
                        <div>
                            <button type="submit" className={button} disabled={form.processing}>
                                Save
                            </button>
                        </div>
                    </form>
                </SectionCard>

                <div className="grid content-start gap-5">
                    <SectionCard title="Marketing">
                        <p className="text-sm">
                            {active
                                ? 'Agreed to receive marketing.'
                                : contact.opted_out_at
                                  ? `Opted out on ${day(contact.opted_out_at)}.`
                                  : 'No marketing consent recorded. They get replies and service messages only.'}
                        </p>
                        {active ? (
                            <button
                                type="button"
                                className={`${ghost} mt-3`}
                                onClick={() => router.post(`/agency/contacts/${contact.id}/consent`, { marketing: false }, { preserveScroll: true })}
                            >
                                Opt out of marketing
                            </button>
                        ) : (
                            <div className="mt-3 grid gap-2">
                                <label className="flex items-start gap-2 text-sm">
                                    <input type="checkbox" className="mt-0.5" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} />
                                    The person told us they agree to receive marketing from us.
                                </label>
                                <InputError message={errors.confirm} />
                                <div>
                                    <button
                                        type="button"
                                        className={ghost}
                                        disabled={!confirm}
                                        onClick={() =>
                                            router.post(
                                                `/agency/contacts/${contact.id}/consent`,
                                                { marketing: true, confirm: confirm ? 1 : 0 },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Record consent
                                    </button>
                                </div>
                            </div>
                        )}
                        {consents.length > 0 && (
                            <ul className="text-brand-muted mt-3 text-xs">
                                {consents.map((c, i) => (
                                    <li key={i}>
                                        {day(c.given_at)}: {c.source}
                                        {c.withdrawn_at && ` (withdrawn ${day(c.withdrawn_at)})`}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Conversations">
                        {conversations.length === 0 ? (
                            <p className="text-brand-muted text-sm">None yet.</p>
                        ) : (
                            <ul className="divide-brand-line divide-y text-sm">
                                {conversations.map((c) => (
                                    <li key={c.id} className="py-2">
                                        <Link href={`/agency/inbox/${c.id}`} className="font-medium underline">
                                            {c.subject}
                                        </Link>
                                        <span className="text-brand-muted block">
                                            {c.messages} messages{c.last_at && ` · last ${day(c.last_at)}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Merge a duplicate">
                        <p className="text-sm">
                            If this person is in your contacts twice, enter the other record’s number (from its address bar) to merge it into this
                            one.
                        </p>
                        <div className="mt-2 flex gap-2">
                            <label className="flex-1 text-sm">
                                <span className="sr-only">Duplicate contact number</span>
                                <input inputMode="numeric" className={field} value={duplicate} onChange={(e) => setDuplicate(e.target.value)} />
                            </label>
                            <button
                                type="button"
                                className={ghost}
                                disabled={duplicate === ''}
                                onClick={() =>
                                    router.post(`/agency/contacts/${contact.id}/merge`, { duplicate_id: Number(duplicate) }, { preserveScroll: true })
                                }
                            >
                                Merge
                            </button>
                        </div>
                    </SectionCard>
                </div>
            </div>
            <div className="mt-5">
                <RecordTasks
                    area="agency"
                    about={{ type: 'contact', id: contact.id, label: contact.name ?? contact.email ?? 'this contact' }}
                    tasks={tasks}
                    repeats={repeats}
                />
            </div>
        </BackOfficeShell>
    );
}
