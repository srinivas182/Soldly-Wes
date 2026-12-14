import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Line {
    name: string;
    price: string;
    includes: string[];
}

export interface AgentServicesProps {
    lines: Line[];
    note: string | null;
    max: number;
    profileUrl: string;
    verifiedLeads: number;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';

/** Services and fees that sellers see after confirming their mobile (Sprint 35.6). */
export default function AgentServices({ lines, note, max, profileUrl, verifiedLeads }: AgentServicesProps) {
    const form = useForm({
        lines: lines.map((l) => ({ name: l.name, price: l.price, includes: l.includes.join('\n') })),
        note: note ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, key: 'name' | 'price' | 'includes', value: string) =>
        form.setData(
            'lines',
            form.data.lines.map((l, j) => (j === i ? { ...l, [key]: value } : l)),
        );

    return (
        <BackOfficeShell area="agent" title="Services and fees">
            <PageHeader
                title="Services and fees"
                description="Sellers see these on your profile after they confirm their mobile number. Each one comes to you as a verified seller lead, and nobody else gets their details."
                actions={
                    <a href={profileUrl} className={ghost} target="_blank" rel="noreferrer">
                        See your profile
                    </a>
                }
            />
            <FlashStatus />
            <p className="mb-4 text-sm">
                Verified sellers in the last 30 days: <span className="font-semibold">{verifiedLeads}</span>
            </p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put('/agent/services', { preserveScroll: true });
                }}
                className="space-y-5"
            >
                {form.data.lines.map((line, i) => (
                    <SectionCard key={i} title={line.name || `Service ${i + 1}`}>
                        <div className="grid gap-3 text-sm sm:grid-cols-2">
                            <label className="block">
                                <span className="font-medium">Name</span>
                                <input
                                    className={field}
                                    value={line.name}
                                    onChange={(e) => set(i, 'name', e.target.value)}
                                    placeholder="Full service sale"
                                />
                                <InputError message={errors[`lines.${i}.name`]} />
                            </label>
                            <label className="block">
                                <span className="font-medium">Price or fee</span>
                                <input
                                    className={field}
                                    value={line.price}
                                    onChange={(e) => set(i, 'price', e.target.value)}
                                    placeholder="2.2% incl. GST"
                                />
                                <InputError message={errors[`lines.${i}.price`]} />
                            </label>
                        </div>
                        <label className="mt-3 block text-sm">
                            <span className="font-medium">What’s included (one per line)</span>
                            <textarea className={field} rows={4} value={line.includes} onChange={(e) => set(i, 'includes', e.target.value)} />
                        </label>
                        <button
                            type="button"
                            className="text-brand-muted mt-2 text-sm underline"
                            onClick={() =>
                                form.setData(
                                    'lines',
                                    form.data.lines.filter((_, j) => j !== i),
                                )
                            }
                        >
                            Remove this service
                        </button>
                    </SectionCard>
                ))}
                {form.data.lines.length < max && (
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => form.setData('lines', [...form.data.lines, { name: '', price: '', includes: '' }])}
                    >
                        Add a service
                    </button>
                )}
                <label className="block text-sm">
                    <span className="font-medium">A note under your services (optional)</span>
                    <textarea
                        className={field}
                        rows={2}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                        placeholder="All fees include GST. Marketing is paid upfront."
                    />
                    <InputError message={form.errors.note} />
                </label>
                <button type="submit" className={button} disabled={form.processing}>
                    Save
                </button>
            </form>
        </BackOfficeShell>
    );
}
