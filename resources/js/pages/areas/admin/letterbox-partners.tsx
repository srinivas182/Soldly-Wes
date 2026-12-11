import { useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Partner = {
    id: number;
    name: string;
    email: string;
    states: string[];
    postcard_cents_per_100: number;
    dl_cents_per_100: number;
    minimum: number;
    turnaround_days: number;
    active: boolean;
};

const STATES = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];
const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

function PartnerForm({ partner }: { partner?: Partner }) {
    const form = useForm({
        name: partner?.name ?? '',
        email: partner?.email ?? '',
        states: partner?.states ?? [],
        postcard_cents_per_100: partner?.postcard_cents_per_100 ?? 6500,
        dl_cents_per_100: partner?.dl_cents_per_100 ?? 5500,
        minimum: partner?.minimum ?? 500,
        turnaround_days: partner?.turnaround_days ?? 5,
        active: partner?.active ?? true,
    });
    const id = partner?.id ?? 'new';

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                if (partner) form.put(`/admin/letterbox-partners/${partner.id}`, { preserveScroll: true });
                else form.post('/admin/letterbox-partners', { preserveScroll: true, onSuccess: () => form.reset() });
            }}
            className="grid gap-3 sm:grid-cols-4"
        >
            <label className="block text-sm font-medium sm:col-span-2">
                Name
                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                {form.errors.name && <span className="text-tone-red-fg block text-xs">{form.errors.name}</span>}
            </label>
            <label className="block text-sm font-medium sm:col-span-2">
                Email for jobs
                <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                {form.errors.email && <span className="text-tone-red-fg block text-xs">{form.errors.email}</span>}
            </label>
            <fieldset className="text-sm sm:col-span-4">
                <legend className="font-medium">States covered</legend>
                <div className="mt-1 flex flex-wrap gap-3">
                    {STATES.map((s) => (
                        <label key={s} className="flex items-center gap-1">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.states.includes(s)}
                                onChange={(e) =>
                                    form.setData('states', e.target.checked ? [...form.data.states, s] : form.data.states.filter((x) => x !== s))
                                }
                                aria-describedby={`states-${id}`}
                            />
                            {s}
                        </label>
                    ))}
                </div>
                {form.errors.states && (
                    <span id={`states-${id}`} className="text-tone-red-fg block text-xs">
                        {form.errors.states}
                    </span>
                )}
            </fieldset>
            <label className="block text-sm font-medium">
                Postcards, cents per 100
                <input
                    type="number"
                    className={field}
                    value={form.data.postcard_cents_per_100}
                    onChange={(e) => form.setData('postcard_cents_per_100', Number(e.target.value))}
                />
            </label>
            <label className="block text-sm font-medium">
                DL flyers, cents per 100
                <input
                    type="number"
                    className={field}
                    value={form.data.dl_cents_per_100}
                    onChange={(e) => form.setData('dl_cents_per_100', Number(e.target.value))}
                />
            </label>
            <label className="block text-sm font-medium">
                Minimum
                <input type="number" className={field} value={form.data.minimum} onChange={(e) => form.setData('minimum', Number(e.target.value))} />
            </label>
            <label className="block text-sm font-medium">
                Days to deliver
                <input
                    type="number"
                    className={field}
                    value={form.data.turnaround_days}
                    onChange={(e) => form.setData('turnaround_days', Number(e.target.value))}
                />
            </label>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" className="size-4" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />
                Taking jobs
            </label>
            <div className="sm:col-span-3">
                <button
                    type="submit"
                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                    disabled={form.processing}
                >
                    {partner ? 'Save' : 'Add partner'}
                </button>
            </div>
        </form>
    );
}

/** Letterbox partners (Sprint 12.5). */
export default function LetterboxPartners({ partners }: { partners: Partner[] }) {
    return (
        <BackOfficeShell area="admin" title="Letterbox partners">
            <PageHeader
                title="Letterbox partners"
                description="Printers and distributors who take letterbox jobs from agencies. Prices include GST; SoldSolo adds its fee on top."
            />
            <FlashStatus />
            <div className="space-y-4">
                {partners.map((p) => (
                    <SectionCard key={p.id} title={p.name}>
                        <PartnerForm partner={p} />
                    </SectionCard>
                ))}
                <SectionCard title="Add a partner">
                    <PartnerForm />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
