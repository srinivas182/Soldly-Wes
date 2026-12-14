import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Member {
    id: number;
    name: string;
    role: string | null;
    lessons: number;
    lessons_total: number;
    courses: number;
    courses_total: number;
    quiz: number | null;
    practice: number;
    practice_score: number | null;
    last: string | null;
}

/** Team progress for principals (Sprint 41.4). */
export default function AcademyTeam({ members, canAddCourses }: { members: Member[]; canAddCourses: boolean }) {
    return (
        <BackOfficeShell area="agency" title="Team progress">
            <p className="mb-2 text-sm">
                <Link href="/agency/academy" className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Team progress"
                description="What each person in your team has finished in the Academy, their quiz scores and their practice with AI."
                actions={
                    canAddCourses && (
                        <Link
                            href="/agency/academy/manage"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Your agency's courses
                        </Link>
                    )
                }
            />
            <div className="border-brand-line overflow-x-auto rounded-2xl border bg-white">
                <table className="w-full text-left text-sm">
                    <thead className="text-brand-muted">
                        <tr>
                            <th className="px-3 py-2">Person</th>
                            <th className="px-3 py-2 text-right">Lessons</th>
                            <th className="px-3 py-2 text-right">Courses</th>
                            <th className="px-3 py-2 text-right">Quiz average</th>
                            <th className="px-3 py-2 text-right">Practice sessions</th>
                            <th className="px-3 py-2 text-right">Practice average</th>
                            <th className="px-3 py-2">Last learnt</th>
                        </tr>
                    </thead>
                    <tbody>
                        {members.map((m) => (
                            <tr key={m.id} className="border-brand-line border-t">
                                <td className="px-3 py-2">
                                    {m.name}
                                    {m.role && <span className="text-brand-muted block text-xs capitalize">{m.role}</span>}
                                </td>
                                <td className="px-3 py-2 text-right">
                                    {m.lessons} of {m.lessons_total}
                                </td>
                                <td className="px-3 py-2 text-right">
                                    {m.courses} of {m.courses_total}
                                </td>
                                <td className="px-3 py-2 text-right">{m.quiz === null ? '–' : `${m.quiz}%`}</td>
                                <td className="px-3 py-2 text-right">{m.practice}</td>
                                <td className="px-3 py-2 text-right">{m.practice_score === null ? '–' : `${m.practice_score}/100`}</td>
                                <td className="px-3 py-2">{m.last ?? 'Not started'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </BackOfficeShell>
    );
}
