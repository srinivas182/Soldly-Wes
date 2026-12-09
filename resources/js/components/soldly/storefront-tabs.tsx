import { Link } from '@inertiajs/react';

const tabs = [
    { label: 'Storefront', href: '/agency/storefront' },
    { label: 'Domain', href: '/agency/storefront/domain' },
    { label: 'Your website', href: '/agency/website' },
];

/** The agency's storefront: its look, its own domain (Sprint 12.4), and the widget and WordPress plugin for its own website (Sprint 13.4). */
export function StorefrontTabs({ current }: { current: 'Storefront' | 'Domain' | 'Your website' }) {
    return (
        <nav aria-label="Storefront" className="border-brand-line mb-5 flex gap-1 border-b">
            {tabs.map((t) => (
                <Link
                    key={t.href}
                    href={t.href}
                    aria-current={t.label === current ? 'page' : undefined}
                    className={`-mb-px border-b-2 px-4 py-2 text-sm font-medium ${t.label === current ? 'border-brand-green' : 'text-brand-muted border-transparent'}`}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
