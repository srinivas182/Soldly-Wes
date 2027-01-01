import {
    BarChart3,
    Bell,
    Bot,
    Briefcase,
    Building2,
    Calendar,
    CalendarClock,
    CheckSquare,
    Code,
    CreditCard,
    FileText,
    Gift,
    Globe,
    GraduationCap,
    HandCoins,
    Heart,
    Home,
    House,
    Inbox,
    KanbanSquare,
    Layers,
    LayoutGrid,
    LayoutTemplate,
    Lightbulb,
    ListChecks,
    Lock,
    MapPin,
    Megaphone,
    MessageCircle,
    Palette,
    PhoneCall,
    Plug,
    Receipt,
    Search,
    Send,
    Server,
    Settings,
    Share2,
    Shield,
    ShieldAlert,
    Smartphone,
    Sparkles,
    Tag,
    Tags,
    Ticket,
    TrendingUp,
    Truck,
    Users,
    Wallet,
    Wrench,
    Zap,
    type LucideIcon,
} from 'lucide-react';

export type AreaKey = 'admin' | 'agency' | 'agent' | 'seller' | 'buyer' | 'designer' | 'partner';

export interface ShellNavItem {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Built in a later sprint: shown with a "Soon" label and not clickable. */
    soon?: boolean;
    /** Only SoldSolo super admins see it (Sprint 20.3). */
    superAdminOnly?: boolean;
    /** Hidden when this agent tool is switched off (Sprint 33.9). */
    tool?: string;
    /** Agency roles that see this item (Sprint 48.12); everyone when left out. */
    roles?: string[];
    /** Other pages this item covers, such as its tabs at other addresses (retest 31 Dec 2026), so it stays highlighted there. */
    also?: string[];
    /** Hidden for a solo agent, who has no team (Sprint 69.2). */
    teamOnly?: boolean;
    /** Shown only while this platform feature is on (Sprint 72.1). */
    feature?: string;
    /** Shows the number waiting from the shared `menuCounts` (Sprint 53.4). */
    count?: string;
}

export interface ShellNavGroup {
    title?: string;
    items: ShellNavItem[];
}

export const areaBadge: Record<AreaKey, string | null> = {
    admin: 'HQ',
    agency: 'Agency',
    agent: 'Agent',
    seller: null,
    buyer: null,
    designer: 'Designer',
    partner: 'Partner',
};

/** Every settings page, so Settings stays lit on all of them (retest 31 Dec 2026). */
const SETTINGS_PAGES = ['/settings/password', '/settings/two-factor', '/settings/appearance', '/settings/saved-card'];

export const navigation: Record<AreaKey, ShellNavGroup[]> = {
    seller: [
        {
            items: [
                { title: 'My sale', href: '/seller', icon: LayoutGrid },
                {
                    title: 'Listing Studio',
                    href: '/seller/studio',
                    icon: Sparkles,
                    // Akshay, 31 Dec: a listing open in the Studio lights the Studio (Sprint 71.8).
                    also: [
                        '/seller/listings/*/edit',
                        '/seller/listings/*/preview',
                        '/seller/listings/*/marketing',
                        '/seller/listings/*/package',
                        '/seller/listings/*/phone-line',
                    ],
                },
                { title: 'Inbox', href: '/seller/inbox', icon: Inbox, count: 'inbox' }, // buyers waiting (Sprint 70.10)
                { title: 'Inspections', href: '/seller/inspections', icon: Calendar },
                { title: 'Offers', href: '/seller/offers', icon: Tag, count: 'offers' },
                {
                    title: 'Legal and documents',
                    href: '/seller/documents',
                    icon: FileText,
                    also: ['/seller/listings/*/legal', '/seller/listings/*/contract'],
                },
                { title: 'Wanted by buyers', href: '/seller/briefs', icon: Users },
                { title: 'Property Card', href: '/seller/property-card', icon: House, feature: 'property_card' }, // Sprint 72.1
            ],
        },
        {
            title: 'Help',
            items: [
                { title: 'Receipts', href: '/seller/receipts', icon: Receipt },
                { title: 'Get help from an agent', href: '/get-help', icon: Users },
                { title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES },
            ],
        },
    ],
    buyer: [
        {
            items: [
                { title: 'My home search', href: '/buyer', icon: LayoutGrid },
                { title: 'Search homes', href: '/buyer/search', icon: Search },
                { title: 'Saved homes', href: '/buyer/saved', icon: Heart },
                { title: 'Alerts', href: '/buyer/alerts', icon: Bell },
                { title: 'Inspections', href: '/buyer/inspections', icon: Calendar },
                { title: 'My offers', href: '/buyer/offers', icon: Tag },
                { title: 'My buyer brief', href: '/buyer/briefs', icon: Megaphone },
            ],
        },
        {
            title: 'Get ready',
            items: [
                { title: 'Ready to buy', href: '/buyer/ready', icon: Shield },
                { title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES },
            ],
        },
    ],
    // Sprint 53.3 (owner test 1e): grouped menus that open and close; Academy and the other links that sat
    // under the menu are in "Help and learning". Every link keeps its address.
    agent: [
        {
            title: 'Today',
            items: [
                { title: 'My day', href: '/agent', icon: LayoutGrid },
                { title: 'New leads', href: '/agent/new-leads', icon: Zap, count: 'leads' }, // Sprint 50.4
                { title: 'Inbox', href: '/agent/inbox', icon: Inbox, count: 'inbox' },
                { title: 'Who to call', href: '/agent/call-list', icon: PhoneCall, tool: 'contacts' },
                { title: 'Bookings', href: '/agent/bookings', icon: CalendarClock, tool: 'booking', count: 'bookings' },
            ],
        },
        {
            title: 'Sales',
            items: [
                { title: 'My pipeline', href: '/agent/pipeline', icon: KanbanSquare, count: 'pipeline' },
                { title: 'My listings', href: '/agent/listings', icon: Home },
                { title: 'Contacts', href: '/agent/contacts', icon: Users, tool: 'contacts' },
                { title: 'Inspections', href: '/agent/inspections', icon: Calendar },
                { title: 'Offers', href: '/agent/offers', icon: Tag, count: 'offers' },
                { title: 'Appraisal requests', href: '/agent/appraisal-requests', icon: HandCoins, count: 'appraisals' },
                { title: 'Job requests', href: '/agent/jobs', icon: Briefcase },
            ],
        },
        {
            title: 'Marketing',
            items: [
                { title: 'Campaigns', href: '/agent/campaigns', icon: Send },
                { title: 'My website', href: '/agent/website', icon: Globe, tool: 'website' },
                { title: 'My brand', href: '/agent/brand', icon: Palette },
                { title: 'socialrealestate.ai', href: '/agent/connect-socialrealestate', icon: Share2 }, // Sprint 63.2
            ],
        },
        {
            title: 'Me',
            items: [
                { title: 'Scorecard', href: '/agent/scorecard', icon: BarChart3 },
                { title: 'My plan', href: '/agent/my-plan', icon: CreditCard }, // Sprint 51.5
                { title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES },
            ],
        },
        {
            title: 'Help and learning',
            items: [
                { title: 'Academy', href: '/agent/academy', icon: GraduationCap },
                { title: 'What’s new', href: '/agent/whats-new', icon: Sparkles, count: 'whatsNew' },
                { title: 'Share an idea or report a problem', href: '/agent/ideas', icon: Lightbulb },
                { title: 'Refer and earn', href: '/agent/partner', icon: Gift },
            ],
        },
    ],
    // Sprint 58.3 (owner, 23 Dec 2026): regrouped to the point. Today's work first, then selling, marketing,
    // the website, the team and the account. Portals, feeds, CRM and API are one item with tabs inside.
    agency: [
        {
            title: 'Today',
            items: [
                { title: 'Dashboard', href: '/agency', icon: LayoutGrid },
                { title: 'New leads', href: '/agency/new-leads', icon: Zap, count: 'leads' }, // Sprint 50.4
                { title: 'Inbox', href: '/agency/inbox', icon: Inbox, count: 'inbox' },
                {
                    title: 'Approvals',
                    href: '/agency/approvals',
                    icon: CheckSquare,
                    roles: ['principal', 'admin'],
                    count: 'approvals',
                    teamOnly: true,
                },
            ],
        },
        {
            title: 'Sales',
            items: [
                {
                    title: 'Pipeline and listings',
                    href: '/agency/pipeline',
                    icon: Home,
                    count: 'pipeline',
                    also: ['/agency/listings', '/agency/demand'],
                },
                { title: 'Contacts', href: '/agency/contacts', icon: Users, roles: ['principal', 'admin'] },
                { title: 'Inspections', href: '/agency/inspections', icon: Calendar },
                { title: 'Offers', href: '/agency/offers', icon: HandCoins, count: 'offers' },
            ],
        },
        {
            title: 'Marketing',
            items: [
                {
                    title: 'Brand and marketing',
                    href: '/agency/marketing',
                    icon: Layers,
                    roles: ['principal', 'admin'],
                    also: ['/agency/newsletters', '/agency/ads', '/agency/appraisal-qr'],
                },
                { title: 'Newsletters', href: '/agency/newsletters', icon: Layers, roles: ['assistant'] },
                {
                    title: 'Portals and integrations',
                    href: '/agency/portals',
                    icon: Send,
                    roles: ['principal', 'admin'],
                    also: [
                        '/agency/connect-socialrealestate',
                        '/agency/portal-health',
                        '/agency/feeds',
                        '/agency/crm',
                        '/agency/api',
                        '/agency/import',
                    ],
                },
            ],
        },
        {
            title: 'Website',
            items: [
                {
                    title: 'Website',
                    href: '/agency/storefront',
                    icon: Globe,
                    roles: ['principal', 'admin'],
                    also: ['/agency/website-builder', '/agency/website', '/agency/agent-websites'],
                },
                // Sprint 54.1 (QA, 22 Dec 2026): the website's AI assistant had no menu item.
                { title: 'Website assistant', href: '/agency/website-bot', icon: MessageCircle, roles: ['principal', 'admin'] },
                { title: 'Website changes', href: '/agency/website/requests', icon: Wrench, roles: ['principal', 'admin'] },
            ],
        },
        {
            title: 'Team',
            items: [
                {
                    title: 'Team',
                    href: '/agency/team',
                    icon: Users,
                    roles: ['principal', 'admin'],
                    teamOnly: true,
                    also: ['/agency/earnings', '/agency/agent-numbers', '/agency/network', '/agency/ai-credits'],
                },
                { title: 'Get Help', href: '/agency/help', icon: Briefcase, also: ['/agency/reviews'] },
                { title: 'Move to SoldSolo', href: '/agency/move', icon: Truck, roles: ['principal', 'admin'] },
            ],
        },
        {
            title: 'Account',
            items: [
                { title: 'Billing', href: '/agency/billing', icon: CreditCard, roles: ['principal'] },
                { title: 'Payments', href: '/agency/payments', icon: Wallet, roles: ['principal'] },
                { title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES },
            ],
        },
        {
            title: 'Help and learning',
            items: [
                { title: 'Academy', href: '/agency/academy', icon: GraduationCap },
                { title: 'What’s new', href: '/agency/whats-new', icon: Sparkles, count: 'whatsNew' },
                { title: 'Share an idea or report a problem', href: '/agency/ideas', icon: Lightbulb },
                { title: 'Refer and earn', href: '/agency/partner', icon: Gift },
            ],
        },
    ],
    designer: [
        {
            items: [{ title: 'My templates', href: '/designer', icon: Layers }],
        },
        {
            title: 'Me',
            items: [{ title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES }],
        },
    ],
    // Outside referral partners (Sprint 40.4).
    partner: [
        {
            items: [{ title: 'Refer and earn', href: '/partner', icon: Layers }],
        },
        {
            title: 'Me',
            items: [{ title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES }],
        },
    ],
    admin: [
        // Sprint 59.1 (owner, 23 Dec 2026): seven groups that open and close, each with a count of what is waiting.
        {
            title: 'Today',
            items: [
                { title: 'Command centre', href: '/admin', icon: LayoutGrid },
                { title: 'Work queue', href: '/admin/queue', icon: ListChecks, count: 'queue' },
            ],
        },
        {
            title: 'Customers',
            items: [
                { title: 'Agencies', href: '/admin/agencies', icon: Building2, count: 'licences' },
                { title: 'Enquiries and demos', href: '/admin/enquiries', icon: Inbox, count: 'enquiries' },
                { title: 'Moves to SoldSolo', href: '/admin/moves', icon: Truck },
                { title: 'Website requests', href: '/admin/website-requests', icon: Wrench, count: 'websiteRequests' },
            ],
        },
        {
            // Sprint 69.5 (owner, 29 Dec 2026): the home owners Soldly sells to directly, in one place. Each page shows a
            // count of what waits there; money and settings are for super admins.
            title: 'Private selling',
            items: [
                { title: 'Desk', href: '/admin/private-selling', icon: LayoutGrid },
                { title: 'Sellers', href: '/admin/private-selling/sellers', icon: Users },
                { title: 'Live listings', href: '/admin/private-selling/live', icon: Building2 }, // buyer leads per listing (Sprint 70.8)
                { title: 'Listings to check', href: '/admin/private-selling/listings', icon: Home, count: 'privateListings' },
                { title: 'Assisted sellers', href: '/admin/private-selling/assisted', icon: HandCoins, count: 'privateAssisted' },
                { title: 'Questions', href: '/admin/private-selling/questions', icon: MessageCircle, count: 'privateQuestions' },
                { title: 'Buyer follow-up', href: '/admin/private-selling/follow-up', icon: Bell, count: 'privateFollowUp' },
                { title: 'Get Help tasks', href: '/admin/marketplace', icon: Briefcase },
                { title: 'Portal publishing', href: '/admin/private-selling/portals', icon: Send, count: 'privatePortals' },
                { title: 'Orders and refunds', href: '/admin/private-selling/orders', icon: Receipt, superAdminOnly: true },
                { title: 'Packages and lead fee', href: '/admin/private-selling/settings', icon: Tags, superAdminOnly: true },
            ],
        },
        {
            title: 'Money',
            items: [
                {
                    title: 'Billing and payments',
                    href: '/admin/billing',
                    icon: CreditCard,
                    count: 'payments',
                    also: [
                        '/admin/payments-report',
                        '/admin/pay-later',
                        '/admin/sre-statement',
                        '/admin/partners',
                        '/admin/partner-statements',
                        '/admin/ads',
                    ],
                },
                { title: 'Revenue and growth', href: '/admin/revenue', icon: BarChart3, superAdminOnly: true },
                { title: 'Plans and pricing', href: '/admin/pricing', icon: Tags },
                { title: 'Promo codes', href: '/admin/promo-codes', icon: Ticket },
            ],
        },
        {
            title: 'Trust',
            items: [
                { title: 'Trust and safety', href: '/admin/trust', icon: Shield, count: 'trust' },
                { title: 'Privacy requests', href: '/admin/privacy', icon: Lock },
                { title: 'Security', href: '/admin/security', icon: ShieldAlert, superAdminOnly: true }, // Sprint 62.2
            ],
        },
        {
            title: 'Product',
            items: [
                { title: 'Agent tools', href: '/admin/agent-tools', icon: Sparkles },
                { title: 'Academy', href: '/admin/academy', icon: GraduationCap },
                { title: 'Rewards', href: '/admin/rewards', icon: Gift },
                { title: 'AI assistants', href: '/admin/ai-assistants', icon: Bot },
            ],
        },
        {
            title: 'Website and growth',
            items: [
                { title: 'Website builder', href: '/admin/website', icon: LayoutTemplate, superAdminOnly: true },
                { title: 'Site funnel', href: '/admin/funnel', icon: TrendingUp },
                { title: 'Portal directory', href: '/admin/portals', icon: Send },
                { title: 'Suburbs', href: '/admin/suburbs', icon: MapPin },
            ],
        },
        {
            title: 'Platform',
            items: [
                { title: 'Integrations', href: '/admin/integrations', icon: Plug },
                { title: 'Apps and developers', href: '/admin/developers', icon: Code, count: 'apps' },
                { title: 'Phone apps', href: '/admin/phone-apps', icon: Smartphone, superAdminOnly: true },
                { title: 'Cells', href: '/admin/cells', icon: Server, superAdminOnly: true },
                { title: 'Design and templates', href: '/admin/templates', icon: Palette, count: 'templates' },
                { title: 'Settings', href: '/settings/profile', icon: Settings, also: SETTINGS_PAGES },
            ],
        },
    ],
};

/** Areas whose menu groups open and close (Sprint 53.3). */
export const collapsibleAreas: AreaKey[] = ['agency', 'agent', 'admin'];

/** True when the nav item is the current page (exact match for area homes). */
export function isCurrent(href: string, path: string): boolean {
    const clean = path.split('?')[0].replace(/\/$/, '') || '/';
    if (href.includes('*')) {
        // Sprint 71.8: "*" stands for one part of the address, such as a listing's id.
        const pattern = href
            .split('*')
            .map((part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&'))
            .join('[^/]+');
        return new RegExp(`^${pattern}(/.*)?$`).test(clean);
    }

    return clean === href || (href.split('/').length > 2 && clean.startsWith(`${href}/`));
}

/** How closely an item matches the page: the length of its longest matching address, or 0 when none matches. */
export function matchLength(item: Pick<ShellNavItem, 'href' | 'also'>, path: string): number {
    return [item.href, ...(item.also ?? [])].reduce((best, href) => (isCurrent(href, path) ? Math.max(best, href.length) : best), 0);
}

/**
 * The one item to highlight (retest 31 Dec 2026): the closest match, so a tab at another address keeps its menu item
 * lit (Appraisal QR under Brand and marketing), and a page two items could claim lights only the nearer one
 * (Website changes, not Website, on /agency/website/requests).
 */
export function currentHref(items: Pick<ShellNavItem, 'href' | 'also'>[], path: string): string | null {
    let best: string | null = null;
    let length = 0;
    for (const item of items) {
        const l = matchLength(item, path);
        if (l > length) {
            best = item.href;
            length = l;
        }
    }

    return best;
}
