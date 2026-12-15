import { router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { type SharedData } from '@/types';

export interface VendorTimes {
    can_manage: boolean;
    upcoming: { id: number; label: string; type: string; bookable: boolean; booked: number }[];
    lengths: number[];
    gaps: number[];
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';

/**
 * The seller's inspection times on their private page (Sprint 47.1): add an open home or private
 * times, cancel a time. Their agent is emailed every change. No buyer names are shown.
 */
export function VendorTimesCard({ token, times }: { token: string; times: VendorTimes }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ kind: 'open_home', date: '', start: '11:00', end: '11:30', capacity: '', minutes: '30', gap: '0' });
    const errors = form.errors as Record<string, string>;

    return (
        <section className="border-brand-line rounded-2xl border bg-white p-5" aria-label="Your inspection times">
            <h2 className="text-lg font-semibold">Your inspection times</h2>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-2 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {times.upcoming.length === 0 ? (
                <p className="mt-2 text-sm">No times set yet.</p>
            ) : (
                <ul className="divide-brand-line mt-2 divide-y text-sm">
                    {times.upcoming.map((t) => (
                        <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>
                                <span className="font-medium">{t.label}</span>
                                <span className="text-brand-muted block text-xs">
                                    {t.bookable
                                        ? t.booked > 0
                                            ? 'Private time, booked'
                                            : 'Private time, free'
                                        : t.type === 'private'
                                          ? 'Private inspection'
                                          : `Open home · ${t.booked} booked`}
                                </span>
                            </span>
                            {times.can_manage && (
                                <button
                                    type="button"
                                    className="text-sm underline"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                t.booked > 0
                                                    ? 'People are booked. They will be told it is cancelled. Cancel this time?'
                                                    : 'Cancel this time?',
                                            )
                                        ) {
                                            router.post(`/vendor/${token}/inspections/${t.id}/cancel`, {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Cancel<span className="sr-only"> {t.label}</span>
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {times.can_manage ? (
                <form
                    className="mt-4 grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/vendor/${token}/inspections`, { preserveScroll: true, onSuccess: () => form.reset('date') });
                    }}
                >
                    <fieldset className="text-sm">
                        <legend className="font-medium">Add</legend>
                        <div className="mt-1 flex flex-wrap gap-4">
                            <label className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="vendor-kind"
                                    checked={form.data.kind === 'open_home'}
                                    onChange={() => form.setData('kind', 'open_home')}
                                />
                                An open home
                            </label>
                            <label className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="vendor-kind"
                                    checked={form.data.kind === 'private_slots'}
                                    onChange={() => form.setData('kind', 'private_slots')}
                                />
                                Private times (one buyer each)
                            </label>
                        </div>
                    </fieldset>
                    <div className="grid grid-cols-3 gap-3">
                        <label className="text-sm font-medium">
                            Date
                            <input
                                type="date"
                                className={field}
                                value={form.data.date}
                                onChange={(e) => form.setData('date', e.target.value)}
                                required
                            />
                        </label>
                        <label className="text-sm font-medium">
                            From
                            <input
                                type="time"
                                className={field}
                                value={form.data.start}
                                onChange={(e) => form.setData('start', e.target.value)}
                                required
                            />
                        </label>
                        <label className="text-sm font-medium">
                            To
                            <input
                                type="time"
                                className={field}
                                value={form.data.end}
                                onChange={(e) => form.setData('end', e.target.value)}
                                required
                            />
                        </label>
                    </div>
                    {form.data.kind === 'private_slots' && (
                        <div className="grid grid-cols-2 gap-3">
                            <label className="text-sm font-medium">
                                Each time lasts
                                <select className={field} value={form.data.minutes} onChange={(e) => form.setData('minutes', e.target.value)}>
                                    {times.lengths.map((m) => (
                                        <option key={m} value={m}>
                                            {m} minutes
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm font-medium">
                                Gap between buyers
                                <select className={field} value={form.data.gap} onChange={(e) => form.setData('gap', e.target.value)}>
                                    {times.gaps.map((g) => (
                                        <option key={g} value={g}>
                                            {g === 0 ? 'No gap' : `${g} minutes`}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                    )}
                    <InputError message={errors.date ?? errors.starts_at ?? errors.ends_at ?? errors.minutes} />
                    <div>
                        <button type="submit" className={button} disabled={form.processing || form.data.date === ''}>
                            Add
                        </button>
                    </div>
                    <p className="text-brand-muted text-xs">Your agent is emailed every change.</p>
                </form>
            ) : (
                <p className="text-brand-muted mt-3 text-sm">Your agent sets the inspection times. Ask them if you’d like a change.</p>
            )}
        </section>
    );
}
