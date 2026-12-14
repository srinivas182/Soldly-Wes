import { AreaFull, type ShowcaseAreas } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';

export interface FeaturesProps {
    areas: ShowcaseAreas;
    count: number;
}

/** Every feature in one place (Sprint 36.2), from the same list as the home page. */
export default function Features({ areas, count }: FeaturesProps) {
    return (
        <PlatformLayout title="Features">
            <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Everything SoldSolo does</h1>
                <p className="text-brand-muted mt-2 max-w-2xl text-lg">
                    {count} features for agencies, agents and private sellers, on one system. New features are added here as they ship.
                </p>
                <nav aria-label="Jump to" className="mt-6 flex flex-wrap gap-2 text-sm font-medium">
                    {Object.entries(areas).map(([id, a]) => (
                        <a key={id} href={`#${id}`} className="border-brand-line rounded-full border bg-white px-4 py-2">
                            {a.title}
                        </a>
                    ))}
                </nav>
                <div className="mt-10 space-y-14">
                    {Object.entries(areas).map(([id, a]) => (
                        <AreaFull key={id} id={id} area={a} />
                    ))}
                </div>
                <div className="bg-brand-ink mt-14 rounded-2xl p-8 text-white">
                    <h2 className="text-2xl font-bold">Try it with your own listings</h2>
                    <p className="mt-2 text-white/75">A free trial, no lock-in, and we move your data in free.</p>
                    <div className="mt-5 flex flex-wrap gap-3">
                        <a
                            href="/agencies/join"
                            className="text-brand-ink inline-flex min-h-11 items-center rounded-full bg-white px-6 font-semibold"
                        >
                            Start a free trial
                        </a>
                        <a href="/pricing" className="inline-flex min-h-11 items-center rounded-full border border-white/40 px-6 font-semibold">
                            See prices
                        </a>
                    </div>
                </div>
            </div>
        </PlatformLayout>
    );
}
