import { Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { type FaqItem, FaqList } from '@/components/soldly/faq';
import { PageHero } from '@/components/soldly/page-hero';
import PlatformLayout from '@/layouts/platform-layout';

/** Help centre with a search across every answer (Sprint 19.6 design). */
export default function Help({ faqs }: { faqs: { agency: FaqItem[]; account: FaqItem[] } }) {
    const [query, setQuery] = useState('');
    const filter = useMemo(() => {
        const words = query.toLowerCase().split(/\s+/).filter(Boolean);
        return (items: FaqItem[]) =>
            words.length === 0 ? items : items.filter((i) => words.every((w) => `${i.question} ${i.answer}`.toLowerCase().includes(w)));
    }, [query]);
    const groups = [
        { title: 'For agencies', items: filter(faqs.agency) },
        { title: 'Your account', items: filter(faqs.account) },
    ];
    const found = groups.reduce((n, g) => n + g.items.length, 0);

    return (
        <PlatformLayout title="Help centre" description="Answers about SoldSolo plans, publishing to portals, payments and your account.">
            <PageHero eyebrow="Help centre" title="How can we help?" intro="Short, plain answers about plans, portals, payments and your account.">
                <div role="search" className="relative max-w-xl">
                    <label htmlFor="help-search" className="sr-only">
                        Search the help centre
                    </label>
                    <Search className="text-brand-muted pointer-events-none absolute top-1/2 left-5 size-5 -translate-y-1/2" aria-hidden="true" />
                    <input
                        id="help-search"
                        type="search"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search, for example: portals, refunds, domain"
                        className="text-brand-ink min-h-14 w-full rounded-full bg-white pr-5 pl-13 text-base shadow-lg outline-none focus-visible:ring-4 focus-visible:ring-white/40"
                    />
                </div>
            </PageHero>

            <section className="mx-auto max-w-3xl px-4 py-14 sm:px-6">
                <p role="status" className="sr-only">
                    {query ? `${found} ${found === 1 ? 'answer' : 'answers'} found` : ''}
                </p>
                {groups.map(
                    (group) =>
                        group.items.length > 0 && (
                            <div key={group.title} className="mb-10">
                                <h2 className="mb-4 text-2xl font-semibold">{group.title}</h2>
                                <FaqList items={group.items} />
                            </div>
                        ),
                )}
                {found === 0 && <p className="text-brand-muted text-lg">No answers match "{query}". Try fewer words, or ask us below.</p>}
                <div className="border-brand-line mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-white p-6">
                    <div>
                        <p className="font-semibold">Still need help?</p>
                        <p className="text-brand-muted text-sm">We reply within one business day, Australian time.</p>
                    </div>
                    <Link href="/contact" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-medium text-white">
                        Contact us
                    </Link>
                </div>
            </section>
        </PlatformLayout>
    );
}
