import { Link } from '@inertiajs/react';

export const marketingTabs = [
    { label: 'Brand kit', href: '/agency/marketing/brand' },
    { label: 'Templates', href: '/agency/marketing/templates' },
    { label: 'Library', href: '/agency/marketing/library' },
    { label: 'Campaigns', href: '/agency/marketing/campaigns' },
    { label: 'Newsletters', href: '/agency/newsletters' }, // Sprint 33.5
    { label: 'Ads', href: '/agency/ads' }, // Sprint 33.8
    { label: 'Social accounts', href: '/agency/marketing/social' },
    { label: 'Appraisal QR', href: '/agency/appraisal-qr' }, // Sprint 45.1
];

/** "Brand and marketing" for the agency: one menu item, a tab for each part (Sprint 12). */
export function MarketingTabs({ current }: { current: string }) {
    return (
        <nav aria-label="Brand and marketing" className="border-brand-line no-scrollbar mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
            {marketingTabs.map((t) => (
                <Link
                    key={t.href}
                    href={t.href}
                    aria-current={t.label === current ? 'page' : undefined}
                    className={`-mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap ${t.label === current ? 'border-brand-green' : 'text-brand-muted border-transparent'}`}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
