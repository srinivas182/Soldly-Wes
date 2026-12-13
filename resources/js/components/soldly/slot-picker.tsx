import { useState } from 'react';

export interface SlotDay {
    date: string;
    label: string;
    slots: { start: string; label: string }[];
}

/** Choose a day, then a time (Sprint 33.3). Times are shown in the agent's time zone. */
export function SlotPicker({ days, value, onChange }: { days: SlotDay[]; value: string | null; onChange: (start: string) => void }) {
    const [day, setDay] = useState(days[0]?.date ?? null);
    const current = days.find((d) => d.date === day) ?? days[0];

    if (days.length === 0) {
        return <p className="text-sm">No free times in the next few weeks. Send a message instead and they’ll find a time with you.</p>;
    }

    return (
        <div className="grid gap-3">
            <div className="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Day">
                {days.map((d) => (
                    <button
                        key={d.date}
                        type="button"
                        aria-pressed={current?.date === d.date}
                        onClick={() => setDay(d.date)}
                        className={`min-h-11 shrink-0 rounded-xl border px-3 text-sm font-medium ${current?.date === d.date ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
                    >
                        {d.label}
                    </button>
                ))}
            </div>
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-5" role="group" aria-label={`Times on ${current?.label ?? ''}`}>
                {current?.slots.map((s) => (
                    <button
                        key={s.start}
                        type="button"
                        aria-pressed={value === s.start}
                        onClick={() => onChange(s.start)}
                        className={`min-h-11 rounded-xl border text-sm font-medium ${value === s.start ? 'bg-brand-green border-brand-green text-white' : 'border-brand-line bg-white'}`}
                    >
                        {s.label}
                    </button>
                ))}
            </div>
        </div>
    );
}
