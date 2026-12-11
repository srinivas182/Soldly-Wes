import { router } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

import { SocialToggle } from './campaigns';

type Props = {
    accounts: {
        id: number;
        provider: string;
        label: string;
        name: string;
        enabled: boolean;
        status: string;
        error: string | null;
        expires: string | null;
    }[];
    meta: boolean;
    linkedin: boolean;
};

const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';

/** "Brand and marketing" → Social accounts (Sprint 12.5). */
export default function SocialAccounts({ accounts, meta, linkedin }: Props) {
    return (
        <BackOfficeShell area="agency" title="Social accounts">
            <PageHeader
                title="Brand and marketing"
                description="Connect the pages your campaigns post to. SoldSolo never posts without a campaign you set up or approve."
            />
            <MarketingTabs current="Social accounts" />
            <FlashStatus />
            <SectionCard title="Connect">
                <div className="flex flex-wrap gap-3">
                    <button type="button" className={solid} disabled={!meta} onClick={() => router.post('/agency/marketing/social/meta/connect')}>
                        Connect Facebook and Instagram
                    </button>
                    <button
                        type="button"
                        className={solid}
                        disabled={!linkedin}
                        onClick={() => router.post('/agency/marketing/social/linkedin/connect')}
                    >
                        Connect LinkedIn
                    </button>
                </div>
                {(!meta || !linkedin) && <p className="text-brand-muted mt-2 text-xs">Some connections aren't switched on yet.</p>}
                <p className="text-brand-muted mt-2 text-xs">Instagram needs a professional account linked to your Facebook Page.</p>
            </SectionCard>
            <SectionCard title="Connected" className="mt-6">
                {accounts.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing connected yet.</p>
                ) : (
                    <ul className="divide-y">
                        {accounts.map((a) => (
                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                <span>
                                    <span className="font-medium">{a.name}</span>
                                    <span className="text-brand-muted"> · {a.label}</span>
                                    {a.status === 'error' && (
                                        <span className="text-tone-amber-fg block">The connection stopped working: {a.error}. Connect it again.</span>
                                    )}
                                    {a.expires && <span className="text-brand-muted block">Connect again before {a.expires}.</span>}
                                </span>
                                <span className="flex items-center gap-4">
                                    <SocialToggle id={a.id} enabled={a.enabled} />
                                    <button
                                        type="button"
                                        className="text-tone-red-fg underline"
                                        onClick={() => router.delete(`/agency/marketing/social/${a.id}`, { preserveScroll: true })}
                                    >
                                        Disconnect <span className="sr-only">{a.name}</span>
                                    </button>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
