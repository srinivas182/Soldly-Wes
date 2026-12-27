import { Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

/**
 * A row of pages that belong together, as tabs (Sprint 58.1). Sprint 61.1 (QA v13): the same underline tabs as
 * Brand and marketing and Pipeline and listings everywhere, scrolling sideways on a phone. `end` holds a link that
 * leaves the section (like Switch to SoldSolo), set apart from the tabs.
 */
export function LinkTabs({
    label,
    tabs,
    current,
    end,
}: {
    label: string;
    tabs: { label: string; href: string }[];
    current: string;
    end?: ReactNode;
}) {
    return (
        <div className="border-brand-line mb-5 flex items-end justify-between gap-3 border-b">
            <nav aria-label={label} className="no-scrollbar -mb-px flex min-w-0 gap-1 overflow-x-auto overflow-y-hidden">
                {tabs.map((t) => (
                    <Link
                        key={t.href}
                        href={t.href}
                        aria-current={t.label === current ? 'page' : undefined}
                        className={cn(
                            'shrink-0 border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap',
                            t.label === current ? 'border-brand-green' : 'text-brand-muted hover:text-brand-ink border-transparent',
                        )}
                    >
                        {t.label}
                    </Link>
                ))}
            </nav>
            {end && <div className="shrink-0 pb-2">{end}</div>}
        </div>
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
        { label: 'socialrealestate.ai', href: '/agency/connect-socialrealestate' }, // Sprint 63.2
        { label: 'Portals', href: '/agency/portals' },
        { label: 'Portal health', href: '/agency/portal-health' },
        { label: 'Feeds', href: '/agency/feeds' },
        ...(off.includes('crm') ? [] : [{ label: 'Your CRM', href: '/agency/crm' }]),
        ...(off.includes('api') ? [] : [{ label: 'Partners and API', href: '/agency/api' }]),
    ];
    // Sprint 61.1 (QA v13): moving from another system is a separate job, so it sits apart from the tabs.
    if (current === 'Switch to SoldSolo') tabs.push({ label: 'Switch to SoldSolo', href: '/agency/import' });
    return (
        <LinkTabs
            label="Portals and integrations"
            tabs={tabs}
            current={current}
            end={
                current === 'Switch to SoldSolo' ? undefined : (
                    <Link href="/agency/import" className="text-brand-green inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        Switch to SoldSolo
                        <ArrowRight className="size-3.5" aria-hidden />
                    </Link>
                )
            }
        />
    );
}
