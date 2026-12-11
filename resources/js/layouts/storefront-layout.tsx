import { Head, Link, usePage } from '@inertiajs/react';
import { Home, Mail, MapPin, Menu, Phone } from 'lucide-react';
import { type CSSProperties, type ReactNode, useState } from 'react';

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
}

function navFor(storefront: StorefrontInfo) {
    return [
        { label: 'Properties', href: '/properties' },
        { label: 'Sell privately', href: '/#how' },
        { label: 'Pricing', href: '/#pricing' },
        ...(storefront.has_results ? [{ label: 'Results', href: '/results' }] : []),
        ...(storefront.has_team ? [{ label: 'Our team', href: '/our-team' }] : []),
        ...(storefront.is_house ? [{ label: 'Buyer alerts', href: '/buyer-alerts' }] : [{ label: 'Contact', href: '/contact-us' }]),
    ];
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
export default function StorefrontLayout({ title, startUrl = '/estimate', children }: StorefrontLayoutProps) {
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
    const nav = [...(siteTheme?.header?.length ? siteTheme.header : navFor(storefront)), ...(siteMenu ?? [])];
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
                                <p>
                                    Portal listings are published through a licensed partner agency.{' '}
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
                    <footer className="border-brand-line border-t">
                        {(Object.keys(contact).length > 0 || storefront.licence || Object.keys(storefront.social_links ?? {}).length > 0) && (
                            <div className="mx-auto grid max-w-6xl gap-4 px-4 pt-8 text-sm sm:grid-cols-3 sm:px-6">
                                <div>
                                    <p className="font-semibold">{storefront.agency_name ?? storefront.name}</p>
                                    {storefront.licence && <p className="text-brand-muted">{storefront.licence}</p>}
                                    {contact.hours && <p className="text-brand-muted">{contact.hours}</p>}
                                </div>
                                <ul className="space-y-1">
                                    {contact.address && (
                                        <li className="flex gap-1.5">
                                            <MapPin className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {contact.address}
                                        </li>
                                    )}
                                    {contact.phone && (
                                        <li>
                                            <a href={`tel:${contact.phone.replace(/\s/g, '')}`} className="inline-flex gap-1.5 underline">
                                                <Phone className="mt-0.5 size-4" aria-hidden="true" /> {contact.phone}
                                            </a>
                                        </li>
                                    )}
                                    {contact.email && (
                                        <li>
                                            <a href={`mailto:${contact.email}`} className="inline-flex gap-1.5 underline">
                                                <Mail className="mt-0.5 size-4" aria-hidden="true" /> {contact.email}
                                            </a>
                                        </li>
                                    )}
                                </ul>
                                <ul className="flex flex-wrap gap-x-4 gap-y-1" aria-label="Social media">
                                    {Object.entries(storefront.social_links ?? {}).map(([key, url]) => (
                                        <li key={key}>
                                            <a href={url} rel="noreferrer me" target="_blank" className="underline">
                                                {socialLabels[key] ?? key}
                                                <span className="sr-only"> (opens in a new tab)</span>
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <div className="text-brand-muted mx-auto flex max-w-6xl flex-wrap gap-x-6 gap-y-2 px-4 py-6 text-sm sm:px-6">
                            <span>
                                © {new Date().getFullYear()} {storefront.agency_name ?? storefront.name}
                            </span>
                            <nav aria-label="Footer" className="flex flex-wrap gap-x-6 gap-y-2">
                                {storefront.is_house && (
                                    <Link href="/guides" className="hover:text-brand-ink">
                                        Selling guides
                                    </Link>
                                )}
                                {storefront.has_about && (
                                    <Link href="/about-us" className="hover:text-brand-ink">
                                        About us
                                    </Link>
                                )}
                                <Link href="/contact-us" className="hover:text-brand-ink">
                                    Contact
                                </Link>
                                <Link href="/renter" className="hover:text-brand-ink">
                                    My rental application
                                </Link>
                                <Link href="/staying-safe" className="hover:text-brand-ink">
                                    Staying safe from scams
                                </Link>
                                {storefront.has_network && (
                                    <Link href="/refer" className="hover:text-brand-ink">
                                        Refer someone
                                    </Link>
                                )}
                                {storefront.has_network_join && (
                                    <Link href="/join-our-network" className="hover:text-brand-ink">
                                        Join our network
                                    </Link>
                                )}
                                {legal.map((link) => (
                                    <Link key={link.href} href={link.href} className="hover:text-brand-ink">
                                        {link.label}
                                    </Link>
                                ))}
                            </nav>
                            <span className="w-full">
                                {storefront.is_house
                                    ? 'Portal listings are published through a licensed partner agency.'
                                    : `Private sale service by ${storefront.agency_name ?? storefront.name}. Powered by SoldSolo.`}
                            </span>
                            {!storefront.is_house && <ReportButton url="/report-agency" label="Report this agency to SoldSolo" what="agency" />}
                            {gnafCredit && (
                                <span className="w-full text-xs">
                                    Incorporates or developed using G-NAF © Geoscape Australia, licensed by the Commonwealth of Australia.
                                </span>
                            )}
                        </div>
                    </footer>
                )}
            </div>
        </div>
    );
}
