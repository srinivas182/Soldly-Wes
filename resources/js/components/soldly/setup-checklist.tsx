import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';

import { cn } from '@/lib/utils';
import { ProgressBar } from './progress-bar';

export interface ChecklistStep {
    key: string;
    label: string;
    description: string;
    actionUrl: string | null;
    complete: boolean;
}

export interface Checklist {
    name: string;
    steps: ChecklistStep[];
    completed: number;
    total: number;
    percent: number;
    nextStep: string | null;
}

/** Setup progress with steps that tick themselves off. Hidden once everything is done. */
export function SetupChecklist({ checklist, title = 'Finish setting up' }: { checklist: Checklist; title?: string }) {
    if (checklist.completed === checklist.total) {
        return null;
    }

    return (
        <section aria-label={title} className="border-brand-line mb-5 rounded-2xl border bg-white p-5">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                <h2 className="font-semibold">
                    {title}: {checklist.completed} of {checklist.total} done
                </h2>
                <div className="min-w-40 flex-1">
                    <ProgressBar value={checklist.percent} label="Setup progress" />
                </div>
            </div>
            <ol className="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                {checklist.steps.map((step) => (
                    <li
                        key={step.key}
                        className={cn('flex gap-3 rounded-xl p-3', step.key === checklist.nextStep ? 'bg-brand-mint' : 'bg-brand-cream')}
                        aria-current={step.key === checklist.nextStep ? 'step' : undefined}
                    >
                        <span
                            className={cn(
                                'mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full border-2',
                                step.complete ? 'border-brand-green bg-brand-green text-white' : 'border-brand-line bg-white',
                            )}
                            aria-hidden="true"
                        >
                            {step.complete && <Check className="size-3.5" />}
                        </span>
                        <div className="min-w-0">
                            <p className={cn('text-sm font-semibold', step.complete && 'text-brand-muted line-through')}>
                                {step.label}
                                <span className="sr-only">{step.complete ? ' (done)' : ' (to do)'}</span>
                            </p>
                            {!step.complete && <p className="text-brand-muted text-xs">{step.description}</p>}
                            {!step.complete && step.actionUrl && (
                                <Link href={step.actionUrl} className="text-brand-green mt-1 inline-block text-xs font-semibold underline">
                                    Do this now
                                </Link>
                            )}
                        </div>
                    </li>
                ))}
            </ol>
        </section>
    );
}
