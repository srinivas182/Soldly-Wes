import { usePage } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

export default function About({ about, hero_url }: { about: string; hero_url: string | null }) {
    const { storefront } = usePage<SharedData>().props;

    return (
        <StorefrontLayout title="About us">
            <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">About {storefront?.agency_name ?? storefront?.name}</h1>
                {hero_url && <img src={hero_url} alt="" className="mt-6 aspect-[2/1] w-full rounded-2xl object-cover" />}
                <div className="mt-6 space-y-4 text-lg leading-relaxed">
                    {about.split(/\n\s*\n/).map((paragraph, i) => (
                        <p key={i}>{paragraph}</p>
                    ))}
                </div>
                <a href="/contact-us" className="sf-bg mt-8 inline-flex min-h-11 items-center rounded-full px-6 font-semibold">
                    Get in touch
                </a>
            </article>
        </StorefrontLayout>
    );
}
