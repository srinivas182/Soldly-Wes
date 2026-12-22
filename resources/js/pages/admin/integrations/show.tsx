import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, Lightbulb } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

import { type IntegrationStatus, IntegrationStatusBadge } from './status';

export interface IntegrationField {
    name: string;
    label: string;
    type: 'text' | 'password' | 'email' | 'select';
    secret: boolean;
    help: string | null;
    readonly?: boolean;
    options: Record<string, string> | null;
    show_when: Record<string, string[]> | null;
    source: 'page' | 'server' | null;
    value: string | null;
    masked: string | null;
}

export interface IntegrationDetail {
    key: string;
    name: string;
    summary: string;
    link: string | null;
    steps: string[];
    tips: string[];
    switch: string | null;
    test_input: { name: string; label: string; placeholder: string } | null;
    has_test?: boolean;
    unreadable?: boolean;
    status: IntegrationStatus;
    fields: IntegrationField[];
    updated_at: string | null;
    updated_by: string | null;
    test: { at: string; ok: boolean; message: string | null } | null;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm disabled:bg-gray-50';
const when = (iso: string) => new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' });

/** One integration: what it does, how to set it up, its fields and a test (Sprint 28.1). */
export default function IntegrationShow({ integration, canEdit }: { integration: IntegrationDetail; canEdit: boolean }) {
    const { flash } = usePage<SharedData>().props;
    const initial: Record<string, string | string[]> = { clear: [] };
    for (const f of integration.fields) {
        // Sprint 54.1: a server value that isn't one of the choices (e.g. the test site's own mailer) would show the
        // first choice while the form held the other value, hiding the fields that belong to the choice shown.
        const known = f.value !== null && (!f.options || f.value in f.options) ? f.value : null;
        initial[f.name] = f.secret ? '' : (known ?? (f.options ? Object.keys(f.options)[0] : ''));
    }
    const form = useForm(initial);
    const test = useForm<Record<string, string>>(integration.test_input ? { [integration.test_input.name]: '' } : {});
    const [cleared, setCleared] = useState<string[]>([]);

    const visible = (f: IntegrationField) =>
        !f.show_when || Object.entries(f.show_when).every(([other, allowed]) => allowed.includes(String(form.data[other] ?? '')));

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, clear: cleared }));
        form.put(`/admin/integrations/${integration.key}`, { preserveScroll: true, onSuccess: () => setCleared([]) });
    };
    const runTest: FormEventHandler = (e) => {
        e.preventDefault();
        test.post(`/admin/integrations/${integration.key}/test`, { preserveScroll: true });
    };
    const clear = (name: string) => setCleared((c) => (c.includes(name) ? c.filter((n) => n !== name) : [...c, name]));

    return (
        <BackOfficeShell area="admin" title={integration.name}>
            <Link href="/admin/integrations" className="text-brand-green mb-3 inline-flex items-center gap-1 text-sm font-medium">
                <ArrowLeft className="size-4" aria-hidden /> All integrations
            </Link>
            <PageHeader title={integration.name} description={integration.summary} actions={<IntegrationStatusBadge status={integration.status} />} />
            {integration.unreadable && (
                <p role="alert" className="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">
                    The values saved here earlier can no longer be read, so they aren't being used (the server's key changed). Enter them again and
                    save.
                </p>
            )}
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                <div className="space-y-5">
                    <SectionCard title="How to set it up">
                        <ol className="list-decimal space-y-2 pl-5 text-sm">
                            {integration.steps.map((s) => (
                                <li key={s}>{s}</li>
                            ))}
                        </ol>
                        {integration.link && (
                            <a
                                href={integration.link}
                                target="_blank"
                                rel="noreferrer noopener"
                                className="text-brand-green mt-3 inline-flex items-center gap-1 text-sm font-medium underline"
                            >
                                Open the provider's site <ExternalLink className="size-3.5" aria-hidden />
                                <span className="sr-only">(opens in a new tab)</span>
                            </a>
                        )}
                    </SectionCard>
                    {integration.tips.length > 0 && (
                        <SectionCard title="Tips">
                            <ul className="space-y-2 text-sm">
                                {integration.tips.map((t) => (
                                    <li key={t} className="flex gap-2">
                                        <Lightbulb className="text-brand-orange mt-0.5 size-4 shrink-0" aria-hidden />
                                        {t}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                </div>
                <div className="space-y-5">
                    <SectionCard title="Settings">
                        <form onSubmit={save} className="space-y-4">
                            {integration.fields.filter(visible).map((f) => (
                                <div key={f.name}>
                                    <label htmlFor={`f-${f.name}`} className="text-sm font-medium">
                                        {f.label}
                                    </label>
                                    {f.options ? (
                                        <select
                                            id={`f-${f.name}`}
                                            className={input}
                                            value={String(form.data[f.name] ?? '')}
                                            onChange={(e) => form.setData(f.name, e.target.value)}
                                            disabled={!canEdit}
                                        >
                                            {Object.entries(f.options).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                    ) : (
                                        <input
                                            id={`f-${f.name}`}
                                            type={f.secret ? 'password' : f.type === 'email' ? 'email' : 'text'}
                                            autoComplete={f.secret ? 'new-password' : 'off'}
                                            className={input}
                                            value={String(form.data[f.name] ?? '')}
                                            placeholder={f.secret && f.masked ? `Set (${f.masked}). Type to replace it.` : undefined}
                                            onChange={(e) => form.setData(f.name, e.target.value)}
                                            disabled={!canEdit || f.readonly}
                                            aria-describedby={`f-${f.name}-note`}
                                        />
                                    )}
                                    <p id={`f-${f.name}-note`} className="text-brand-muted mt-1 text-xs">
                                        {f.help ? `${f.help} ` : ''}
                                        {f.readonly
                                            ? f.source
                                                ? 'Set on the server (.env). It can only be changed there.'
                                                : 'Not set. It can only be set on the server (.env).'
                                            : f.source === 'page'
                                              ? 'Saved here.'
                                              : f.source === 'server'
                                                ? 'Currently from the server settings. Enter a value and save to manage it here instead.'
                                                : 'Not set.'}
                                        {canEdit && f.source === 'page' && (
                                            <label className="ml-2 inline-flex items-center gap-1">
                                                <input type="checkbox" checked={cleared.includes(f.name)} onChange={() => clear(f.name)} />
                                                Remove on save
                                            </label>
                                        )}
                                    </p>
                                    <InputError message={form.errors[f.name]} className="mt-1" />
                                </div>
                            ))}
                            {integration.fields.every((f) => f.readonly) ? null : canEdit ? (
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    Save
                                </button>
                            ) : (
                                <p className="text-brand-muted text-sm">Only a super admin can change these.</p>
                            )}
                            {integration.updated_at && (
                                <p className="text-brand-muted text-xs">
                                    Last changed {when(integration.updated_at)}
                                    {integration.updated_by ? ` by ${integration.updated_by}` : ''}.
                                </p>
                            )}
                        </form>
                    </SectionCard>
                    <SectionCard title="Test connection">
                        {integration.test && (
                            <p
                                className={`mb-3 rounded-xl p-3 text-sm ${integration.test.ok ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-tone-red-bg text-tone-red-fg'}`}
                            >
                                <b>{integration.test.ok ? 'Passed' : 'Failed'}</b> {when(integration.test.at)}: {integration.test.message}
                            </p>
                        )}
                        {integration.has_test === false ? (
                            <p className="text-brand-muted text-sm">This service has no automatic test. The tips say how to check it.</p>
                        ) : canEdit ? (
                            <form onSubmit={runTest} className="flex flex-wrap items-end gap-3">
                                {integration.test_input && (
                                    <div className="min-w-56 flex-1">
                                        <label htmlFor="t-input" className="text-sm font-medium">
                                            {integration.test_input.label}
                                        </label>
                                        <input
                                            id="t-input"
                                            className={input}
                                            placeholder={integration.test_input.placeholder}
                                            value={test.data[integration.test_input.name] ?? ''}
                                            onChange={(e) => test.setData(integration.test_input!.name, e.target.value)}
                                        />
                                    </div>
                                )}
                                <button
                                    type="submit"
                                    disabled={test.processing}
                                    className="border-brand-line min-h-11 rounded-full border bg-white px-5 text-sm font-semibold disabled:opacity-60"
                                >
                                    {test.processing ? 'Testing…' : 'Test connection'}
                                </button>
                            </form>
                        ) : (
                            <p className="text-brand-muted text-sm">Only a super admin can run tests.</p>
                        )}
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}
