import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface WhatsNewProps {
    area: 'agency' | 'agent' | 'seller';
    releases: { id: number; title: string; body: string; published_at: string | null; new: boolean; ideas: { id: number; title: string }[] }[];
}

/** What's new: every update, for everyone (Sprint 35.1). */
export default function WhatsNew({ area, releases }: WhatsNewProps) {
    return (
        <BackOfficeShell area={area} title="What’s new">
            <PageHeader title="What’s new" description="Everything we add goes to everyone. Ideas from people like you are marked." />
            {releases.length === 0 ? (
                <p className="text-brand-muted text-sm">Nothing yet. The first update will show here.</p>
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
