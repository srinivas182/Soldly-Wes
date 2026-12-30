import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    isPlatformStaff: boolean;
    isSuperAdmin?: boolean;
    toolsOff?: string[];
    twoFactorEnabled: boolean;
}

export type AgencyRole = 'principal' | 'admin' | 'agent' | 'assistant';

export interface CurrentAgency {
    id: number;
    name: string;
    role: AgencyRole;
    /** A solo agent on a solo plan (Sprint 69.2). */
    solo?: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface StorefrontInfo {
    id: number;
    name: string;
    tagline: string | null;
    logo_url: string | null;
    primary_color: string;
    is_house: boolean;
    agency_name: string | null;
    accent_color?: string;
    /** The website's design (Sprint 51.4): listing pages use the same fonts, colours and shapes. */
    look?: string | null;
    licence?: string | null;
    contact?: { address?: string; phone?: string; email?: string; hours?: string };
    social_links?: Record<string, string>;
    has_team?: boolean;
    has_about?: boolean;
    has_results?: boolean;
    has_network_join?: boolean;
    has_network?: boolean;
    fonts?: { heading: string; body: string; heading_css: string; body_css: string } | null;
    secondary_color?: string | null;
    /** The agency's website bot, when it is on (Sprint 39.3). */
    bot?: { name: string } | null;
}

/** SoldSolo's own brand details, for the site footer (Sprint 19.2). */
export interface BrandInfo {
    name: string;
    tagline: string;
    abn: string | null;
    email: string | null;
    platformUrl: string;
    houseUrl: string;
    developersUrl: string;
    social: string[];
    /** Main-site pages built so far (Sprint 29.2): agents, sell, websites, pricing, join. */
    mainPages?: string[];
    /** "Find a Soldly agency" shows once 10 agencies are listed (Sprint 52.4). */
    directoryOpen?: boolean;
    /** Private selling is open, so the main menu shows "Homes for sale" (Sprint 70.8). */
    sellersOpen?: boolean;
    /** Where "Book a demo" goes: HQ's booking page or /demo (Sprint 52.4). */
    demoUrl?: string;
}

/** A site's published theme and menus from the website builder (Sprint 19.4). */
export interface SiteTheme {
    logo_url: string | null;
    favicon_url: string | null;
    primary: string;
    accent: string;
    primary_text: string;
    heading_font: string;
    body_font: string;
    heading_css: string;
    body_css: string;
    header: { label: string; href: string }[];
    footer: { title: string; links: { label: string; href: string }[] }[];
}

export interface SrePartnerInfo {
    name: string;
    website: string;
    legalName: string | null;
    abn: string | null;
    supportEmail: string | null;
    logo: string | null;
    disclosure: string;
}

export interface SharedData {
    name: string;
    srePartner?: SrePartnerInfo;
    auth: Auth;
    /** Numbers waiting on the back-office menu: leads, inbox, calls, bookings, appraisals, offers, approvals (Sprint 53.4). */
    menuCounts?: Record<string, number>;
    /** The agency's AI credits this month (Sprint 54.4). */
    aiCredits?: { left: number; included: number; used: number; percent_used: number; href: string | null } | null;
    currentAgency: CurrentAgency | null;
    agencies: { id: number; name: string }[];
    features: Record<string, boolean>;
    betaFeedback?: boolean;
    settingsArea?: 'admin' | 'agency' | 'agent' | 'seller' | 'buyer' | 'designer' | null;
    areas: { key: 'admin' | 'agency' | 'agent' | 'seller' | 'buyer'; label: string; path: string }[];
    storefront: StorefrontInfo | null;
    /** Inside the phone app (Sprint 15B.1): 'ios', 'android' or 'app'; null on the website. */
    nativeApp?: 'ios' | 'android' | 'app' | null;
    brand?: BrandInfo;
    /** GST added to Soldly's own prices, as a percentage; 0 when none (Sprint 38.4). */
    gstPercent?: number;
    siteTheme?: SiteTheme | null;
    siteMenu?: { label: string; href: string }[];
    turnstileSiteKey: string | null;
    gnafCredit?: boolean;
    flash: { status: string | null; id?: number | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
