import { router, usePage } from '@inertiajs/react';

import { SectionCard } from '@/components/soldly/section-card';
import { SrePartnerBadge, SreSupportNote } from '@/components/soldly/sre-partner-badge';
import { type SharedData } from '@/types';

export interface SrePanelData {
    configured: boolean;
    connected: boolean;
    member: boolean;
    account: string | null;
    summary: string | null;
    quota: { used?: number; limit?: number } | null;
    agency_percent: number;
    seller_percent: number;
}

const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/**
 * socialrealestate.ai: connect the account, see the plan, join a paid plan. Members' listings go
 * there automatically and they pay less for SoldSolo.
 */
export function SrePanel({ sre, area }: { sre: SrePanelData; area: 'agency' | 'seller' }) {
    const brand = usePage<SharedData>().props.name ?? 'Soldly';
    const percent = area === 'agency' ? sre.agency_percent : sre.seller_percent;
    const saving = area === 'agency' ? `${percent}% off your ${brand} subscription` : `${percent}% off ${brand} packages`;

    return (
        <SectionCard title="socialrealestate.ai">
            <SrePartnerBadge className="mb-3" />
            {sre.connected ? (
                <div className="grid gap-2 text-sm">
                    <p>
                        Connected to <span className="font-semibold">{sre.account ?? 'your account'}</span> · {sre.summary}
                    </p>
                    {sre.member ? (
                        <p className="text-tone-green-fg">
                            Your listings go to socialrealestate.ai automatically, under its own rules
                            {sre.quota?.limit !== undefined && ` (${sre.quota.used ?? 0} of ${sre.quota.limit} listings used)`}
                            {percent > 0 ? `, and you get ${saving}` : ''}.
                        </p>
                    ) : (
                        <p>
                            Only paid plans list on socialrealestate.ai. Choose one to start listing there{percent > 0 ? ` and get ${saving}` : ''}.{' '}
                            <a href={`/${area}/socialrealestate/join`} className="text-brand-green font-semibold underline">
                                Choose a plan
                            </a>
                        </p>
                    )}
                    <div>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => {
                                if (window.confirm('Disconnect socialrealestate.ai? The member price ends at your next renewal.')) {
                                    router.delete(`/${area}/socialrealestate`, { preserveScroll: true });
                                }
                            }}
                        >
                            Disconnect
                        </button>
                    </div>
                </div>
            ) : (
                <div className="grid gap-3 text-sm">
                    <p>
                        {percent > 0
                            ? `Members on a paid socialrealestate.ai plan get ${saving}, and their listings go there automatically.`
                            : 'Listings of members on a paid socialrealestate.ai plan go there automatically.'}{' '}
                        Seller contact details are never shared; enquiries from socialrealestate.ai come to you here.
                    </p>
                    {sre.configured ? (
                        <div className="flex flex-wrap gap-2">
                            <a href={`/${area}/socialrealestate/connect`} className={button}>
                                Connect my account
                            </a>
                            <a href={`/${area}/socialrealestate/join`} className={ghost}>
                                Join socialrealestate.ai
                            </a>
                        </div>
                    ) : (
                        <p className="text-brand-muted">Connecting opens soon.</p>
                    )}
                </div>
            )}
            <SreSupportNote className="mt-4" />
        </SectionCard>
    );
}
