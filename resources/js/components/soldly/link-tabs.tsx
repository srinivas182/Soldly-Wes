import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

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
