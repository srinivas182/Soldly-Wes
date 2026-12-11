export interface ReportFigures {
    week: string;
    soldly_views: number;
    soldly_enquiries: number;
    portal_enquiries: number;
    portals: { portal: string; views: number }[];
    inspections: number;
    attendees: number;
    offers: number;
    buyers: number;
    suggestion: string;
    note?: string | null;
}

/** A week of a listing in numbers (seller and vendor reports). */
export function ReportFiguresList({ report, soldlyLabel = 'Views on SoldSolo' }: { report: ReportFigures; soldlyLabel?: string }) {
    const rows: [string, string][] = [
        [soldlyLabel, String(report.soldly_views)],
        ...report.portals.map((p): [string, string] => [`Views on ${p.portal}`, String(p.views)]),
        ['Enquiries', `${report.soldly_enquiries + report.portal_enquiries} (${report.portal_enquiries} from portals)`],
        ['Inspections', `${report.inspections}, with ${report.attendees} people through`],
        ['New offers', String(report.offers)],
        ['Buyers looking for a home like this', String(report.buyers)],
    ];

    return (
        <dl className="grid gap-1 text-sm">
            {rows.map(([k, v]) => (
                <div key={k} className="flex justify-between gap-3">
                    <dt className="text-brand-muted">{k}</dt>
                    <dd className="font-medium">{v}</dd>
                </div>
            ))}
        </dl>
    );
}
