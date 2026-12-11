import { type ReactNode } from 'react';

import { usePage } from '@inertiajs/react';

import PlatformLayout from '@/layouts/platform-layout';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

export interface LegalInfo {
    entity_name: string;
    abn: string | null;
    reviewed: boolean;
    updated: string;
}

interface LegalPageProps {
    title: string;
    description: string;
    legal: LegalInfo;
    children: ReactNode;
}

/** Shared frame for the privacy policy, terms and collection notice. */
export function LegalPage({ title, description, legal, children }: LegalPageProps) {
    const { storefront } = usePage<SharedData>().props;
    const Layout = storefront ? StorefrontLayout : PlatformLayout;

    return (
        <Layout title={title} description={description}>
            <article className="mx-auto max-w-3xl px-4 py-12 sm:px-6 [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-semibold [&_li]:mt-1.5 [&_p]:mt-3 [&_p]:leading-relaxed [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-6">
                {!legal.reviewed && (
                    <p role="note" className="bg-tone-orange-bg text-tone-orange-fg !mt-0 mb-6 rounded-xl px-4 py-3 text-sm font-medium">
                        Draft for legal review. This page will be finalised before SoldSolo launches.
                    </p>
                )}
                <h1 className="text-4xl font-bold tracking-tight">{title}</h1>
                <p className="text-brand-muted text-sm">
                    Last updated {legal.updated}. Provided by {legal.entity_name}
                    {legal.abn ? ` (ABN ${legal.abn})` : ''}.
                </p>
                {children}
            </article>
        </Layout>
    );
}
