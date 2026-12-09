import { type InspectionReportData, InspectionReportView } from '@/components/soldly/inspection-report';
import { SimplePage } from '@/components/soldly/simple-page';

/** The vendor's copy of the report, from the agent's email. */
export default function PublicReport({ report, generated }: { report: InspectionReportData; generated: string }) {
    return (
        <SimplePage title="Buyer interest">
            <h1 className="text-2xl font-bold">Buyer interest in {report.address}</h1>
            <p className="text-brand-muted mb-5">Up to {generated}</p>
            <InspectionReportView report={report} />
        </SimplePage>
    );
}
