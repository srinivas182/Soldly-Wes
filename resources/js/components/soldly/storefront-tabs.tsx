import { Link } from '@inertiajs/react';

const tabs = [
    { label: 'Storefront', href: '/agency/storefront' },
    { label: 'Pages and menus', href: '/agency/website-builder' },
    { label: 'Domain', href: '/agency/storefront/domain' },
    { label: 'Your website', href: '/agency/website' },
    { label: 'Agent websites', href: '/agency/agent-websites' }, // Sprint 33.2
];

/**
 * The agency's storefront: its look, its pages and menus (website builder, Sprint 19.5), its own
 * domain (Sprint 12.4), and the widget and WordPress plugin for its own website (Sprint 13.4).
 */
export function StorefrontTabs({ current }: { current: 'Storefront' | 'Pages and menus' | 'Domain' | 'Your website' | 'Agent websites' }) {
    return (
        <nav aria-label="Storefront" className="border-brand-line no-scrollbar mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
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
