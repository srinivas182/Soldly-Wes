import { Head, Link, router, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { Logo } from '@/components/soldly/logo';
import { type SharedData } from '@/types';

/** Header and footer for the developer portal (Sprint 13.1). */
export default function DeveloperLayout({ title, children, wide = false }: { title: string; children: ReactNode; wide?: boolean }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title={`${title} · SoldSolo Developers`} />
            <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:rounded focus:bg-white focus:p-2">
                Skip to content
            </a>
            <header className="border-brand-line border-b bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <Link href="/" className="flex items-center gap-2 font-semibold">
                        <Logo className="h-7 w-auto" />
                        <span>Developers</span>
                    </Link>
                    <nav aria-label="Developer portal" className="flex flex-wrap items-center gap-1 text-sm">
                        <Link href="/docs" className="inline-flex min-h-11 items-center px-3">
                            Docs
                        </Link>
                        <Link href="/docs/reference-v2" className="inline-flex min-h-11 items-center px-3">
                            API reference
                        </Link>
                        {auth.user ? (
                            <>
                                <Link href="/apps" className="inline-flex min-h-11 items-center px-3">
                                    My apps
                                </Link>
                                <button type="button" className="inline-flex min-h-11 items-center px-3" onClick={() => router.post('/logout')}>
                                    Sign out
                                </button>
                            </>
                        ) : (
                            <>
                                <Link href="/login" className="inline-flex min-h-11 items-center px-3">
                                    Sign in
                                </Link>
                                <Link href="/signup" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-white">
                                    Sign up free
                                </Link>
                            </>
                        )}
                    </nav>
                </div>
            </header>
            <main id="main" className={`mx-auto px-4 py-8 sm:px-6 ${wide ? 'max-w-6xl' : 'max-w-4xl'}`}>
                <FlashStatus />
                {children}
            </main>
            <footer className="border-brand-line text-brand-muted border-t py-6 text-center text-sm">
                <a href="/partner-terms" className="underline">
                    Partner terms
                </a>{' '}
                ·{' '}
                <a href="/privacy" className="underline">
                    Privacy
                </a>{' '}
                · developers@soldsolo.com.au
            </footer>
        </>
    );
}
