import { FlashStatus } from '@/components/soldly/flash-status';
import { GoalsAndKpis, type Kpis } from '@/components/soldly/goals-kpis';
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
    kpis?: Kpis | null;
}

/** An agent's Get Help scorecard. */
export default function Scorecard({ figures, rating, reviews, tips, kpis }: ScorecardProps) {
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
            <PageHeader title="Scorecard" description="Your goals and results this month, and your Get Help numbers." />
            <FlashStatus />
            {kpis && <GoalsAndKpis kpis={kpis} />}
            <SectionCard title="Get Help: your numbers (12 months)">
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
