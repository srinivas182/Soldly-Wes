import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { SectionCard } from '@/components/soldly/section-card';

export interface Availability {
    working: boolean;
    away_until: string | null;
    cover_user_id: number | null;
    team: { id: number; name: string }[];
}

/** "Taking leads" or away, with who covers: the agent sets it themselves (Sprint 11.1). */
export function AvailabilityCard({ availability, url }: { availability: Availability; url: string }) {
    const form = useForm({
        working: availability.working,
        away_until: availability.away_until ?? '',
        cover_user_id: availability.cover_user_id ? String(availability.cover_user_id) : '',
    });

    return (
        <SectionCard title={availability.working ? 'You are taking leads' : 'You are away'}>
            <form
                className="grid gap-3 text-sm sm:grid-cols-3 sm:items-end"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        working: d.working,
                        away_until: d.working ? null : d.away_until || null,
                        cover_user_id: d.working ? null : d.cover_user_id || null,
                    }));
                    form.post(url, { preserveScroll: true });
                }}
            >
                <label className="flex items-center gap-2 font-medium">
                    <input type="checkbox" checked={form.data.working} onChange={(e) => form.setData('working', e.target.checked)} />
                    Taking new leads
                </label>
                {!form.data.working && (
                    <>
                        <label className="font-medium">
                            Back on
                            <input
                                type="date"
                                className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                                value={form.data.away_until}
                                onChange={(e) => form.setData('away_until', e.target.value)}
                            />
                            <InputError message={form.errors.away_until} />
                        </label>
                        <label className="font-medium">
                            Who covers you
                            <select
                                className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                                value={form.data.cover_user_id}
                                onChange={(e) => form.setData('cover_user_id', e.target.value)}
                            >
                                <option value="">The rest of the team</option>
                                {availability.team.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </>
                )}
                <div>
                    <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                        Save
                    </button>
                </div>
            </form>
        </SectionCard>
    );
}
