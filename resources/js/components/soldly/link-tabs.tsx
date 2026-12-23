import { Link, usePage } from '@inertiajs/react';

import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

/** A row of pages that belong together, as tabs (Sprint 58.1). The same look as the Team tabs. */
export function LinkTabs({ label, tabs, current }: { label: string; tabs: { label: string; href: string }[]; current: string }) {
    return (
        <nav aria-label={label} className="border-brand-line mb-5 flex flex-wrap gap-2 border-b pb-3">
            {tabs.map((t) => (
                <Link
                    key={t.href}
                    href={t.href}
                    aria-current={t.label === current ? 'page' : undefined}
                    className={cn(
                        'inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm font-semibold',
                        t.label === current ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line hover:bg-brand-mint bg-white',
                    )}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}

/** The Get Help pages (Sprint 58.1). */
export function helpTabs(canEdit: boolean) {
    return [
        { label: 'Prices', href: '/agency/help' },
        { label: 'Jobs', href: '/agency/help/jobs' },
        ...(canEdit
            ? [
                  { label: 'Reports', href: '/agency/help/reports' },
                  { label: 'Results and verified reviews', href: '/agency/reviews' },
                  { label: 'Full service requests', href: '/agency/help/full-service' },
              ]
            : []),
    ];
}

/** Portals and the other ways listings leave or arrive, as tabs (Sprint 58.3). Tabs the plan leaves out are hidden. */
export function IntegrationTabs({ current }: { current: string }) {
    const { auth } = usePage<SharedData>().props;
    const off: string[] = Array.isArray(auth?.toolsOff) ? auth.toolsOff : [];
    const tabs = [
        { label: 'Portals', href: '/agency/portals' },
        { label: 'Portal health', href: '/agency/portal-health' },
        { label: 'Feeds', href: '/agency/feeds' },
        ...(off.includes('crm') ? [] : [{ label: 'Your CRM', href: '/agency/crm' }]),
        ...(off.includes('api') ? [] : [{ label: 'Partners and API', href: '/agency/api' }]),
        { label: 'Switch to SoldSolo', href: '/agency/import' },
    ];
    return <LinkTabs label="Portals and integrations" tabs={tabs} current={current} />;
}
