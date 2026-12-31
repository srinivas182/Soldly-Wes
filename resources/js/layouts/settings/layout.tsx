import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

const tabs = [
    { title: 'Profile', url: '/settings/profile' },
    { title: 'Password', url: '/settings/password' },
    { title: 'Two-step login', url: '/settings/two-factor' },
    { title: 'Security', url: '/settings/security' }, // Sprint 62.2: devices, sign out everywhere
    { title: 'Phone notifications', url: '/settings/notifications' },
];

/**
 * Your own settings (Sprint 20.1). They open inside the area you came from (admin, agency, agent,
 * seller, buyer or designer), with that area's menu, so there is always a way back.
 */
export default function SettingsLayout({ title, children }: { title: string; children: ReactNode }) {
    const page = usePage<SharedData>();
    const area = (page.props.settingsArea ?? 'buyer') as AreaKey;
    const path = page.url.split('?')[0];

    return (
        <BackOfficeShell area={area} title={title}>
            <PageHeader title="Settings" description="Your name, email, password and sign-in." />
            <nav aria-label="Settings" className="border-brand-line no-scrollbar mb-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
                {tabs.map((tab) => {
                    const current = path === tab.url;
                    return (
                        <Link
                            key={tab.url}
                            href={tab.url}
                            aria-current={current ? 'page' : undefined}
                            className={cn(
                                '-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 px-3 text-sm font-medium',
                                current ? 'border-brand-green text-brand-ink' : 'text-brand-muted hover:text-brand-ink border-transparent',
                            )}
                        >
                            {tab.title}
                        </Link>
                    );
                })}
            </nav>
            <section className="border-brand-line max-w-2xl space-y-10 rounded-2xl border bg-white p-5 sm:p-6">{children}</section>
        </BackOfficeShell>
    );
}
