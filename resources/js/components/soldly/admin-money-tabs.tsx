import { Link, usePage } from '@inertiajs/react';

import type { SharedData } from '@/types';

type Tab = { label: string; href: string; superAdminOnly?: boolean };

/**
 * Head office's money pages under one menu item, "Billing and payments" (tester report, 19 Dec 2026):
 * the payments report, pay at settlement, socialrealestate.ai, partner statements and ads used to be
 * reachable only from links inside other pages.
 */
export const ADMIN_MONEY_TABS: Tab[] = [
    { label: 'Billing', href: '/admin/billing' },
    { label: 'Payments report', href: '/admin/payments-report', superAdminOnly: true },
    { label: 'Pay at settlement', href: '/admin/pay-later', superAdminOnly: true },
    { label: 'socialrealestate.ai (SRE)', href: '/admin/sre-statement', superAdminOnly: true },
    { label: 'Referral partners', href: '/admin/partners' },
    { label: 'Partner statements', href: '/admin/partner-statements', superAdminOnly: true },
    { label: 'Ads and margin', href: '/admin/ads' },
];

export function AdminMoneyTabs({ current }: { current: string }) {
    const superAdmin = usePage<SharedData>().props.auth?.isSuperAdmin === true;
    const tabs = ADMIN_MONEY_TABS.filter((t) => !t.superAdminOnly || superAdmin);

    return (
        <nav aria-label="Billing and payments" className="border-brand-line no-scrollbar mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
            {tabs.map((t) => (
                <Link
                    key={t.href}
                    href={t.href}
                    aria-current={t.label === current ? 'page' : undefined}
                    className={`-mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap ${
                        t.label === current ? 'border-brand-green' : 'text-brand-muted border-transparent'
                    }`}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
