import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { Logo } from '@/components/soldly/logo';

/** A plain page for links buyers open from emails, texts and QR codes. */
export function SimplePage({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="bg-brand-cream min-h-screen">
            <Head title={title} />
            <header className="mx-auto flex max-w-xl items-center px-4 pt-6 sm:px-6">
                <Logo />
            </header>
            <main className="mx-auto max-w-xl px-4 py-8 sm:px-6">{children}</main>
        </div>
    );
}
