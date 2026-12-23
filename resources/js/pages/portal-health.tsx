import { AlertTriangle, CheckCircle2 } from 'lucide-react';

import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface PortalHealthRow {
    key: string;
    name: string;
    live: number;
    waiting: number;
    refused: number;
    stuck: number;
    last_good_at: string | null;
    health: 'ok' | 'attention';
}

interface RefusedRow {
    listing: string;
    portal: string;
    reason: string;
    fix_url: string;
    at: string | null;
}

interface PortalHealthProps {
    area: 'agency' | 'admin';
    portals: PortalHealthRow[];
    refused: RefusedRow[];
    soldly?: { portal: string; connected: boolean; last_error: string | null; last_synced_at: string | null }[] | null;
}

const when = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : 'Not yet';

/** How sending to every portal is going (Sprint 31.5). */
export default function PortalHealth({ area, portals, refused, soldly = null }: PortalHealthProps) {
    return (
        <BackOfficeShell area={area} title="Portal health">
            <PageHeader
                title="Portal health"
                description={
                    area === 'agency'
                        ? 'How your listings are going on each portal, and anything a portal refused with how to fix it.'
                        : "Every portal across Soldly, and Soldly's own realestate.com.au and Domain accounts."
                }
            />
            {area === 'agency' && <IntegrationTabs current="Portal health" />}
            <div className="space-y-6">
                {soldly && soldly.length > 0 && (
                    <SectionCard title="Soldly's own portal accounts">
                        <p className="mb-2 text-sm">
                            <a href="/admin/portal-links" className="text-brand-green font-semibold underline">
                                Agencies listing through these accounts
                            </a>
                        </p>
                        <ul className="space-y-2 text-sm">
                            {soldly.map((a) => (
                                <li key={a.portal} className="flex flex-wrap items-center gap-2">
                                    {a.connected && !a.last_error ? (
                                        <CheckCircle2 className="text-tone-green-fg size-4" aria-hidden="true" />
                                    ) : (
                                        <AlertTriangle className="text-tone-red-fg size-4" aria-hidden="true" />
                                    )}
                                    <span className="font-medium">{a.portal}</span>
                                    <span className="text-brand-muted">
                                        {a.connected ? `Connected · last sent ${when(a.last_synced_at)}` : 'Not connected'}
                                    </span>
                                    {a.last_error && <span className="text-tone-red-fg">{a.last_error}</span>}
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
                <SectionCard title="Portals">
                    {portals.length === 0 ? (
                        <p className="text-brand-muted text-sm">No listings have gone to a portal yet.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Listings on each portal</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-2 font-medium">Portal</th>
                                    <th className="py-2 font-medium">Live</th>
                                    <th className="py-2 font-medium">Waiting</th>
                                    <th className="py-2 font-medium">Refused</th>
                                    <th className="py-2 font-medium">Last good send</th>
                                </tr>
                            </thead>
                            <tbody>
                                {portals.map((p) => (
                                    <tr key={p.key} className="border-brand-line border-t">
                                        <td className="py-2">
                                            <span className="inline-flex items-center gap-1.5 font-medium">
                                                {p.health === 'ok' ? (
                                                    <CheckCircle2 className="text-tone-green-fg size-4" aria-label="Healthy" />
                                                ) : (
                                                    <AlertTriangle className="text-tone-orange-fg size-4" aria-label="Needs attention" />
                                                )}
                                                {p.name}
                                            </span>
                                        </td>
                                        <td className="py-2">{p.live}</td>
                                        <td className="py-2">
                                            {p.waiting}
                                            {p.stuck > 0 && <span className="text-tone-orange-fg"> ({p.stuck} waiting over 6 hours)</span>}
                                        </td>
                                        <td className="py-2">{p.refused}</td>
                                        <td className="py-2">{when(p.last_good_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </SectionCard>
                <SectionCard title="Refused by a portal">
                    {refused.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing refused. Listings waiting over 6 hours are sent again every morning.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {refused.map((r, i) => (
                                <li key={i} className="flex flex-wrap items-start justify-between gap-3 py-3">
                                    <span>
                                        <span className="font-medium">{r.listing}</span> · {r.portal}
                                        <span className="text-brand-muted block">{r.reason}</span>
                                    </span>
                                    <a href={r.fix_url} className="text-brand-green shrink-0 font-semibold underline">
                                        Fix it
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
