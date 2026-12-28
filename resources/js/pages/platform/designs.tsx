import { Link } from '@inertiajs/react';

import PlatformLayout from '@/layouts/platform-layout';

interface Design {
    key: string;
    name: string;
    description: string | null;
    image: string;
}

/** Every built-in website design, with its full-page preview and a way to start with it (Sprint 52.2). */
export default function Designs({ designs }: { designs: Design[] }) {
    return (
        <PlatformLayout title="Website designs for agencies">
            <section className="mx-auto max-w-6xl px-4 pt-12 pb-20 sm:px-6">
                <h1 className="font-display max-w-[18ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                    Your name. Your brand. Your website, live within 3 days.
                </h1>
                <p className="text-brand-muted mt-5 max-w-2xl text-lg">
                    Choose a professional design, complete with photography and wording, and tailored with your agency’s details. Every agent gets
                    their own site, every listing page matches, and you can change the colours, fonts and text right on the page.
                </p>
                <ul className="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    {designs.map((d) => (
                        <li key={d.key} className="border-brand-line flex flex-col overflow-hidden rounded-2xl border bg-white">
                            <img src={d.image} alt="" loading="lazy" className="aspect-[4/3] w-full object-cover object-top" />
                            <div className="flex flex-1 flex-col p-5">
                                <h2 className="font-display text-2xl font-bold">{d.name}</h2>
                                {d.description && <p className="text-brand-muted mt-1 flex-1">{d.description}</p>}
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <a
                                        href={`/agencies/join/designs/${d.key}`}
                                        target="_blank"
                                        rel="noopener"
                                        className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                                    >
                                        Preview {d.name}
                                        <span className="sr-only"> (opens in a new tab)</span>
                                    </a>
                                    <Link
                                        href={`/agencies/join?design=${d.key}`}
                                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                                    >
                                        Start with {d.name}
                                    </Link>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>
        </PlatformLayout>
    );
}
