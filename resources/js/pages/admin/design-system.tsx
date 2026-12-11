import { Calendar, DollarSign, Sparkles, TriangleAlert } from 'lucide-react';

import { ActionItem } from '@/components/soldly/action-item';
import { EmptyState } from '@/components/soldly/empty-state';
import { InitialsAvatar } from '@/components/soldly/initials-avatar';
import { KpiTile } from '@/components/soldly/kpi-tile';
import { Logo } from '@/components/soldly/logo';
import { PageHeader } from '@/components/soldly/page-header';
import { ProgressBar } from '@/components/soldly/progress-bar';
import { SectionCard } from '@/components/soldly/section-card';
import { listingStatusTone, portalStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';

const colours = [
    ['Ink', 'bg-brand-ink', '#10241F'],
    ['Green', 'bg-brand-green', '#1F5C4A'],
    ['Orange', 'bg-brand-orange', '#C2410C'],
    ['Cream', 'bg-brand-cream', '#F6F4EF'],
    ['Mint', 'bg-brand-mint', '#E3EEE8'],
];

/** Living reference of the SoldSolo components, for the team and for Wes. */
export default function DesignSystem() {
    return (
        <BackOfficeShell area="admin" title="Design system">
            <PageHeader title="Design system" description="The building blocks every SoldSolo screen is made from." />

            <div className="grid gap-5 xl:grid-cols-2">
                <SectionCard title="Brand">
                    <div className="mb-4">
                        <Logo />
                    </div>
                    <div className="grid grid-cols-5 gap-3">
                        {colours.map(([name, className, hex]) => (
                            <div key={name}>
                                <div className={`${className} border-brand-line h-14 rounded-lg border`} />
                                <p className="mt-1 text-xs font-semibold">{name}</p>
                                <p className="text-brand-muted text-xs">{hex}</p>
                            </div>
                        ))}
                    </div>
                </SectionCard>

                <SectionCard title="Buttons">
                    <div className="flex flex-wrap gap-3">
                        <Button>Primary</Button>
                        <Button className="bg-brand-orange hover:bg-brand-orange/90">Call to action</Button>
                        <Button variant="outline">Secondary</Button>
                        <Button variant="ghost">Quiet</Button>
                        <Button variant="destructive">Delete</Button>
                    </div>
                </SectionCard>

                <SectionCard title="Listing statuses">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(listingStatusTone).map(([status, tone]) => (
                            <StatusBadge key={status} tone={tone}>
                                {status.replace('_', ' ')}
                            </StatusBadge>
                        ))}
                    </div>
                </SectionCard>

                <SectionCard title="Portal statuses">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(portalStatusTone).map(([status, tone]) => (
                            <StatusBadge key={status} tone={tone}>
                                {status.replace('_', ' ')}
                            </StatusBadge>
                        ))}
                    </div>
                </SectionCard>

                <SectionCard title="KPI tiles">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <KpiTile label="Active listings" value={38} note="+6 this month" trend="up" />
                        <KpiTile label="Offers in progress" value={9} note="3 need a reply today" />
                    </div>
                </SectionCard>

                <SectionCard title="Progress and people">
                    <p className="mb-2 text-sm font-semibold">Setup 5 of 6 complete</p>
                    <ProgressBar value={83} label="Setup progress" />
                    <div className="mt-4 flex items-center gap-3">
                        <InitialsAvatar name="Jess Morgan" />
                        <InitialsAvatar name="Sam Reid" />
                        <InitialsAvatar name="Aisha Patel" />
                    </div>
                </SectionCard>

                <SectionCard title="Action list">
                    <ul>
                        <ActionItem
                            icon={DollarSign}
                            tone="blue"
                            title={
                                <>
                                    <b>Offer received:</b> $1,212,000 on 7 Elm Court
                                </>
                            }
                            description="Finance approved · expires in 26 hours"
                            action={
                                <Button size="sm" variant="outline">
                                    Review
                                </Button>
                            }
                        />
                        <ActionItem
                            icon={TriangleAlert}
                            tone="red"
                            title={
                                <>
                                    <b>Portal error:</b> 3/22 Bay Road rejected by Domain
                                </>
                            }
                            description="Floor plan is a PDF. Domain needs JPG or PNG."
                        />
                        <ActionItem
                            icon={Calendar}
                            title={
                                <>
                                    <b>Open home</b> Saturday 10:00
                                </>
                            }
                            description="11 bookings"
                        />
                    </ul>
                </SectionCard>

                <SectionCard title="Empty state">
                    <EmptyState icon={Sparkles} title="Nothing here yet" action={<Button size="sm">Get started</Button>}>
                        Short, friendly guidance on what to do next.
                    </EmptyState>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
