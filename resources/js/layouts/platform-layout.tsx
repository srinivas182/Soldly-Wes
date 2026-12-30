import { Head, Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { type CSSProperties, type ReactNode, useState } from 'react';

import { BotWidget } from '@/components/soldly/bot-widget';
import { BrandFontFaces } from '@/components/soldly/brand-fonts';
import { Logo } from '@/components/soldly/logo';
import { DemoLink } from '@/components/soldly/marketing/demo-link';
import { SiteFooter } from '@/components/soldly/site-footer';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { type SharedData } from '@/types';

interface PlatformLayoutProps {
    title: string;
    /** Page description for search engines is set by the server (Seo); kept for callers. */
    description?: string;
    /** Kept for callers. Since Sprint 36.1 every main-site page sells the software, with one header. */
    audience?: 'main' | 'agents';
    /** A dark header that runs into a dark hero (Sprint 52.2: the home page and Why Soldly). */
    tone?: 'light' | 'dark';
    children: ReactNode;
}

/**
 * The main site's menu (Sprint 52.2): Soldly is sold to agencies only, so the menu is about the product. Buy, rent,
 * the agent directory and the old seller pages keep working from their own links and the footer.
 */
export function mainNav(pages: string[], houseUrl: string, directoryOpen = false, sellersOpen = false): { label: string; href: string }[] {
    void pages;
    void houseUrl;
    const nav = [
        { label: 'Home', href: '/' },
        { label: 'How it works', href: '/how-it-works' },
        { label: 'Designs', href: '/designs' },
        { label: 'Why SoldSolo', href: '/features' },
        { label: 'Switch to SoldSolo', href: '/move' },
        { label: 'Pricing', href: '/pricing' },
        { label: 'Contact us', href: '/contact' },
    ];
    // Sprint 52.4: only once at least 10 agencies are listed (owner, 21 Dec 2026).
    const extra = directoryOpen ? [{ label: 'Find a SoldSolo agency', href: '/agents' }] : [];
    // Sprint 70.8: private sellers' homes, while HQ sells to private sellers (owner, 30 Dec 2026).
    if (sellersOpen) extra.push({ label: 'Homes for sale', href: '/homes-for-sale' });
    return [...nav.slice(0, 6), ...extra, ...nav.slice(6)];
}

/** @deprecated Sprint 36.1: one menu for every main-site page. */
export const platformNav = mainNav([], '');

export const footerLinks = [
    { label: 'About', href: '/about' },
    { label: 'Help', href: '/help' },
    { label: 'Contact', href: '/contact' },
    { label: 'Privacy', href: '/privacy' },
    { label: 'Terms', href: '/terms' },
    { label: 'Collection notice', href: '/collection-notice' },
];

/** Header and footer for the main site and the agency pages (the platform domain). */
export default function PlatformLayout({ title, audience = 'main', tone = 'light', children }: PlatformLayoutProps) {
    const { auth, siteTheme, siteMenu, brand } = usePage<SharedData>().props;
    const dark = tone === 'dark' && !siteTheme;
    const path = typeof window !== 'undefined' ? window.location.pathname : '';
    const [open, setOpen] = useState(false);
    void audience;
    const agents = true; // every main-site page sells the software (Sprint 36.1)
    const houseUrl = brand?.houseUrl ?? '';
    const defaults = mainNav(brand?.mainPages ?? [], houseUrl, brand?.directoryOpen === true, brand?.sellersOpen === true);
    // The website builder's menu and theme, once published (Sprint 19.4); otherwise the defaults.
    const nav = [...(siteTheme?.header?.length ? siteTheme.header : defaults), ...(siteMenu ?? [])];
    const themed = siteTheme ? ({ '--color-brand-green': siteTheme.primary, fontFamily: siteTheme.body_css } as CSSProperties) : undefined;

    const actions = auth.user ? (
        <Link
            href="/dashboard"
            className={`inline-flex min-h-11 items-center rounded-full px-5 ${dark ? 'text-brand-ink bg-white' : 'bg-brand-ink text-white'}`}
        >
            My account
        </Link>
    ) : (
        <>
            <Link href="/login" className="inline-flex min-h-11 items-center px-2 whitespace-nowrap">
                Sign in
            </Link>
            <Link
                href="/join"
                className={`inline-flex min-h-11 items-center rounded-full px-4 whitespace-nowrap sm:px-5 ${dark ? 'text-brand-ink bg-white' : 'bg-brand-ink text-white'}`}
            >
                <span className="sm:hidden">Free trial</span>
                <span className="hidden sm:inline">Start free trial</span>
            </Link>
        </>
    );

    return (
        <>
            <Head title={title} />
            <a
                href="#main"
                className="focus:bg-brand-ink sr-only z-50 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:rounded-lg focus:px-4 focus:py-2 focus:text-white"
            >
                Skip to main content
            </a>
            <div className="bg-brand-cream text-brand-ink flex min-h-screen flex-col" style={themed}>
                {siteTheme && (
                    <BrandFontFaces
                        fonts={[
                            { key: siteTheme.heading_font, css: siteTheme.heading_css },
                            { key: siteTheme.body_font, css: siteTheme.body_css },
                        ]}
                    />
                )}
                <div className={dark ? 'bg-brand-ink text-white' : ''}>
                    <header className="mx-auto flex w-full max-w-6xl items-center gap-6 px-4 py-4 sm:px-6 md:py-5">
                        <Sheet open={open} onOpenChange={setOpen}>
                            <SheetTrigger asChild>
                                <button
                                    type="button"
                                    className="inline-flex size-11 items-center justify-center rounded-lg lg:hidden"
                                    aria-label="Open menu"
                                >
                                    <Menu className="size-5" />
                                </button>
                            </SheetTrigger>
                            <SheetContent side="left" className="bg-brand-cream w-72 p-6">
                                <SheetTitle className="sr-only">Menu</SheetTitle>
                                <nav aria-label="Main" className="mt-8 flex flex-col gap-1 text-lg font-medium">
                                    {nav.map((item) => (
                                        <a key={item.href} href={item.href} onClick={() => setOpen(false)} className="rounded-lg px-3 py-3">
                                            {item.label}
                                        </a>
                                    ))}
                                    {agents && <DemoLink className="rounded-lg px-3 py-3">Book a demo</DemoLink>}
                                </nav>
                            </SheetContent>
                        </Sheet>
                        <Link href="/" aria-label="SoldSolo, home" className="flex items-center gap-2">
                            {siteTheme?.logo_url ? <img src={siteTheme.logo_url} alt="SoldSolo" className="h-9 w-auto" /> : <Logo inverted={dark} />}
                        </Link>
                        <nav aria-label="Main" className="hidden flex-1 gap-5 text-sm font-medium lg:flex">
                            {nav.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    aria-current={path === item.href ? 'page' : undefined}
                                    className={`py-2 whitespace-nowrap ${dark ? 'text-white/80 hover:text-white' : ''} aria-[current=page]:border-brand-gold aria-[current=page]:border-b-2`}
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>
                        <div className="ml-auto flex items-center gap-2 text-sm font-medium lg:ml-0">{actions}</div>
                    </header>
                </div>
                <main id="main" tabIndex={-1} className="flex-1 outline-none">
                    {children}
                </main>
                <SiteFooter />
            </div>
            {/* Ask Soldly answers questions and books demos (Sprint 39.2). */}
            <BotWidget base="/ask" name={`Ask ${brand?.name ?? 'Soldly'}`} askAgency />
        </>
    );
}
