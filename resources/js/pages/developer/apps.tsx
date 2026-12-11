import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import DeveloperLayout from '@/layouts/developer-layout';

export type Scope = { scope: string; label: string; personal: boolean };

type Props = {
    developer: { name: string; country: string };
    apps: { id: number; name: string; review_status: string; suspended: boolean; agencies: number }[];
    scopes: Scope[];
};

export const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
export const reviewLabels: Record<string, string> = {
    none: 'Ready',
    pending: 'Waiting for SoldSolo’s review',
    approved: 'Reviewed and ready',
    declined: 'Changes needed',
};

export function ScopePicker({ scopes, value, onChange }: { scopes: Scope[]; value: string[]; onChange: (v: string[]) => void }) {
    return (
        <fieldset className="text-sm">
            <legend className="font-medium">What the app needs</legend>
            {scopes.map((s) => (
                <label key={s.scope} className="mt-1 flex items-start gap-2">
                    <input
                        type="checkbox"
                        className="mt-1 size-4"
                        checked={value.includes(s.scope)}
                        onChange={(e) => onChange(e.target.checked ? [...value, s.scope] : value.filter((x) => x !== s.scope))}
                    />
                    <span>
                        {s.label} <code className="text-brand-muted text-xs">{s.scope}</code>
                        {s.personal && (
                            <span className="text-tone-amber-fg block text-xs">
                                Personal information: SoldSolo reviews the app before agencies can connect it.
                            </span>
                        )}
                    </span>
                </label>
            ))}
        </fieldset>
    );
}

/** The developer's apps, and a new one (Sprint 13.1). */
export default function DeveloperApps({ developer, apps, scopes }: Props) {
    const form = useForm({
        name: '',
        description: '',
        website: '',
        scopes: ['listings:read', 'webhooks'] as string[],
        redirect_uris: [''] as string[],
    });

    return (
        <DeveloperLayout title="My apps">
            <h1 className="text-3xl font-bold">My apps</h1>
            <p className="text-brand-muted mt-1">{developer.name}</p>
            {apps.length > 0 && (
                <ul className="divide-brand-line mt-6 divide-y rounded-2xl border">
                    {apps.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 p-4">
                            <a href={`/apps/${a.id}`} className="font-semibold underline">
                                {a.name}
                            </a>
                            <span className="text-brand-muted text-sm">
                                {a.suspended ? 'Suspended' : reviewLabels[a.review_status]} · {a.agencies} {a.agencies === 1 ? 'agency' : 'agencies'}{' '}
                                connected
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <h2 className="mt-10 text-xl font-semibold">Make an app</h2>
            <form
                className="mt-3 max-w-2xl space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/apps');
                }}
            >
                <label className="block text-sm font-medium">
                    Name agencies will see
                    <input className={field} value={form.data.name} maxLength={80} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={form.errors.name} />
                </label>
                <label className="block text-sm font-medium">
                    What it does, in a sentence or two
                    <textarea
                        className={field}
                        rows={3}
                        maxLength={500}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                    <InputError message={form.errors.description} />
                </label>
                <label className="block text-sm font-medium">
                    Website (optional)
                    <input type="url" className={field} value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                    <InputError message={form.errors.website} />
                </label>
                <ScopePicker scopes={scopes} value={form.data.scopes} onChange={(v) => form.setData('scopes', v)} />
                <InputError message={form.errors.scopes} />
                <label className="block text-sm font-medium">
                    Where to send agencies after they approve (redirect address)
                    <input
                        className={field}
                        placeholder="https://yourapp.com.au/soldly/callback"
                        value={form.data.redirect_uris[0] ?? ''}
                        onChange={(e) => form.setData('redirect_uris', [e.target.value])}
                    />
                    <span className="text-brand-muted block text-xs font-normal">Optional for now. You can add up to five later.</span>
                    <InputError message={(form.errors as Record<string, string>)['redirect_uris.0']} />
                </label>
                <button
                    type="submit"
                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                    disabled={form.processing}
                >
                    Make app
                </button>
            </form>
        </DeveloperLayout>
    );
}
