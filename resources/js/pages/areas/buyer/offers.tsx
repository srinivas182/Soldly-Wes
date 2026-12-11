import { FilePen, FileText, Tag } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface OfferRow {
    id: number;
    address: string;
    price: string | null;
    status: string;
    awaiting_you: boolean;
    made: string | null;
    url: string;
}

interface DocumentRow {
    id: number;
    address: string;
    sent: string | null;
    opened: boolean;
    url: string | null;
}

interface SigningRow {
    id: number;
    title: string;
    address: string;
    state: string;
    url: string | null;
}

/** Every offer the buyer has made, the documents sellers gave them and contracts to sign. */
export default function BuyerOffers({ offers, documents, signing }: { offers: OfferRow[]; documents: DocumentRow[]; signing: SigningRow[] }) {
    return (
        <BackOfficeShell area="buyer" title="My offers">
            <PageHeader title="My offers" description="Offers you have made, documents sellers gave you and contracts to sign." />

            <div className="grid gap-5">
                <SectionCard title="Offers">
                    {offers.length === 0 ? (
                        <EmptyState icon={Tag} title="No offers yet">
                            Offers you make on SoldSolo appear here, including ones you made before you had an account.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {offers.map((o) => (
                                <li key={o.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">{o.address}</p>
                                        <p className="text-brand-muted text-sm">
                                            {o.price ?? 'Price not set'}
                                            {o.made ? ` · made ${o.made}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <StatusBadge tone={o.awaiting_you ? 'orange' : 'gray'}>{o.awaiting_you ? 'Your turn' : o.status}</StatusBadge>
                                        <a href={o.url} className="text-brand-green min-h-11 content-center text-sm font-medium underline">
                                            Open<span className="sr-only"> your offer for {o.address}</span>
                                        </a>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Contracts to sign">
                    {signing.length === 0 ? (
                        <EmptyState icon={FilePen} title="Nothing to sign">
                            When a seller sends you a contract to sign, it appears here.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {signing.map((s) => (
                                <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">{s.title}</p>
                                        <p className="text-brand-muted text-sm">{s.address}</p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <StatusBadge
                                            tone={s.state === 'Signed' ? 'green' : s.state === 'Waiting for you to sign' ? 'orange' : 'gray'}
                                        >
                                            {s.state}
                                        </StatusBadge>
                                        {s.url && (
                                            <a href={s.url} className="text-brand-green min-h-11 content-center text-sm font-medium underline">
                                                Open<span className="sr-only"> {s.title}</span>
                                            </a>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Documents from sellers">
                    {documents.length === 0 ? (
                        <EmptyState icon={FileText} title="No documents yet">
                            Contracts and disclosure documents sellers give you appear here.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {documents.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">{d.address}</p>
                                        <p className="text-brand-muted text-sm">
                                            {d.sent ? `Sent ${d.sent}` : 'Sent'}
                                            {d.opened ? ' · opened' : ' · not opened yet'}
                                        </p>
                                    </div>
                                    {d.url ? (
                                        <a href={d.url} className="text-brand-green min-h-11 content-center text-sm font-medium underline">
                                            Open<span className="sr-only"> documents for {d.address}</span>
                                        </a>
                                    ) : (
                                        <span className="text-brand-muted text-sm">Link expired</span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
