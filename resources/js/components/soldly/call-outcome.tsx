import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';
import { router } from '@inertiajs/react';

const OUTCOMES: [string, string][] = [
    ['spoke', 'Spoke to them'],
    ['no_answer', 'No answer'],
    ['left_message', 'Left a message'],
    ['booked', 'Booked an appraisal'],
];

/**
 * After a call (Sprint 50.8): one tap logs how it went and sets what happens next. No answer means try again tomorrow,
 * a message means call back in two days, and a booked appraisal moves a new lead to Appraisal booked.
 */
export function CallOutcome({ base, name, onDone }: { base: string; name: string; onDone: () => void }) {
    const send = (outcome: string) =>
        router.post(`${base}/call-outcome`, { outcome }, { preserveScroll: true, preserveState: true, onFinish: onDone });
    useLockBodyScroll();

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="call-outcome-title"
            className="fixed inset-x-0 bottom-0 z-[60] rounded-t-2xl bg-white p-4 shadow-2xl sm:inset-x-auto sm:right-4 sm:bottom-4 sm:w-96 sm:rounded-2xl"
        >
            <h2 id="call-outcome-title" className="font-semibold">
                How did the call with {name} go?
            </h2>
            <div className="mt-3 grid grid-cols-2 gap-2">
                {OUTCOMES.map(([k, v]) => (
                    <button
                        key={k}
                        type="button"
                        className="border-brand-line hover:bg-brand-mint min-h-12 rounded-xl border bg-white px-3 text-sm font-semibold"
                        onClick={() => send(k)}
                    >
                        {v}
                    </button>
                ))}
            </div>
            <button type="button" className="mt-3 text-sm underline" onClick={onDone}>
                Not now
            </button>
        </div>
    );
}
