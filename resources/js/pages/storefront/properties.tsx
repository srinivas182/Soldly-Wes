import { router } from '@inertiajs/react';

import { ListingSearch, type ListingSearchResults } from '@/components/soldly/listing-search';
import StorefrontLayout from '@/layouts/storefront-layout';

interface PropertiesProps {
    title: string;
    filters: {
        type: 'buy' | 'rent';
        suburb?: string | null;
        min?: number | null;
        max?: number | null;
        beds?: number | null;
        property_type?: string | null;
        sold: boolean;
    };
    results: ListingSearchResults;
    propertyTypes: Record<string, string>;
}

/** Listings on this storefront: for sale, for rent and recently sold. */
export default function Properties({ title, filters, results, propertyTypes }: PropertiesProps) {
    const rent = filters.type === 'rent';
    // "Save this search" opens the alert form with these filters filled in (Sprint 9.2).
    const alertsUrl =
        '/buyer-alerts?' +
        new URLSearchParams(
            Object.entries({
                suburb_name: filters.suburb ?? '',
                min: filters.min ? String(filters.min) : '',
                max: filters.max ? String(filters.max) : '',
                beds: filters.beds ? String(filters.beds) : '',
                property_type: filters.property_type ?? '',
            }).filter(([, v]) => v !== ''),
        ).toString();

    const tabs = [
        { label: 'Buy', href: '/properties', active: !rent && !filters.sold },
        { label: 'Rent', href: '/properties?type=rent', active: rent && !filters.sold },
        { label: 'Sold', href: '/properties?sold=1', active: filters.sold },
    ];

    return (
        <StorefrontLayout title={title}>
            <ListingSearch
                title={title}
                rent={rent}
                filters={filters}
                results={results}
                propertyTypes={propertyTypes}
                tabs={tabs}
                accent="sf-bg"
                suggestUrl="/suburb-suggestions"
                alertsUrl={!rent && !filters.sold ? alertsUrl : null}
                onSearch={(query) =>
                    router.get(
                        '/properties',
                        { ...query, ...(rent ? { type: 'rent' } : {}), ...(filters.sold ? { sold: '1' } : {}) },
                        { preserveScroll: true },
                    )
                }
            />
        </StorefrontLayout>
    );
}
