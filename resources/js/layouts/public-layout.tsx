import { Head, Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { Logo } from '@/components/soldly/logo';
import { type SharedData } from '@/types';

interface PublicLayoutProps {
    title: string;
    children: ReactNode;
}

/** Header and footer for public pages (home, listings, storefronts). */
export default function PublicLayout({ title, children }: PublicLayoutProps) {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title={title} />
            <a
                href="#main"
                className="focus:bg-brand-ink sr-only z-50 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:rounded-lg focus:px-4 focus:py-2 focus:text-white"
            >
                Skip to main content
            </a>
            <div className="bg-brand-cream text-brand-ink flex min-h-screen flex-col">
                <header className="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-x-8 gap-y-3 px-6 py-5">
                    <Link href="/" aria-label="Soldly home">
                        <Logo />
                    </Link>
                    <nav aria-label="Main" className="flex flex-1 flex-wrap gap-6 text-sm font-medium">
                        <a href="/#how">How it works</a>
                        <a href="/#pricing">Pricing</a>
                        <a href="/#agencies">For agencies</a>
                    </nav>
                    <div className="flex items-center gap-3 text-sm font-medium">
                        {auth.user ? (
                            <Link href="/dashboard" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-white">
                                My account
                            </Link>
                        ) : (
                            <>
                                <Link href="/login" className="inline-flex min-h-11 items-center px-2">
                                    Sign in
                                </Link>
                                <Link href="/register" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-white">
                                    Start free
                                </Link>
                            </>
                        )}
                    </div>
                </header>
                <main id="main" tabIndex={-1} className="flex-1">
                    {children}
                </main>
                <footer className="border-brand-line border-t">
                    <div className="text-brand-muted mx-auto flex max-w-6xl flex-wrap gap-x-8 gap-y-2 px-6 py-6 text-sm">
                        <span>© Soldly</span>
                        <span>Portal listings are published through licensed partner agencies.</span>
                    </div>
                </footer>
            </div>
        </>
    );
}
