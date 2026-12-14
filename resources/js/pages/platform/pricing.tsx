import { usePage } from '@inertiajs/react';

import { PriceCalculator } from '@/components/soldly/price-calculator';
import { type AgencyPlanData, PackageCards, PlanCards, type SellerPackageData } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface PricingProps {
    packages: SellerPackageData[];
    plans: AgencyPlanData[];
    houseUrl: string;
}

/** Every price in one place (Sprint 29.7): private-seller packages and agency plans, from the admin area. */
export default function Pricing({ packages, plans, houseUrl }: PricingProps) {
    const { brand } = usePage<SharedData>().props;
    const name = brand?.name ?? 'SoldSolo';

    return (
        <PlatformLayout title="Prices">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Prices</h1>
                <p className="text-brand-muted mt-2">All prices include GST. No commission on private sales.</p>

                <h2 className="mt-10 text-2xl font-bold">Selling your home yourself</h2>
                <p className="text-brand-muted mt-1 text-sm">
                    One fixed price, paid for the property you're selling. List it yourself, or give the package to any agent to list for you.
                </p>
                <div className="mt-4">
                    <PackageCards
                        packages={packages}
                        startUrl={`${houseUrl}/estimate`}
                        buyUrl={(p) => (p.price_cents > 0 ? `/packages/buy?package=${encodeURIComponent(p.slug)}` : null)}
                    />
                </div>

                <h2 className="mt-12 text-2xl font-bold">For agents and agencies</h2>
                <p className="text-brand-muted mt-1 text-sm">
                    A free trial, no lock-in. Each plan includes a branded website.{' '}
                    <a href="/go-independent" className="font-medium underline">
                        Thinking of going independent? See what you would keep.
                    </a>
                </p>
                <div className="mt-4">
                    <PlanCards plans={plans} />
                </div>
                {plans.length > 0 && (
                    <div className="mt-6 max-w-2xl">
                        <PriceCalculator plans={plans.filter((p) => !p.price_on_application)} />
                    </div>
                )}

                <p className="text-brand-muted mt-10 text-sm">{name} is a marketing and listing partner of socialrealestate.ai.</p>
            </section>
        </PlatformLayout>
    );
}
