import { Link } from '@inertiajs/react';

const tabs = [
    { label: 'Pipeline', href: '/agency/pipeline' },
    { label: 'Listings', href: '/agency/listings' },
    { label: 'Buyers', href: '/agency/demand' },
];

/** "Listings and pipeline" for the agency: one menu item, three tabs (Sprint 11.2). */
export function PipelineTabs({ current }: { current: 'Pipeline' | 'Listings' | 'Buyers' }) {
    return (
        <nav aria-label="Listings and pipeline" className="border-brand-line no-scrollbar mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
            {tabs.map((t) => (
                <Link
                    key={t.href}
                    href={t.href}
                    aria-current={t.label === current ? 'page' : undefined}
                    className={`-mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-medium ${t.label === current ? 'border-brand-green' : 'text-brand-muted border-transparent'}`}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
