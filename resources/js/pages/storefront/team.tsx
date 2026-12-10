import { type TeamMember, TeamGrid } from '@/components/soldly/team-grid';
import StorefrontLayout from '@/layouts/storefront-layout';

export default function Team({ team }: { team: TeamMember[] }) {
    return (
        <StorefrontLayout title="Our team">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Our team</h1>
                <p className="text-brand-muted mt-3 text-lg">Here to help with any step of your sale, whenever you want it.</p>
                <TeamGrid team={team} reportable />
            </section>
        </StorefrontLayout>
    );
}
