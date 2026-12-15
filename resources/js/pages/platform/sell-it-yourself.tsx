import { ListedOn } from '@/components/soldly/listed-on';
import { EveryPackage, PackageCards, type SellerPackageData } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';

export interface SellItYourselfProps {
    packages: SellerPackageData[];
    everyPackage?: { title: string; body: string }[];
    houseUrl: string;
}

/** Pricing for private sellers (Sprint 37.2): "Sell it yourself". */
export default function SellItYourself({ packages, houseUrl, everyPackage = [] }: SellItYourselfProps) {
    // Only the places the packages really list on (Sprint 37.3), socialrealestate.ai first.
    const places = [...new Set(packages.flatMap((p) => p.channels ?? []))];
    return (
        <PlatformLayout title="Sell it yourself">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <nav aria-label="Pricing pages" className="mb-6 flex flex-wrap gap-2 text-sm font-medium">
                    <a href="/pricing" className="border-brand-line rounded-full border bg-white px-4 py-2">
                        Agencies and agents
                    </a>
                    <span aria-current="page" className="bg-brand-ink rounded-full px-4 py-2 text-white">
                        Sell it yourself
                    </span>
                </nav>
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Sell it yourself</h1>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    One fixed price for your property instead of commission.
                    {places.length > 0 && (
                        <>
                            {' '}
                            <ListedOn channels={places} />, depending on the package.
                        </>
                    )}{' '}
                    List it yourself, or give the package to an agent to list for you. Prices are before GST; GST is added when you pay.
                </p>
                <div className="mt-8">
                    <PackageCards
                        packages={packages}
                        startUrl={`${houseUrl}/estimate`}
                        buyUrl={(p) => (p.price_cents > 0 ? `/packages/buy?package=${encodeURIComponent(p.slug)}` : null)}
                    />
                </div>
                <EveryPackage items={everyPackage} className="mt-8" />
                <p className="mt-8 text-sm">
                    Not sure what your home is worth?{' '}
                    <a href={`${houseUrl}/estimate`} className="text-brand-green font-semibold underline">
                        Get a free price estimate
                    </a>
                </p>
            </section>
        </PlatformLayout>
    );
}
