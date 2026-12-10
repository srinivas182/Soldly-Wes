import { type Progress } from '@/components/soldly/project-stock';
import { SimplePage } from '@/components/soldly/simple-page';

/** A developer's projects (Sprint 18.4). */
export default function ProjectPartnerIndex({ projects }: { projects: { id: number; name: string; progress: Progress }[] }) {
    return (
        <SimplePage title="Your projects">
            <h1 className="text-3xl font-bold">Your projects</h1>
            <ul className="mt-4 grid gap-3">
                {projects.map((p) => (
                    <li key={p.id} className="border-brand-line rounded-xl border bg-white p-4">
                        <a href={`/project-partner/${p.id}`} className="font-semibold underline">
                            {p.name}
                        </a>
                        <p className="text-sm">
                            {p.progress.by_status.exchanged ?? 0} sold · {p.progress.by_status.reserved ?? 0} reserved ·{' '}
                            {p.progress.by_status.available ?? 0} available
                        </p>
                    </li>
                ))}
            </ul>
        </SimplePage>
    );
}
