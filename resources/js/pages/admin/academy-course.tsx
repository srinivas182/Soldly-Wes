import { Link } from '@inertiajs/react';

import { CourseEditor, type EditorCourse, type EditorLesson, type EditorVideos } from '@/components/academy/course-editor';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Props {
    course: EditorCourse;
    lessons: EditorLesson[];
    topics: Record<string, string>;
    levels: Record<string, string>;
    base: string;
    aiAvailable?: boolean;
    reviewCount?: number;
    videos?: EditorVideos;
    building?: { done: number; total: number } | null;
    scenarios?: { id: number; label: string; role: string; blurb: string }[];
}

/** HQ editing one common course (Sprint 41.1). */
export default function AdminAcademyCourse({
    course,
    lessons,
    topics,
    levels,
    base,
    aiAvailable = false,
    reviewCount = 0,
    videos,
    building = null,
    scenarios = [],
}: Props) {
    return (
        <BackOfficeShell area="admin" title={course.title}>
            <p className="mb-2 text-sm">
                <Link href={base} className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader title={course.title} description="Lessons, videos and quizzes. Agents see the course once it's published." />
            <FlashStatus />
            <CourseEditor
                base={base}
                course={course}
                lessons={lessons}
                topics={topics}
                levels={levels}
                aiAvailable={aiAvailable}
                reviewCount={reviewCount}
                videos={videos}
                building={building}
                scenarios={scenarios}
            />
        </BackOfficeShell>
    );
}
