import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

/** Admin → Cells (Sprint 49.5): every cell, what it serves, and the platform's figures added up. */
export interface CellRow {
    id: string;
    name: string;
    status: string;
    wave: number;
    this_cell: boolean;
    reachable: boolean;
    agencies: number;
    people: number;
    site_addresses: number;
    listings_indexed: number;
    /** Sprint 49.6: the release this cell is on and how its wave went. */
    release: { tag: string; status: string; note: string | null; at: string | null } | null;
    figures_day: string | null;
    figures: Partial<Record<'mrr_cents' | 'paying_agencies' | 'agencies' | 'agents' | 'live_listings', number>>;
}

export interface CellsProps {
    cells: CellRow[];
    totals: { mrr_cents: number; paying_agencies: number; agencies: number; agents: number; live_listings: number };
    switches: { router: boolean; global_index: boolean; agency_lock: string; shared_key: boolean };
}

const RELEASE_LABEL: Record<string, string> = {
    deploying: 'Deploying',
    watching: 'Being watched',
    live: 'Live',
    rolled_back: 'Rolled back',
    failed: 'Failed',
};
const RELEASE_TONE: Record<string, string> = {
    live: 'text-tone-green-fg',
    rolled_back: 'text-red-700',
    failed: 'text-red-700',
    watching: 'text-amber-800',
};

const money = (cents: number) => new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD', maximumFractionDigits: 0 }).format(cents / 100);
const count = (n: number) => new Intl.NumberFormat('en-AU').format(n);

function Switch({ label, on, detail }: { label: string; on: boolean; detail: string }) {
    return (
        <li className="flex items-start justify-between gap-4 py-2">
            <div>
                <p className="font-medium">{label}</p>
                <p className="text-brand-muted text-sm">{detail}</p>
            </div>
            <span className={`rounded-full px-3 py-1 text-sm font-medium ${on ? 'bg-brand-green/10 text-brand-green' : 'bg-gray-100 text-gray-700'}`}>
                {on ? 'On' : 'Off'}
            </span>
        </li>
    );
}

export default function AdminCells({ cells, totals, switches }: CellsProps) {
    return (
        <BackOfficeShell area="admin" title="Cells">
            <PageHeader
                title="Cells"
                description="Each cell is a complete copy of the platform serving a share of agencies. Figures are from each cell's last daily count."
            />

            <SectionCard title="Whole platform">
                <dl className="grid grid-cols-2 gap-4 sm:grid-cols-5">
                    {[
                        ['Monthly subscriptions', money(totals.mrr_cents)],
                        ['Paying agencies', count(totals.paying_agencies)],
                        ['Agencies', count(totals.agencies)],
                        ['Agents', count(totals.agents)],
                        ['Live listings', count(totals.live_listings)],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-brand-muted text-sm">{label}</dt>
                            <dd className="text-xl font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>
            </SectionCard>

            <SectionCard title="Cells">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Every cell and what it serves</caption>
                        <thead>
                            <tr className="border-brand-line border-b">
                                <th scope="col" className="py-2 pr-4">
                                    Cell
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Status
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Release wave
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Release
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Agencies
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    People
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Site addresses
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Listings in search
                                </th>
                                <th scope="col" className="py-2 pr-4">
                                    Monthly subscriptions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {cells.map((cell) => (
                                <tr key={cell.id} className="border-brand-line border-b last:border-0">
                                    <th scope="row" className="py-2 pr-4 font-medium">
                                        {cell.name}
                                        {cell.this_cell && <span className="text-brand-muted"> (this one)</span>}
                                        {!cell.reachable && <span className="block text-sm font-normal text-red-700">No private address set</span>}
                                    </th>
                                    <td className="py-2 pr-4 capitalize">{cell.status}</td>
                                    <td className="py-2 pr-4">{cell.wave}</td>
                                    <td className="py-2 pr-4">
                                        {cell.release ? (
                                            <>
                                                <code className="text-xs">{cell.release.tag}</code>{' '}
                                                <span className={RELEASE_TONE[cell.release.status] ?? ''}>
                                                    {RELEASE_LABEL[cell.release.status] ?? cell.release.status}
                                                </span>
                                                {cell.release.note && <span className="text-brand-muted block text-xs">{cell.release.note}</span>}
                                            </>
                                        ) : (
                                            <span className="text-brand-muted">Not recorded yet</span>
                                        )}
                                    </td>
                                    <td className="py-2 pr-4">{count(cell.agencies)}</td>
                                    <td className="py-2 pr-4">{count(cell.people)}</td>
                                    <td className="py-2 pr-4">{count(cell.site_addresses)}</td>
                                    <td className="py-2 pr-4">{count(cell.listings_indexed)}</td>
                                    <td className="py-2 pr-4">
                                        {cell.figures.mrr_cents !== undefined ? money(cell.figures.mrr_cents) : 'Not counted yet'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <SectionCard title="Settings for several cells">
                <ul className="divide-brand-line divide-y">
                    <Switch label="Router" on={switches.router} detail="Sends visits, sign-ins and webhooks to the right cell (CELL_ROUTER)." />
                    <Switch
                        label="Platform-wide search"
                        on={switches.global_index}
                        detail="The main site searches every cell's listings (CELL_GLOBAL_INDEX)."
                    />
                    <Switch
                        label="HQ settings to every cell"
                        on={switches.shared_key}
                        detail="Pricing, plans, HQ packages and settings sent hourly (CELL_SHARED_KEY)."
                    />
                    <Switch
                        label={`Database lock per agency (${switches.agency_lock})`}
                        on={switches.agency_lock === 'on'}
                        detail="A second guard on agency data (AGENCY_DB_LOCK: off, observe or on)."
                    />
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
