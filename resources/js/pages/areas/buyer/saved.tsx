import { router } from '@inertiajs/react';
import { Heart } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface SavedRow {
    id: number;
    card: {
        address: string;
        price: string;
        status_label: string;
        photo: string | null;
        beds: number | null;
        baths: number | null;
        cars: number | null;
    };
    link: string;
    notify: boolean;
    note: string;
    change: string | null;
    changed: string | null;
}

/** Homes the buyer saved, with what changed on each. */
export default function BuyerSaved({ homes }: { homes: SavedRow[] }) {
    return (
        <BackOfficeShell area="buyer" title="Saved homes">
            <PageHeader
                title="Saved homes"
                description="We tell you when a price changes, an inspection is added, or a home goes under offer or sells."
            />
            <FlashStatus />
            <SectionCard title="Your saved homes">
                {homes.length === 0 ? (
                    <EmptyState icon={Heart} title="No saved homes yet">
                        Tap the heart on any listing to save it here.
                    </EmptyState>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {homes.map((h) => (
                            <li key={h.id} className="border-brand-line overflow-hidden rounded-xl border">
                                {h.card.photo ? (
                                    <img src={h.card.photo} alt="" className="h-36 w-full object-cover" loading="lazy" />
                                ) : (
                                    <div className="h-36 bg-gradient-to-br from-[#b9d3c6] to-[#8fb5a3]" aria-hidden />
                                )}
                                <div className="grid gap-1 p-4">
                                    <a href={h.link} className="font-semibold underline-offset-2 hover:underline">
                                        {h.card.address}
                                    </a>
                                    <p className="text-sm">
                                        {h.card.price} · {h.card.status_label}
                                    </p>
                                    {h.change && (
                                        <p className="bg-tone-blue-bg text-tone-blue-fg rounded-lg px-2 py-1 text-sm">
                                            {h.change}
                                            {h.changed ? ` (${h.changed})` : ''}
                                        </p>
                                    )}
                                    <label className="mt-1 flex min-h-11 items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={h.notify}
                                            onChange={(e) =>
                                                router.put(
                                                    `/buyer/saved/${h.id}`,
                                                    { notify: e.target.checked, note: h.note },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                        Tell me when it changes
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => router.delete(`/buyer/saved/${h.id}`, { preserveScroll: true })}
                                        className="text-tone-red-fg min-h-11 justify-self-start text-sm underline"
                                    >
                                        Remove<span className="sr-only"> {h.card.address}</span>
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
