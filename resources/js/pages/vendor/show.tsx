import { Head } from '@inertiajs/react';

import { type BrandData, BrandFontFaces, brandFontList, brandFontStyle } from '@/components/soldly/brand-fonts';
import { type ReportFigures, ReportFiguresList } from '@/components/soldly/report-figures';
import { type VendorTimes, VendorTimesCard } from '@/components/soldly/vendor-times';

interface VendorPageProps {
    token: string;
    listing: { address: string; status: string; price: string | null; days: number | null };
    agency: { name: string; logo: string | null; brand?: BrandData };
    agent: { name: string; email: string; phone: string | null } | null;
    reports: ReportFigures[];
    inspections: { next: string[]; people: number; interest: { hot: number; warm: number; cold: number }; feedback: string[] };
    offers: { count: number; url: string };
    documents: { id: number; title: string; added: string }[];
    /** Sprint 47.1: the seller's own times, when the agency allows it. */
    times?: VendorTimes;
    /** Sprint 47.4: names only when the agency allows; never email or phone. */
    buyers?: { name: string; visits: number }[] | null;
    reportUrl?: string;
}

function Card({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="border-brand-line rounded-2xl border bg-white p-5" aria-label={title}>
            <h2 className="text-lg font-semibold">{title}</h2>
            <div className="mt-2 grid gap-2">{children}</div>
        </section>
    );
}

/** The vendor's page: how the sale is going, all in one place, from a private link. */
export default function VendorPage({
    token,
    listing,
    agency,
    agent,
    reports,
    inspections,
    offers,
    documents,
    times,
    buyers = null,
    reportUrl,
}: VendorPageProps) {
    const latest = reports[0];

    return (
        <div className="bg-brand-cream min-h-screen" style={brandFontStyle(agency.brand)}>
            <Head title={`Your sale: ${listing.address}`} />
            {agency.brand && <BrandFontFaces fonts={brandFontList(agency.brand)} />}
            <header className="mx-auto flex max-w-2xl items-center gap-3 px-4 pt-6 sm:px-6">
                {agency.logo ? (
                    <img src={agency.logo} alt={agency.name} className="h-10 object-contain" />
                ) : (
                    <p className="font-bold">{agency.name}</p>
                )}
            </header>
            <main className="mx-auto grid max-w-2xl gap-4 px-4 py-6 sm:px-6">
                <div>
                    <p className="text-brand-muted text-sm">Your sale</p>
                    <h1 className="text-2xl font-bold">{listing.address}</h1>
                    <p className="text-sm">
                        {listing.status}
                        {listing.price ? ` · ${listing.price}` : ''}
                        {listing.days !== null ? ` · ${listing.days} days on the market` : ''}
                    </p>
                </div>
                <Card title={latest ? `Latest report: ${latest.week}` : 'Weekly reports'}>
                    {latest ? (
                        <>
                            {latest.note && <p className="whitespace-pre-line">{latest.note}</p>}
                            <ReportFiguresList report={latest} soldlyLabel={`Views on ${agency.name}'s website and SoldSolo`} />
                        </>
                    ) : (
                        <p className="text-sm">Your first report arrives on Monday.</p>
                    )}
                </Card>
                <Card title="Inspections">
                    <p className="text-sm">
                        {inspections.people} people have been through. Interest: {inspections.interest.hot} strong, {inspections.interest.warm} some,{' '}
                        {inspections.interest.cold} not interested.
                    </p>
                    {inspections.next.length > 0 && <p className="text-sm">Next: {inspections.next.join('; ')}</p>}
                    {buyers && buyers.length > 0 && (
                        <p className="text-sm">
                            Who came: {buyers.map((b) => (b.visits > 1 ? `${b.name} (${b.visits} visits)` : b.name)).join(', ')}
                        </p>
                    )}
                    {reportUrl && (
                        <a href={reportUrl} className="text-sm underline">
                            Download the buyer report (PDF)
                        </a>
                    )}
                    {inspections.feedback.length > 0 && (
                        <ul className="list-disc pl-5 text-sm">
                            {inspections.feedback.map((f, i) => (
                                <li key={i}>“{f}”</li>
                            ))}
                        </ul>
                    )}
                </Card>
                {times && <VendorTimesCard token={token} times={times} />}
                <Card title="Offers">
                    <p className="text-sm">
                        {offers.count === 0 ? 'No offers yet.' : `${offers.count} ${offers.count === 1 ? 'offer' : 'offers'} so far.`}
                    </p>
                    <a href={offers.url} className="text-sm underline">
                        See the offers
                    </a>
                </Card>
                {documents.length > 0 && (
                    <Card title="Documents">
                        <ul className="grid gap-1 text-sm">
                            {documents.map((d) => (
                                <li key={d.id}>
                                    <a href={`/vendor/${token}/documents/${d.id}`} className="underline">
                                        {d.title}
                                    </a>{' '}
                                    · {d.added}
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                {reports.length > 1 && (
                    <Card title="Earlier weeks">
                        <ul className="grid gap-4">
                            {reports.slice(1).map((r) => (
                                <li key={r.week}>
                                    <p className="font-medium">{r.week}</p>
                                    <ReportFiguresList report={r} soldlyLabel="Views on our website and SoldSolo" />
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                {agent && (
                    <Card title="Your agent">
                        <p className="font-semibold">{agent.name}</p>
                        {agent.phone && (
                            <a href={`tel:${agent.phone}`} className="underline">
                                {agent.phone}
                            </a>
                        )}
                        <a href={`mailto:${agent.email}`} className="underline">
                            {agent.email}
                        </a>
                    </Card>
                )}
                <p className="text-brand-muted text-xs">This page is private to you. Keep the link to yourself.</p>
            </main>
        </div>
    );
}
