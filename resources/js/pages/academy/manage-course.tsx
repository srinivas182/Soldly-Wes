import { Link } from '@inertiajs/react';

import { CourseEditor, type EditorCourse, type EditorLesson } from '@/components/academy/course-editor';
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
}

/** An agency editing one of its own courses (Sprint 41.4). */
export default function AcademyManageCourse({ course, lessons, topics, levels, base, aiAvailable = false, reviewCount = 0 }: Props) {
    return (
        <BackOfficeShell area="agency" title={course.title}>
            <p className="mb-2 text-sm">
                <Link href={base} className="underline">
                    Your agency's courses
                </Link>
            </p>
            <PageHeader title={course.title} description="Only your agents see this course, once it's published." />
            <FlashStatus />
            <CourseEditor
                base={base}
                course={course}
                lessons={lessons}
                topics={topics}
                levels={levels}
                aiAvailable={aiAvailable}
                reviewCount={reviewCount}
            />
        </BackOfficeShell>
    );
}
