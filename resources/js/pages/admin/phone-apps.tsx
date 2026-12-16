import { useForm } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';
import type { FormEvent } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface PhoneAppsProps {
    ids: { app_id: string; android_sha256: string; apple_team_id: string };
    checks: { label: string; ok: boolean }[];
    phones: { ios: number; android: number };
    kit: {
        name: string;
        subtitle: string;
        description: string;
        keywords: string;
        category: string;
        support_url: string;
        privacy_url: string;
        privacy: { data: string; why: string; linked: boolean; tracking: boolean }[];
        screens: string[];
        review_notes: string;
        owner_steps: string[];
    };
}

function Copyable({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-xs font-medium text-neutral-600">{label}</dt>
            <dd className="mt-1 rounded-md bg-neutral-50 p-2 text-sm whitespace-pre-wrap text-neutral-900">{value}</dd>
        </div>
    );
}

/** Admin → Phone apps (Sprint 15B.4): set-up status, the ids links need, phones in use, the store kit. */
export default function PhoneApps({ ids, checks, phones, kit }: PhoneAppsProps) {
    const form = useForm(ids);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/phone-apps', { preserveScroll: true });
    };
    const done = checks.filter((c) => c.ok).length;

    return (
        <BackOfficeShell area="admin" title="Phone apps">
            <PageHeader
                title="Phone apps"
                description="The iPhone and Android app: what is set up, what the stores need, and how many phones use it. Keys and signing files stay in the server settings and GitHub, never here."
            />

            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title={`Set up: ${done} of ${checks.length}`}>
                    <ul className="space-y-2 text-sm">
                        {checks.map((c) => (
                            <li key={c.label} className="flex items-start gap-2">
                                {c.ok ? (
                                    <CheckCircle2 className="text-brand-green mt-0.5 size-4 shrink-0" aria-label="Done" />
                                ) : (
                                    <Circle className="mt-0.5 size-4 shrink-0 text-neutral-400" aria-label="Not yet" />
                                )}
                                <span>{c.label}</span>
                            </li>
                        ))}
                    </ul>
                    <p className="mt-4 text-sm text-neutral-700">
                        Phones with notifications on: {phones.ios} iPhone, {phones.android} Android.
                    </p>
                </SectionCard>

                <SectionCard title="Ids for links that open the app">
                    <form onSubmit={submit} className="space-y-4 text-sm">
                        <label className="block">
                            <span className="font-medium">App id</span>
                            <span className="block text-xs text-neutral-600">
                                The same in the App Store and Google Play, e.g. au.com.soldly.app. Never change it after release.
                            </span>
                            <input
                                className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2"
                                value={form.data.app_id}
                                onChange={(e) => form.setData('app_id', e.target.value)}
                                aria-invalid={form.errors.app_id ? true : undefined}
                            />
                            {form.errors.app_id && <span className="text-sm text-red-700">{form.errors.app_id}</span>}
                        </label>
                        <label className="block">
                            <span className="font-medium">Android signing key fingerprints (SHA-256)</span>
                            <span className="block text-xs text-neutral-600">
                                From Play Console → App integrity. Add the app signing key and the upload key, one per line.
                            </span>
                            <textarea
                                rows={3}
                                className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 font-mono text-xs"
                                value={form.data.android_sha256}
                                onChange={(e) => form.setData('android_sha256', e.target.value)}
                            />
                        </label>
                        <label className="block">
                            <span className="font-medium">Apple Team ID</span>
                            <span className="block text-xs text-neutral-600">
                                10 letters and numbers, from the Apple Developer account (Membership).
                            </span>
                            <input
                                className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2"
                                value={form.data.apple_team_id}
                                onChange={(e) => form.setData('apple_team_id', e.target.value)}
                                aria-invalid={form.errors.apple_team_id ? true : undefined}
                            />
                            {form.errors.apple_team_id && <span className="text-sm text-red-700">{form.errors.apple_team_id}</span>}
                        </label>
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-full px-5 py-2 font-medium text-white">
                            Save
                        </button>
                    </form>
                </SectionCard>
            </div>

            <SectionCard title="Before the stores: owner steps" className="mt-5">
                <ol className="list-decimal space-y-1 pl-5 text-sm">
                    {kit.owner_steps.map((s) => (
                        <li key={s}>{s}</li>
                    ))}
                </ol>
            </SectionCard>

            <SectionCard title="Store listing kit" className="mt-5">
                <dl className="grid gap-4 md:grid-cols-2">
                    <Copyable label="App name" value={kit.name} />
                    <Copyable label="Subtitle (App Store) / short description (Google Play)" value={kit.subtitle} />
                    <Copyable label="Category" value={kit.category} />
                    <Copyable label="Keywords (App Store)" value={kit.keywords} />
                    <div className="md:col-span-2">
                        <Copyable label="Description" value={kit.description} />
                    </div>
                    <Copyable label="Support address" value={kit.support_url} />
                    <Copyable label="Privacy policy" value={kit.privacy_url} />
                    <div className="md:col-span-2">
                        <Copyable label="Notes for the app reviewer" value={kit.review_notes} />
                    </div>
                </dl>

                <h3 className="mt-6 text-sm font-semibold">Privacy answers (App Store privacy labels and Google Play data safety)</h3>
                <table className="mt-2 w-full text-left text-sm">
                    <caption className="sr-only">Data the app handles</caption>
                    <thead className="text-xs text-neutral-600">
                        <tr>
                            <th scope="col" className="py-1">
                                Data
                            </th>
                            <th scope="col">Why</th>
                            <th scope="col">Linked to the person</th>
                            <th scope="col">Used to track them</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-neutral-100">
                        {kit.privacy.map((p) => (
                            <tr key={p.data}>
                                <th scope="row" className="py-2 font-medium">
                                    {p.data}
                                </th>
                                <td>{p.why}</td>
                                <td>{p.linked ? 'Yes' : 'No'}</td>
                                <td>{p.tracking ? 'Yes' : 'No'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <h3 className="mt-6 text-sm font-semibold">Screenshots to take</h3>
                <ul className="mt-2 list-disc pl-5 text-sm">
                    {kit.screens.map((s) => (
                        <li key={s}>{s}</li>
                    ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
