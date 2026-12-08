import {
    BarChart3,
    Bell,
    Briefcase,
    Building2,
    Calendar,
    CheckSquare,
    CreditCard,
    FileText,
    Globe,
    Heart,
    Home,
    Inbox,
    KanbanSquare,
    Layers,
    LayoutGrid,
    type LucideIcon,
    MessageSquare,
    Palette,
    Receipt,
    Search,
    Send,
    Settings,
    Shield,
    Sparkles,
    Tag,
    Tags,
    Ticket,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';

export type AreaKey = 'admin' | 'agency' | 'agent' | 'seller' | 'buyer';

export interface ShellNavItem {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Built in a later sprint: shown with a "Soon" label and not clickable. */
    soon?: boolean;
}

export interface ShellNavGroup {
    title?: string;
    items: ShellNavItem[];
}

export const areaBadge: Record<AreaKey, string | null> = {
    admin: 'Admin',
    agency: 'Agency',
    agent: 'Agent',
    seller: null,
    buyer: null,
};

export const navigation: Record<AreaKey, ShellNavGroup[]> = {
    seller: [
        {
            items: [
                { title: 'My sale', href: '/seller', icon: LayoutGrid },
                { title: 'Listing Studio', href: '/seller/studio', icon: Sparkles, soon: true },
                { title: 'Enquiries', href: '/seller/enquiries', icon: MessageSquare, soon: true },
                { title: 'Inspections', href: '/seller/inspections', icon: Calendar, soon: true },
                { title: 'Offers', href: '/seller/offers', icon: Tag, soon: true },
                { title: 'Documents', href: '/seller/documents', icon: FileText, soon: true },
                { title: 'Compliance', href: '/seller/compliance', icon: Shield, soon: true },
            ],
        },
        {
            title: 'Help',
            items: [
                { title: 'Receipts', href: '/seller/receipts', icon: Receipt },
                { title: 'Get help from an agent', href: '/seller/help', icon: Users, soon: true },
                { title: 'Settings', href: '/settings/profile', icon: Settings },
            ],
        },
    ],
    buyer: [
        {
            items: [
                { title: 'My home search', href: '/buyer', icon: LayoutGrid },
                { title: 'Search homes', href: '/buyer/search', icon: Search, soon: true },
                { title: 'Saved homes', href: '/buyer/saved', icon: Heart, soon: true },
                { title: 'Alerts', href: '/buyer/alerts', icon: Bell, soon: true },
                { title: 'Inspections', href: '/buyer/inspections', icon: Calendar, soon: true },
                { title: 'My offers', href: '/buyer/offers', icon: Tag, soon: true },
            ],
        },
        {
            title: 'Get ready',
            items: [
                { title: 'Verification', href: '/buyer/verification', icon: Shield, soon: true },
                { title: 'Settings', href: '/settings/profile', icon: Settings },
            ],
        },
    ],
    agent: [
        {
            items: [
                { title: 'My day', href: '/agent', icon: LayoutGrid },
                { title: 'Inbox', href: '/agent/inbox', icon: Inbox, soon: true },
                { title: 'My pipeline', href: '/agent/pipeline', icon: KanbanSquare, soon: true },
                { title: 'My listings', href: '/agent/listings', icon: Home, soon: true },
                { title: 'Job requests', href: '/agent/jobs', icon: Briefcase, soon: true },
                { title: 'Calendar', href: '/agent/calendar', icon: Calendar, soon: true },
            ],
        },
        {
            title: 'Me',
            items: [
                { title: 'Scorecard', href: '/agent/scorecard', icon: BarChart3, soon: true },
                { title: 'Settings', href: '/settings/profile', icon: Settings },
            ],
        },
    ],
    agency: [
        {
            items: [
                { title: 'Dashboard', href: '/agency', icon: LayoutGrid },
                { title: 'Approvals', href: '/agency/approvals', icon: CheckSquare },
                { title: 'Listings', href: '/agency/listings', icon: Home, soon: true },
                { title: 'Enquiries', href: '/agency/enquiries', icon: MessageSquare, soon: true },
                { title: 'Private sellers', href: '/agency/sellers', icon: Users, soon: true },
                { title: 'Jobs & tasks', href: '/agency/jobs', icon: Briefcase, soon: true },
                { title: 'Pipeline', href: '/agency/pipeline', icon: KanbanSquare, soon: true },
            ],
        },
        {
            title: 'Marketing',
            items: [
                { title: 'Storefront', href: '/agency/storefront', icon: Globe },
                { title: 'Packages & pricing', href: '/agency/packages', icon: Tag },
                { title: 'Templates & brand kit', href: '/agency/templates', icon: Layers, soon: true },
                { title: 'Portals & feeds', href: '/agency/portals', icon: Send, soon: true },
            ],
        },
        {
            title: 'Business',
            items: [
                { title: 'Team', href: '/agency/team', icon: Users },
                { title: 'Reports', href: '/agency/reports', icon: BarChart3, soon: true },
                { title: 'Payments', href: '/agency/payments', icon: Wallet },
                { title: 'Billing', href: '/agency/billing', icon: CreditCard },
                { title: 'Settings', href: '/settings/profile', icon: Settings },
            ],
        },
    ],
    admin: [
        {
            items: [
                { title: 'Overview', href: '/admin', icon: LayoutGrid },
                { title: 'Approvals', href: '/admin/approvals', icon: CheckSquare },
                { title: 'Listings', href: '/admin/listings', icon: Home, soon: true },
                { title: 'Agencies', href: '/admin/agencies', icon: Building2 },
                { title: 'Portal feeds & API', href: '/admin/portals', icon: Send, soon: true },
                { title: 'Trust & safety', href: '/admin/trust', icon: Shield, soon: true },
            ],
        },
        {
            title: 'Business',
            items: [
                { title: 'Enquiries', href: '/admin/enquiries', icon: Inbox },
                { title: 'Public site funnel', href: '/admin/funnel', icon: TrendingUp },
                { title: 'Plans & pricing', href: '/admin/pricing', icon: Tags },
                { title: 'Promo codes', href: '/admin/promo-codes', icon: Ticket },
                { title: 'Billing', href: '/admin/billing', icon: CreditCard },
                { title: 'Analytics', href: '/admin/analytics', icon: BarChart3, soon: true },
                { title: 'Soldly storefront', href: '/admin/storefront', icon: Globe },
                { title: 'Design system', href: '/admin/design-system', icon: Palette },
                { title: 'Settings', href: '/settings/profile', icon: Settings },
            ],
        },
    ],
};

/** True when the nav item is the current page (exact match for area homes). */
export function isCurrent(href: string, path: string): boolean {
    const clean = path.split('?')[0].replace(/\/$/, '') || '/';

    return clean === href || (href.split('/').length > 2 && clean.startsWith(`${href}/`));
}
