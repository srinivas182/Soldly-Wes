import { Sparkles } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface WhatsNewProps {
    area: 'agency' | 'agent' | 'seller';
    wall?: { name: string; ideas: number }[];
    releases: { id: number; title: string; body: string; published_at: string | null; new: boolean; ideas: { id: number; title: string }[] }[];
}

/** What's new: every update, for everyone (Sprint 35.1). */
export default function WhatsNew({ area, releases, wall = [] }: WhatsNewProps) {
    return (
        <BackOfficeShell area={area} title="What’s new">
            <PageHeader title="What’s new" description="Everything we add goes to everyone. Ideas from people like you are marked." />
            {wall.length > 0 && (
                <SectionCard title="Thank you, this quarter’s contributors" className="mb-5">
                    <ul className="flex flex-wrap gap-2 text-sm">
                        {wall.map((w) => (
                            <li key={w.name} className="bg-brand-cream rounded-full px-3 py-1">
                                {w.name} · {w.ideas} {w.ideas === 1 ? 'idea' : 'ideas'} shipped
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {releases.length === 0 ? (
                <div className="border-brand-line rounded-2xl border bg-white">
                    <EmptyState icon={Sparkles} title="No updates yet">
                        New features are listed here as they go live, with the ideas they came from.{' '}
                        <a href={`/${area}/ideas`} className="text-brand-green font-semibold underline">
                            Share an idea
                        </a>
                    </EmptyState>
                </div>
            ) : (
                <div className="space-y-4">
                    {releases.map((r) => (
                        <SectionCard key={r.id} title={r.title}>
                            <p className="text-brand-muted text-xs">
                                {r.published_at &&
                                    new Date(r.published_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}
                                {r.new && (
                                    <span className="bg-tone-green-bg text-tone-green-fg ml-2 rounded-full px-2 py-0.5 font-semibold">New</span>
                                )}
                            </p>
                            <p className="mt-2 text-sm whitespace-pre-line">{r.body}</p>
                            {r.ideas.length > 0 && (
                                <p className="text-brand-muted mt-2 text-sm">From your ideas: {r.ideas.map((i) => `“${i.title}”`).join(', ')}</p>
                            )}
                        </SectionCard>
                    ))}
                </div>
            )}
        </BackOfficeShell>
    );
}
