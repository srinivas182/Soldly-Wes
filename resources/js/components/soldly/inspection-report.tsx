export interface InspectionReportData {
    address: string;
    weeks: { week: string; enquiries: number; inspections: number; attendees: number; feedback: number; offers?: number }[];
    totals: { enquiries: number; inspections: number; attendees: number; repeat: number };
    opinions: Record<string, number>;
    prices: Record<string, number>;
    comments: string[];
    offers?: { count: number; open: number; highest: string | null; status: string };
}

/** Buyer interest week by week, and what buyers said. */
export function InspectionReportView({ report }: { report: InspectionReportData }) {
    const tiles: [string, number][] = [
        ['Enquiries', report.totals.enquiries],
        ['Inspections held', report.totals.inspections],
        ['People through', report.totals.attendees],
        ['Came back again', report.totals.repeat],
    ];

    return (
        <div className="grid gap-5">
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                {tiles.map(([label, value]) => (
                    <div key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                        <dt className="text-brand-muted text-sm">{label}</dt>
                        <dd className="text-2xl font-bold">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="border-brand-line overflow-x-auto rounded-2xl border bg-white p-4">
                <table className="w-full text-left text-sm">
                    <caption className="mb-2 text-left font-semibold">Week by week</caption>
                    <thead>
                        <tr className="text-brand-muted">
                            <th className="py-1 font-medium">Week</th>
                            <th className="py-1 font-medium">Enquiries</th>
                            <th className="py-1 font-medium">Inspections</th>
                            <th className="py-1 font-medium">People</th>
                            <th className="py-1 font-medium">Feedback</th>
                            {report.offers && <th className="py-1 font-medium">Offers</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {report.weeks.map((w) => (
                            <tr key={w.week} className="border-brand-line border-t">
                                <td className="py-1.5">{w.week}</td>
                                <td className="py-1.5">{w.enquiries}</td>
                                <td className="py-1.5">{w.inspections}</td>
                                <td className="py-1.5">{w.attendees}</td>
                                <td className="py-1.5">{w.feedback}</td>
                                {report.offers && <td className="py-1.5">{w.offers ?? 0}</td>}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {report.offers && (
                <div className="border-brand-line rounded-2xl border bg-white p-4 text-sm" aria-label="Offers">
                    <h3 className="font-semibold">Offers</h3>
                    <p className="mt-1">
                        {report.offers.count === 1 ? '1 offer' : `${report.offers.count} offers`} received, {report.offers.open} still open.
                        {report.offers.highest && ` Highest: ${report.offers.highest}.`}
                    </p>
                    <p className="text-brand-muted mt-1">{report.offers.status}</p>
                </div>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                {[
                    ['What buyers thought', report.opinions],
                    ['What buyers said about the price', report.prices],
                ].map(([title, counts]) => (
                    <div key={title as string} className="border-brand-line rounded-2xl border bg-white p-4">
                        <h3 className="font-semibold">{title as string}</h3>
                        <ul className="mt-2 text-sm">
                            {Object.entries(counts as Record<string, number>).map(([label, n]) => (
                                <li key={label} className="flex justify-between py-0.5">
                                    <span>{label}</span>
                                    <span className="font-semibold">{n}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
            {report.comments.length > 0 && (
                <div className="border-brand-line rounded-2xl border bg-white p-4">
                    <h3 className="font-semibold">Comments</h3>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                        {report.comments.map((c, i) => (
                            <li key={i}>{c}</li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
