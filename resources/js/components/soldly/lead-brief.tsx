import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';

export interface LeadBrief {
    who: string;
    looked_at: string;
    asked: string;
    also_selling: string;
    next_step: string;
    draft: string;
    at: string;
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/** The AI lead brief (Sprint 33.7): who, what they looked at and asked, selling too?, next step, a draft. */
export function LeadBriefCard({ brief, onUseDraft, compact = false }: { brief: LeadBrief; onUseDraft?: (text: string) => void; compact?: boolean }) {
    const [showDraft, setShowDraft] = useState(false);
    const rows: [string, string][] = [
        ['Who', brief.who],
        ['Looked at', brief.looked_at],
        ['Asked', brief.asked],
        ['Selling too?', brief.also_selling],
        ['Next step', brief.next_step],
    ];
    const body = (
        <div className="grid gap-2 text-sm">
            <dl className="grid gap-1 sm:grid-cols-[8rem_1fr]">
                {rows.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-brand-muted">{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
            {brief.draft !== '' && (
                <div className="flex flex-wrap gap-2">
                    {onUseDraft ? (
                        <button type="button" className={ghost} onClick={() => onUseDraft(brief.draft)}>
                            Use the draft reply
                        </button>
                    ) : (
                        <button type="button" className={ghost} aria-expanded={showDraft} onClick={() => setShowDraft(!showDraft)}>
                            {showDraft ? 'Hide the draft reply' : 'See a draft reply'}
                        </button>
                    )}
                </div>
            )}
            {showDraft && <p className="bg-brand-cream rounded-xl p-3 whitespace-pre-line">{brief.draft}</p>}
            <p className="text-brand-muted text-xs">
                Written by AI from what Soldly knows. Check it before you rely on it; edit any draft before sending.
            </p>
        </div>
    );

    return compact ? body : <SectionCard title="Lead brief">{body}</SectionCard>;
}
