import { router } from '@inertiajs/react';
import { CheckCircle2, Circle, Clock } from 'lucide-react';
import { useState } from 'react';

export interface SaleStep {
    key: string;
    label: string;
    due_at: string | null;
    done_at: string | null;
    done_by: string | null;
    source: string;
    note: string | null;
}

const dateText = (iso: string) => new Date(iso).toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const toInput = (iso: string | null) => (iso ? iso.slice(0, 10) : '');

/** The steps to settlement. With a base URL, each step can be marked done or given a date. */
export function SaleSteps({ steps, base }: { steps: SaleStep[]; base?: string }) {
    const [editing, setEditing] = useState<string | null>(null);
    const [due, setDue] = useState('');
    const now = Date.now();

    return (
        <ol className="space-y-3">
            {steps.map((s) => {
                const late = !s.done_at && s.due_at !== null && new Date(s.due_at).getTime() < now;

                return (
                    <li key={s.key} className="flex items-start gap-3">
                        {s.done_at ? (
                            <CheckCircle2 className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden />
                        ) : s.due_at ? (
                            <Clock className={`mt-0.5 size-5 shrink-0 ${late ? 'text-tone-red-fg' : 'text-tone-blue-fg'}`} aria-hidden />
                        ) : (
                            <Circle className="text-brand-muted mt-0.5 size-5 shrink-0" aria-hidden />
                        )}
                        <div className="min-w-0 flex-1 text-sm">
                            <p className="font-medium">{s.label}</p>
                            <p className={late ? 'text-tone-red-fg' : 'text-brand-muted'}>
                                {s.done_at
                                    ? `Done ${dateText(s.done_at)}${s.done_by ? ` (${s.done_by})` : ''}`
                                    : s.due_at
                                      ? `${late ? 'Was due' : 'Due'} ${dateText(s.due_at)}${s.source === 'worked_out' ? ' (worked out from the contract)' : ''}`
                                      : 'No date yet'}
                            </p>
                            {s.note && <p className="text-brand-muted">{s.note}</p>}
                            {base && (
                                <div className="mt-1 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        className="text-brand-green-dark text-sm font-medium underline"
                                        onClick={() => router.put(`${base}/${s.key}`, { done: !s.done_at }, { preserveScroll: true })}
                                    >
                                        {s.done_at ? 'Not done yet' : 'Mark done'}
                                        <span className="sr-only">: {s.label}</span>
                                    </button>
                                    {!s.done_at && (
                                        <button
                                            type="button"
                                            className="text-brand-green-dark text-sm font-medium underline"
                                            onClick={() => {
                                                setEditing(editing === s.key ? null : s.key);
                                                setDue(toInput(s.due_at));
                                            }}
                                            aria-expanded={editing === s.key}
                                        >
                                            Set the date<span className="sr-only">: {s.label}</span>
                                        </button>
                                    )}
                                </div>
                            )}
                            {base && editing === s.key && (
                                <div className="mt-2 flex flex-wrap items-end gap-2">
                                    <label className="text-sm font-medium">
                                        Due date
                                        <input
                                            type="date"
                                            className="border-brand-line mt-1 block rounded-lg border px-3 py-1.5"
                                            value={due}
                                            onChange={(e) => setDue(e.target.value)}
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        className="bg-brand-ink min-h-9 rounded-full px-3 text-sm font-semibold text-white"
                                        onClick={() =>
                                            router.put(
                                                `${base}/${s.key}`,
                                                { due_at: due || null },
                                                { preserveScroll: true, onSuccess: () => setEditing(null) },
                                            )
                                        }
                                    >
                                        Save
                                    </button>
                                </div>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
