import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface DirectoryEntry {
    id: number;
    name: string;
    firm: string;
    states: string[];
    email: string;
    phone: string | null;
    website: string | null;
    referral_note: string | null;
    is_active: boolean;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

/** The conveyancer directory sellers see when they don't have one. */
export default function Conveyancers({ conveyancers, states }: { conveyancers: DirectoryEntry[]; states: string[] }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ name: string; firm: string; states: string[]; email: string; phone: string; website: string; referral_note: string }>({
        name: '',
        firm: '',
        states: [],
        email: '',
        phone: '',
        website: '',
        referral_note: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/admin/conveyancers', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <BackOfficeShell area="admin" title="Conveyancer directory">
            <PageHeader
                title="Conveyancer directory"
                description="Shown to sellers in the states each firm covers. Any referral fee must be written here: sellers see it."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-6 lg:grid-cols-2">
                <SectionCard title="In the directory">
                    {conveyancers.length === 0 ? (
                        <p className="text-sm">No conveyancers yet. Sellers are asked to add their own.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {conveyancers.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
                                    <div>
                                        <p className="font-semibold">
                                            {c.firm} {!c.is_active && <span className="text-brand-muted">(hidden)</span>}
                                        </p>
                                        <p>
                                            {c.name} · {c.email} · {c.states.join(', ')}
                                        </p>
                                        {c.referral_note && <p className="text-brand-muted">Referral: {c.referral_note}</p>}
                                    </div>
                                    <button
                                        type="button"
                                        className="border-brand-line min-h-10 rounded-full border bg-white px-3 font-medium"
                                        onClick={() => router.patch(`/admin/conveyancers/${c.id}`, {}, { preserveScroll: true })}
                                    >
                                        {c.is_active ? 'Hide' : 'Show'}
                                        <span className="sr-only"> {c.firm}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="Add a conveyancer">
                    <form onSubmit={submit} className="grid gap-3" noValidate>
                        {(
                            [
                                ['firm', 'Firm'],
                                ['name', 'Contact name'],
                                ['email', 'Email'],
                                ['phone', 'Phone'],
                                ['website', 'Website'],
                                ['referral_note', 'Referral fee SoldSolo receives (if any)'],
                            ] as const
                        ).map(([key, label]) => (
                            <label key={key} className="text-sm font-medium">
                                {label}
                                <input className={field} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                                <InputError message={form.errors[key]} />
                            </label>
                        ))}
                        <fieldset>
                            <legend className="text-sm font-medium">States covered</legend>
                            <div className="mt-1 flex flex-wrap gap-3">
                                {states.map((s) => (
                                    <label key={s} className="flex items-center gap-1.5 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={form.data.states.includes(s)}
                                            onChange={(e) =>
                                                form.setData(
                                                    'states',
                                                    e.target.checked ? [...form.data.states, s] : form.data.states.filter((x) => x !== s),
                                                )
                                            }
                                        />
                                        {s}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.states} />
                        </fieldset>
                        <div>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                            >
                                Add to the directory
                            </button>
                        </div>
                    </form>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
