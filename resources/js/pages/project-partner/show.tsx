import { FlashStatus } from '@/components/soldly/flash-status';
import { LotTable, ProgressSummary, ReservationList, type LotRow, type Progress, type ReservationRow } from '@/components/soldly/project-stock';
import { SimplePage } from '@/components/soldly/simple-page';

/** The developer's view of one project (Sprint 18.4). */
export default function ProjectPartnerShow({
    project,
    progress,
    lots,
    reservations,
    documents,
}: {
    project: { id: number; name: string; network: string; status: string };
    progress: Progress;
    lots: LotRow[];
    reservations: ReservationRow[];
    documents: { id: number; title: string; url: string }[];
}) {
    return (
        <SimplePage title={project.name}>
            <h1 className="text-3xl font-bold">{project.name}</h1>
            <p className="text-brand-muted">Sold by {project.network}’s agents</p>
            <FlashStatus />
            <section className="mt-6" aria-labelledby="progress">
                <h2 id="progress" className="text-xl font-semibold">
                    Progress
                </h2>
                <div className="mt-2">
                    <ProgressSummary progress={progress} />
                </div>
            </section>
            <section className="mt-6" aria-labelledby="reservations">
                <h2 id="reservations" className="text-xl font-semibold">
                    Reservations
                </h2>
                <ReservationList reservations={reservations} base={`/project-partner/${project.id}/reservations`} />
            </section>
            <section className="mt-6" aria-labelledby="lots">
                <h2 id="lots" className="text-xl font-semibold">
                    Lots
                </h2>
                <LotTable lots={lots} />
            </section>
            {documents.length > 0 && (
                <section className="mt-6" aria-labelledby="documents">
                    <h2 id="documents" className="text-xl font-semibold">
                        Documents
                    </h2>
                    <ul className="mt-2">
                        {documents.map((d) => (
                            <li key={d.id}>
                                <a href={d.url} className="underline">
                                    {d.title}
                                </a>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </SimplePage>
    );
}
