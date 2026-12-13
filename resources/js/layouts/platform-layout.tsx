import { Head, Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { type CSSProperties, type ReactNode, useState } from 'react';

import { BrandFontFaces } from '@/components/soldly/brand-fonts';
import { Logo } from '@/components/soldly/logo';
import { SiteFooter } from '@/components/soldly/site-footer';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { type SharedData } from '@/types';

interface PlatformLayoutProps {
    title: string;
    /** Page description for search engines is set by the server (Seo); kept for callers. */
    description?: string;
    /** "agents" for the pages that sell SoldSolo to agencies (/for-agents, demo, join). */
    audience?: 'main' | 'agents';
    children: ReactNode;
}

/** The menu on the agency pages. */
export const platformNav = [
    { label: 'Features', href: '/for-agents#features' },
    { label: 'Pricing', href: '/for-agents#pricing' },
    { label: 'Questions', href: '/for-agents#questions' },
    { label: 'Help', href: '/help' },
];

/** The main site's menu (Sprint 29.2): pages appear as they are built. */
export function mainNav(pages: string[], houseUrl: string): { label: string; href: string }[] {
    return [
        { label: 'Buy', href: '/buy' },
        { label: 'Rent', href: '/rent' },
        { label: 'Sold', href: '/sold' },
        { label: 'Sell', href: pages.includes('sell') ? '/sell' : `${houseUrl}/` },
        ...(pages.includes('agents') ? [{ label: 'Find an agent', href: '/agents' }] : []),
        { label: 'For agents', href: '/for-agents' },
    ];
}

export const footerLinks = [
    { label: 'About', href: '/about' },
    { label: 'Help', href: '/help' },
    { label: 'Contact', href: '/contact' },
    { label: 'Privacy', href: '/privacy' },
    { label: 'Terms', href: '/terms' },
    { label: 'Collection notice', href: '/collection-notice' },
];

/** Header and footer for the main site and the agency pages (the platform domain). */
export default function PlatformLayout({ title, audience = 'main', children }: PlatformLayoutProps) {
    const { auth, siteTheme, siteMenu, brand } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    const agents = audience === 'agents';
    const houseUrl = brand?.houseUrl ?? '';
    const sellHref = brand?.mainPages?.includes('sell') ? '/sell' : `${houseUrl}/`;
    const defaults = agents ? platformNav : mainNav(brand?.mainPages ?? [], houseUrl);
    // The website builder's menu and theme, once published (Sprint 19.4); otherwise the defaults.
    const nav = [...(siteTheme?.header?.length ? siteTheme.header : defaults), ...(siteMenu ?? [])];
    const themed = siteTheme ? ({ '--color-brand-green': siteTheme.primary, fontFamily: siteTheme.body_css } as CSSProperties) : undefined;

    const actions = auth.user ? (
        <Link href="/dashboard" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-white">
            My account
        </Link>
    ) : !agents ? (
        <>
            <Link href="/login" className="inline-flex min-h-11 items-center px-2 whitespace-nowrap">
                Sign in
            </Link>
            <a href={sellHref} className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 whitespace-nowrap text-white sm:px-5">
                Sell your home
            </a>
        </>
    ) : (
        <>
            <Link href="/login" className="inline-flex min-h-11 items-center px-2 whitespace-nowrap">
                Sign in
            </Link>
            <Link href="/demo" className="border-brand-ink hidden min-h-11 items-center rounded-full border px-5 sm:inline-flex">
                Book a demo
            </Link>
            <Link
                href="/agencies/join"
                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 whitespace-nowrap text-white sm:px-5"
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
                <header className="mx-auto flex w-full max-w-6xl items-center gap-6 px-4 py-4 sm:px-6 md:py-5">
                    <Sheet open={open} onOpenChange={setOpen}>
                        <SheetTrigger asChild>
                            <button
                                type="button"
                                className="inline-flex size-11 items-center justify-center rounded-lg md:hidden"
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
                                {agents && (
                                    <Link href="/demo" className="rounded-lg px-3 py-3">
                                        Book a demo
                                    </Link>
                                )}
                            </nav>
                        </SheetContent>
                    </Sheet>
                    <Link
                        href={agents ? '/for-agents' : '/'}
                        aria-label={agents ? 'SoldSolo for agencies, home' : 'SoldSolo, home'}
                        className="flex items-center gap-2"
                    >
                        {siteTheme?.logo_url ? <img src={siteTheme.logo_url} alt="SoldSolo" className="h-9 w-auto" /> : <Logo />}
                        {agents && <span className="text-brand-muted hidden text-sm font-medium lg:inline">for agencies</span>}
                    </Link>
                    <nav aria-label="Main" className="hidden flex-1 gap-6 text-sm font-medium md:flex">
                        {nav.map((item) => (
                            <a key={item.href} href={item.href} className="py-2">
                                {item.label}
                            </a>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-2 text-sm font-medium md:ml-0">{actions}</div>
                </header>
                <main id="main" tabIndex={-1} className="flex-1 outline-none">
                    {children}
                </main>
                <SiteFooter />
            </div>
        </>
    );
}
