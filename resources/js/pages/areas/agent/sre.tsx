import { SrePartnerBadge, SreSupportNote } from '@/components/soldly/sre-partner-badge';
import { usePage } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SreAccountConsent, type SreAccountPanel } from '@/components/soldly/sre-account-consent';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

/** An agent's own socialrealestate.ai account (Sprint 31.3). */
export default function AgentSre({ sre }: { sre: SreAccountPanel }) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="agent" title="socialrealestate.ai">
            <PageHeader title="socialrealestate.ai" description="Your listings on socialrealestate.ai, under your own name." />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="max-w-2xl">
                <SrePartnerBadge className="mb-4" />
                <SreAccountConsent sre={sre} action="/agent/socialrealestate/account" disconnect="/agent/socialrealestate/account" />
                <SreSupportNote className="mt-4" />
            </div>
        </BackOfficeShell>
    );
}
