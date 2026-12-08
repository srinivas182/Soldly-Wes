import { Head, Link, usePage } from '@inertiajs/react';
import { Home, Menu } from 'lucide-react';
import { type CSSProperties, type ReactNode, useState } from 'react';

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

const nav = [
    { label: 'Properties', href: '/properties' },
    { label: 'How it works', href: '/#how' },
    { label: 'Pricing', href: '/#pricing' },
    { label: 'Questions', href: '/#questions' },
    { label: 'Buyer alerts', href: '/buyer-alerts' },
];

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
    const { auth, storefront, gnafCredit } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);

    if (!storefront) {
        return <>{children}</>;
    }

    const brand = {
        '--sf': storefront.primary_color,
        '--sf-text': readableTextOn(storefront.primary_color),
    } as CSSProperties;

    return (
        <div style={brand}>
            <Head title={`${title} · ${storefront.name}`} />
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
                <footer className="border-brand-line border-t">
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
                            {legal.map((link) => (
                                <Link key={link.href} href={link.href} className="hover:text-brand-ink">
                                    {link.label}
                                </Link>
                            ))}
                        </nav>
                        <span className="w-full">
                            {storefront.is_house
                                ? 'Portal listings are published through a licensed partner agency.'
                                : `Private sale service by ${storefront.agency_name ?? storefront.name}. Powered by Soldly.`}
                        </span>
                        {gnafCredit && (
                            <span className="w-full text-xs">
                                Incorporates or developed using G-NAF © Geoscape Australia, licensed by the Commonwealth of Australia.
                            </span>
                        )}
                    </div>
                </footer>
            </div>
        </div>
    );
}
