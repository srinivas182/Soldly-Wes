import { KpiTile } from '@/components/soldly/kpi-tile';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface AdminDashboardProps {
    stats: { agencies: number; users: number; new_enquiries: number };
}

/** Platform overview. Revenue, approvals and feed health (mockup 07) arrive in later sprints. */
export default function AdminDashboard({ stats }: AdminDashboardProps) {
    return (
        <BackOfficeShell area="admin" title="Platform overview">
            <PageHeader title="Platform overview" description="All agencies, all states." />
            <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <KpiTile label="Partner agencies" value={stats.agencies} />
                <KpiTile label="Accounts" value={stats.users} />
                <KpiTile label="New enquiries" value={stats.new_enquiries} />
            </div>
        </BackOfficeShell>
    );
}
