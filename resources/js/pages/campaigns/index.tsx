import { Link } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

import { statusLabels } from '../areas/agency/marketing/campaigns';

type Props = { area: AreaKey; campaigns: { id: number; moment: string; status: string; address: string | null; created_at: string | null }[] };

/** Campaigns for the agent's listings, or the whole agency (Sprint 12.5). */
export default function CampaignList({ area, campaigns }: Props) {
    const waiting = campaigns.filter((c) => c.status === 'waiting');

    return (
        <BackOfficeShell area={area} title="Campaigns">
            <PageHeader
                title="Campaigns"
                description="Posts, emails and letterbox drops for your listings. Check the words, then approve."
                actions={
                    <Link
                        href={`/${area}/newsletters`}
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                    >
                        Newsletters
                    </Link>
                }
            />
            <FlashStatus />
            {waiting.length > 0 && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mb-4 rounded-xl p-3 text-sm">
                    {waiting.length} {waiting.length === 1 ? 'campaign is' : 'campaigns are'} waiting for you to approve.
                </p>
            )}
            <SectionCard title="All campaigns">
                {campaigns.length === 0 ? (
                    <EmptyState icon={Megaphone} title="No campaigns yet">
                        A campaign is drafted for you when a listing goes live, changes price, has an open home or sells. You check the words, then
                        approve.
                    </EmptyState>
                ) : (
                    <ul className="divide-y">
                        {campaigns.map((c) => (
                            <li key={c.id} className="py-3 text-sm">
                                <a href={`/${area}/campaigns/${c.id}`} className="font-medium underline">
                                    {c.moment}: {c.address}
                                </a>
                                <span className="text-brand-muted">
                                    {' '}
                                    · {statusLabels[c.status] ?? c.status} · {c.created_at}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
