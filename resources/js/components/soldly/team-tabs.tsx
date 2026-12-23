import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

/** The Team area's pages as one row of tabs (Sprint 55.6), instead of loose buttons and links. */
export const TEAM_TABS: { label: string; href: string }[] = [
    { label: 'People', href: '/agency/team' },
    { label: 'Lead routing', href: '/agency/team/routing' },
    { label: 'Earnings and splits', href: '/agency/earnings' },
    { label: 'Text numbers', href: '/agency/agent-numbers' },
    { label: 'Network agents', href: '/agency/network' },
    { label: 'AI credits', href: '/agency/ai-credits' },
];

export function TeamTabs({ current }: { current: string }) {
    return (
        <nav aria-label="Team" className="border-brand-line mb-5 flex flex-wrap gap-2 border-b pb-3">
            {TEAM_TABS.map((t) => (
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
