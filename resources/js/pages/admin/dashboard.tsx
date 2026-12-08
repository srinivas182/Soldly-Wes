import { Head } from '@inertiajs/react';

import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Platform overview', href: '/admin' }];

interface AdminDashboardProps {
    stats: { agencies: number; users: number };
}

/** Placeholder until the super admin back office (mockup 07) is built. */
export default function AdminDashboard({ stats }: AdminDashboardProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Platform overview" />
            <div className="grid gap-4 p-4 sm:grid-cols-2">
                <div className="rounded-xl border p-5">
                    <p className="text-muted-foreground text-sm">Agencies</p>
                    <p className="text-3xl font-bold">{stats.agencies}</p>
                </div>
                <div className="rounded-xl border p-5">
                    <p className="text-muted-foreground text-sm">Accounts</p>
                    <p className="text-3xl font-bold">{stats.users}</p>
                </div>
            </div>
        </AppLayout>
    );
}
