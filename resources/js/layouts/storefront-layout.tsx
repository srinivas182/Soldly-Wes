import { Head, Link, usePage } from '@inertiajs/react';
import { Home, Mail, MapPin, Menu, Phone } from 'lucide-react';
import { type CSSProperties, type ReactNode, useState } from 'react';

import { BotWidget } from '@/components/soldly/bot-widget';
import { BrandFontFaces } from '@/components/soldly/brand-fonts';
import { ReportButton } from '@/components/soldly/report-button';
import { SiteFooter } from '@/components/soldly/site-footer';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { readableTextOn } from '@/lib/brand';
import { type SharedData, type StorefrontInfo } from '@/types';

interface StorefrontLayoutProps {
    title: string;
    /** Page description for search engines is set by the server (Seo); kept for callers. */
    description?: string;
    startUrl?: string;
    children: ReactNode;
    /** The website bot (Sprint 39.3): off on listing pages, which have their own chat; an agent's slug on their own pages. */
    bot?: boolean | { agent: string };
}

/**
 * The links before the website's own pages. A site made in the website builder has its own selling and contact
 * pages, so the old home page's "Sell privately" and "Pricing" sections and the default Contact page are left
 * out: they pointed at sections that site doesn't have (Sprint 54.1, QA 22 Dec 2026).
 */
export function navFor(storefront: StorefrontInfo, builtSite = false) {
    return [
        { label: 'Properties', href: '/properties' },
        ...(builtSite
            ? []
            : [
                  { label: 'Sell privately', href: '/#how' },
                  { label: 'Pricing', href: '/#pricing' },
              ]),
        ...(storefront.has_results ? [{ label: 'Results', href: '/results' }] : []),
        ...(storefront.has_team ? [{ label: 'Our team', href: '/our-team' }] : []),
        ...(storefront.is_house ? [{ label: 'Buyer alerts', href: '/buyer-alerts' }] : builtSite ? [] : [{ label: 'Contact', href: '/contact-us' }]),
    ];
}

/** One link per address and per name, the website's own pages after the defaults. */
export function siteNav<T extends { label: string; href: string }>(items: T[]): T[] {
    const seen = new Set<string>();

    return items.filter((item) => {
        const keys = [item.href.replace(/\/$/, '') || '/', item.label.trim().toLowerCase()];
        if (keys.some((k) => seen.has(k))) return false;
        keys.forEach((k) => seen.add(k));
        return true;
    });
}

const socialLabels: Record<string, string> = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', youtube: 'YouTube' };

const legal = [
    { label: 'Privacy', href: '/privacy' },
    { label: 'Terms', href: '/terms' },
    { label: 'Collection notice', href: '/collection-notice' },
];

export function StorefrontBrand({ storefront }: { storefront: StorefrontInfo }) {
    return (
        <span className="inline-flex min-w-0 items-center gap-2.5 text-base leading-tight font-bold sm:text-xl">
            {storefront.logo_url ? (
                <img src={storefront.logo_url} alt="" className="h-8 w-auto shrink-0" />
            ) : (
                <span className="sf-bg inline-flex size-8 shrink-0 items-center justify-center rounded-lg" aria-hidden="true">
                    <Home className="size-[18px]" />
                </span>
            )}
            <span className="line-clamp-2">{storefront.name}</span>
        </span>
    );
}

/** Header and footer for storefronts, in the storefront's brand colour. */
export default function StorefrontLayout({ title, startUrl = '/estimate', children, bot = true }: StorefrontLayoutProps) {
    const { auth, storefront, gnafCredit, siteTheme, siteMenu } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);

    if (!storefront) {
        return <>{children}</>;
    }

    const brand = {
        '--sf': storefront.primary_color,
        '--sf-text': readableTextOn(storefront.primary_color),
        '--sf-accent': storefront.accent_color ?? storefront.primary_color,
        ...(storefront.fonts ? { fontFamily: storefront.fonts.body_css, '--brand-heading': storefront.fonts.heading_css } : {}),
    } as CSSProperties;
    // Header menu from the website builder when published (Sprint 19.4), then its extra pages.
    const builtSite = (siteMenu ?? []).length > 0;
    const nav = siteNav([...(siteTheme?.header?.length ? siteTheme.header : navFor(storefront, builtSite)), ...(siteMenu ?? [])]);
    const contact = storefront.contact ?? {};

    return (
        <div style={brand}>
            <Head title={`${title} · ${storefront.name}`} />
            {storefront.fonts && (
                <BrandFontFaces
                    fonts={[
                        { key: storefront.fonts.heading, css: storefront.fonts.heading_css },
                        { key: storefront.fonts.body, css: storefront.fonts.body_css },
                    ]}
                />
            )}
            <a
                href="#main"
                className="focus:bg-brand-ink sr-only z-50 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:rounded-lg focus:px-4 focus:py-2 focus:text-white"
            >
                Skip to main content
            </a>
            <div className="bg-brand-cream text-brand-ink flex min-h-screen flex-col">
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
                            </nav>
                        </SheetContent>
                    </Sheet>
                    <Link href="/" aria-label={`${storefront.name}, home`} className="min-w-0">
                        <StorefrontBrand storefront={storefront} />
                    </Link>
                    <nav aria-label="Main" className="hidden flex-1 gap-6 text-sm font-medium md:flex">
                        {nav.map((item) => (
                            <a key={item.href} href={item.href} className="py-2">
                                {item.label}
                            </a>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-2 text-sm font-medium md:ml-0">
                        {auth.user ? (
                            <Link href="/dashboard" className="sf-bg inline-flex min-h-11 items-center rounded-full px-5 whitespace-nowrap">
                                My account
                            </Link>
                        ) : (
                            <>
                                <Link href="/login" className="inline-flex min-h-11 items-center px-2 whitespace-nowrap">
                                    Sign in
                                </Link>
                                <Link href={startUrl} className="sf-bg inline-flex min-h-11 items-center rounded-full px-4 whitespace-nowrap sm:px-5">
                                    Start free
                                </Link>
                            </>
                        )}
                    </div>
                </header>
                <main id="main" tabIndex={-1} className="flex-1 outline-none">
                    {children}
                </main>
                {storefront.is_house ? (
                    <SiteFooter
                        notes={
                            <>
                                <p>Portal listings are published through a licensed partner agency.</p>
                                <p>
                                    Renting?{' '}
                                    <Link href="/renter" className="underline">
                                        My rental application
                                    </Link>
                                </p>
                                {gnafCredit && (
                                    <p>Incorporates or developed using G-NAF © Geoscape Australia, licensed by the Commonwealth of Australia.</p>
                                )}
                            </>
                        }
                    />
                ) : (
                    <AgencyFooter storefront={storefront} contact={contact} columns={siteTheme?.footer ?? []} gnafCredit={gnafCredit === true} />
                )}
            </div>
            {bot !== false && storefront.bot && (
                <BotWidget
                    base="/bot"
                    name={storefront.bot.name}
                    startActions={['BOOK_CALL', 'BOOK_APPRAISAL', 'TALK_TO_PERSON']}
                    agent={typeof bot === 'object' ? bot.agent : null}
                />
            )}
        </div>
    );
}

/**
 * An agency storefront's footer (Sprint 19.5): the agency and its contact details, links to
 * explore, the agency's own columns from the website builder, legal links, and "Powered by".
 */
export function AgencyFooter({
    storefront,
    contact,
    columns,
    gnafCredit,
}: {
    storefront: StorefrontInfo;
    contact: NonNullable<StorefrontInfo['contact']>;
    columns: { title: string; links: { label: string; href: string }[] }[];
    gnafCredit: boolean;
}) {
    const name = storefront.agency_name ?? storefront.name;
    const explore = [
        { label: 'Properties', href: '/properties' },
        { label: 'Sell privately', href: '/estimate' },
        ...(storefront.has_results ? [{ label: 'Results', href: '/results' }] : []),
        ...(storefront.has_team ? [{ label: 'Our team', href: '/our-team' }] : []),
        ...(storefront.has_about ? [{ label: 'About us', href: '/about-us' }] : []),
        { label: 'Contact', href: '/contact-us' },
        { label: 'My rental application', href: '/renter' },
        ...(storefront.has_network ? [{ label: 'Refer someone', href: '/refer' }] : []),
        ...(storefront.has_network_join ? [{ label: 'Join our network', href: '/join-our-network' }] : []),
    ];
    const link = (l: { label: string; href: string }) =>
        l.href.startsWith('/') ? (
            <Link href={l.href} className="text-brand-muted hover:text-brand-ink">
                {l.label}
            </Link>
        ) : (
            <a href={l.href} className="text-brand-muted hover:text-brand-ink">
                {l.label}
            </a>
        );

    return (
        <footer className="border-brand-line border-t bg-black/[0.015]" aria-label="Site footer">
            <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-[1.4fr_repeat(3,1fr)]">
                <div className="space-y-3 text-sm">
                    {storefront.logo_url ? (
                        <img src={storefront.logo_url} alt={name} className="h-10 w-auto" />
                    ) : (
                        <p className="text-lg font-bold">{name}</p>
                    )}
                    {storefront.licence && <p className="text-brand-muted">{storefront.licence}</p>}
                    <ul className="space-y-1.5">
                        {contact.address && (
                            <li className="flex gap-2">
                                <MapPin className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {contact.address}
                            </li>
                        )}
                        {contact.phone && (
                            <li>
                                <a href={`tel:${contact.phone.replace(/\s/g, '')}`} className="inline-flex gap-2 hover:underline">
                                    <Phone className="mt-0.5 size-4" aria-hidden="true" /> {contact.phone}
                                </a>
                            </li>
                        )}
                        {contact.email && (
                            <li>
                                <a href={`mailto:${contact.email}`} className="inline-flex gap-2 hover:underline">
                                    <Mail className="mt-0.5 size-4" aria-hidden="true" /> {contact.email}
                                </a>
                            </li>
                        )}
                        {contact.hours && <li className="text-brand-muted">{contact.hours}</li>}
                    </ul>
                    {Object.keys(storefront.social_links ?? {}).length > 0 && (
                        <ul className="flex flex-wrap gap-x-4 gap-y-1" aria-label="Social media">
                            {Object.entries(storefront.social_links ?? {}).map(([key, url]) => (
                                <li key={key}>
                                    <a href={url} rel="noreferrer me" target="_blank" className="font-medium underline">
                                        {socialLabels[key] ?? key}
                                        <span className="sr-only"> (opens in a new tab)</span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <nav aria-label="Explore">
                    <p className="text-sm font-semibold">Explore</p>
                    <ul className="mt-3 space-y-2 text-sm">
                        {explore.map((l) => (
                            <li key={l.href}>{link(l)}</li>
                        ))}
                    </ul>
                </nav>
                {columns.slice(0, 1).map((column) => (
                    <nav key={column.title} aria-label={column.title}>
                        <p className="text-sm font-semibold">{column.title}</p>
                        <ul className="mt-3 space-y-2 text-sm">
                            {column.links.map((l) => (
                                <li key={l.href + l.label}>{link(l)}</li>
                            ))}
                        </ul>
                    </nav>
                ))}
                <nav aria-label="Legal and safety">
                    <p className="text-sm font-semibold">Legal and safety</p>
                    <ul className="mt-3 space-y-2 text-sm">
                        {[...legal, { label: 'Staying safe from scams', href: '/staying-safe' }].map((l) => (
                            <li key={l.href}>{link(l)}</li>
                        ))}
                    </ul>
                </nav>
                {columns.slice(1, 3).map((column) => (
                    <nav key={column.title} aria-label={column.title} className="md:col-start-auto">
                        <p className="text-sm font-semibold">{column.title}</p>
                        <ul className="mt-3 space-y-2 text-sm">
                            {column.links.map((l) => (
                                <li key={l.href + l.label}>{link(l)}</li>
                            ))}
                        </ul>
                    </nav>
                ))}
            </div>
            <div className="border-brand-line border-t">
                <div className="text-brand-muted mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-5 text-xs sm:px-6">
                    <span>
                        © {new Date().getFullYear()} {name} · Private sale service by {name}. Powered by SoldSolo.
                    </span>
                    <ReportButton url="/report-agency" label="Report this agency to SoldSolo" what="agency" />
                    {gnafCredit && (
                        <span className="w-full">
                            Incorporates or developed using G-NAF © Geoscape Australia, licensed by the Commonwealth of Australia.
                        </span>
                    )}
                </div>
            </div>
        </footer>
    );
}
