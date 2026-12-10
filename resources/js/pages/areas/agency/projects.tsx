import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type Progress } from '@/components/soldly/project-stock';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';

/** The network's projects (Sprint 18.4). */
export default function Projects({
    projects,
    kinds,
    countries,
}: {
    projects: { id: number; name: string; suburb: string; state: string; kind: string; status: string; progress: Progress }[];
    kinds: Record<string, string>;
    countries: Record<string, { name: string; states: Record<string, string> }>;
}) {
    const form = useForm({ name: '', developer_name: '', kind: 'apartments', country: 'AU', suburb_name: '', state: 'NSW', postcode: '' });
    const states = countries[form.data.country]?.states ?? {};

    return (
        <BackOfficeShell area="agency" title="Projects">
            <PageHeader
                title="Projects"
                description="Off-the-plan and new developments your agents can sell, with live availability, holds and reservations."
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title={`Projects (${projects.length})`}>
                    {projects.length === 0 ? (
                        <p className="text-brand-muted text-sm">No projects yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {projects.map((p) => (
                                <li key={p.id} className="flex flex-wrap justify-between gap-2 py-3">
                                    <a href={`/agency/projects/${p.id}`} className="font-semibold underline">
                                        {p.name}
                                    </a>
                                    <span>
                                        {p.kind} · {p.suburb} {p.state} · {p.status} · {p.progress.by_status.available ?? 0} of {p.progress.lots}{' '}
                                        available
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="Add a project">
                    <form
                        className="grid gap-3 text-sm sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/agency/projects');
                        }}
                    >
                        <label className="font-medium">
                            Name
                            <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </label>
                        <label className="font-medium">
                            Developer
                            <input
                                className={field}
                                value={form.data.developer_name}
                                onChange={(e) => form.setData('developer_name', e.target.value)}
                            />
                        </label>
                        <label className="font-medium">
                            Kind
                            <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                {Object.entries(kinds).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="font-medium">
                            Suburb
                            <input className={field} value={form.data.suburb_name} onChange={(e) => form.setData('suburb_name', e.target.value)} />
                            <InputError message={form.errors.suburb_name} />
                        </label>
                        {Object.keys(countries).length > 1 && (
                            <label className="font-medium">
                                Country
                                <select
                                    className={field}
                                    value={form.data.country}
                                    onChange={(e) =>
                                        form.setData((d) => ({
                                            ...d,
                                            country: e.target.value,
                                            state: Object.keys(countries[e.target.value]?.states ?? {})[0] ?? '',
                                        }))
                                    }
                                >
                                    {Object.entries(countries).map(([code, c]) => (
                                        <option key={code} value={code}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label className="font-medium">
                            State
                            <select className={field} value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>
                                {Object.entries(states).map(([code, name]) => (
                                    <option key={code} value={code}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.state} />
                        </label>
                        <label className="font-medium">
                            {form.data.country === 'US' ? 'ZIP code' : 'Postcode'}
                            <input
                                className={field}
                                inputMode="numeric"
                                value={form.data.postcode}
                                onChange={(e) => form.setData('postcode', e.target.value)}
                            />
                            <InputError message={form.errors.postcode} />
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink min-h-11 w-fit rounded-full px-5 font-semibold text-white"
                            disabled={form.processing}
                        >
                            Add project
                        </button>
                    </form>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
