import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface ScorecardProps {
    figures: {
        jobs: number;
        offered: number;
        accepted_rate: number | null;
        response: string | null;
        earned: string;
        cancelled: number;
        by_task: { task: string; jobs: number }[];
    };
    rating: number | null;
    reviews: number;
    tips: string[];
}

/** An agent's Get Help scorecard. */
export default function Scorecard({ figures, rating, reviews, tips }: ScorecardProps) {
    const stats = [
        { label: 'Jobs done', value: String(figures.jobs) },
        { label: 'Rating', value: rating === null ? 'No reviews yet' : `${rating} from ${reviews} ${reviews === 1 ? 'review' : 'reviews'}` },
        { label: 'Agency accepts', value: figures.accepted_rate === null ? 'None yet' : `${Math.round(figures.accepted_rate * 100)}% of requests` },
        { label: 'Usual answer time', value: figures.response ?? 'None yet' },
        { label: 'Earned for the agency', value: figures.earned },
        { label: 'Jobs cancelled', value: String(figures.cancelled) },
    ];

    return (
        <BackOfficeShell area="agent" title="Scorecard">
            <PageHeader title="Your Get Help scorecard" description="The last 12 months. These are the things that decide where your agency ranks." />
            <SectionCard title="Your numbers">
                <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    {stats.map((s) => (
                        <div key={s.label}>
                            <dt className="text-brand-muted text-sm">{s.label}</dt>
                            <dd className="text-lg font-semibold">{s.value}</dd>
                        </div>
                    ))}
                </dl>
            </SectionCard>
            <SectionCard title="What to improve">
                <ul className="list-disc pl-5 text-sm">
                    {tips.map((t) => (
                        <li key={t}>{t}</li>
                    ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
