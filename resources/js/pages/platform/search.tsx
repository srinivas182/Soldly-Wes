import { router } from '@inertiajs/react';

import { ListingSearch, type ListingSearchFilters, type ListingSearchResults } from '@/components/soldly/listing-search';
import PlatformLayout from '@/layouts/platform-layout';

interface SearchProps {
    mode: 'buy' | 'rent' | 'sold';
    title: string;
    filters: ListingSearchFilters;
    results: ListingSearchResults;
    propertyTypes: Record<string, string>;
    /** Home alerts on SoldSolo's own storefront, which cover every home (Buy only). */
    alertsUrl: string | null;
}

const intros: Record<SearchProps['mode'], string> = {
    buy: 'Homes for sale from local agencies and private sellers, in one search.',
    rent: 'Homes for rent from local agencies and private landlords, in one search.',
    sold: 'Homes recently sold by local agencies and private sellers.',
};

/** Buy, Rent and Sold on the main site: every participating agency's and private seller's homes (Sprint 29.1). */
export default function Search({ mode, title, filters, results, propertyTypes, alertsUrl }: SearchProps) {
    const tabs = (['buy', 'rent', 'sold'] as const).map((m) => ({
        label: m === 'buy' ? 'Buy' : m === 'rent' ? 'Rent' : 'Sold',
        href: `/${m}`,
        active: m === mode,
    }));

    // "Save this search" opens the alert form with these filters filled in.
    const alerts = alertsUrl
        ? `${alertsUrl}?${new URLSearchParams(
              Object.entries({
                  suburb_name: filters.suburb ?? '',
                  min: filters.min ? String(filters.min) : '',
                  max: filters.max ? String(filters.max) : '',
                  beds: filters.beds ? String(filters.beds) : '',
                  property_type: filters.property_type ?? '',
              }).filter(([, v]) => v !== ''),
          ).toString()}`
        : null;

    return (
        <PlatformLayout title={title}>
            <ListingSearch
                title={title}
                intro={intros[mode]}
                rent={mode === 'rent'}
                filters={filters}
                results={results}
                propertyTypes={propertyTypes}
                tabs={tabs}
                accent="bg-brand-ink text-white"
                suggestUrl="/suggest/suburbs"
                sellerFilter
                alertsUrl={alerts}
                onSearch={(query) => router.get(`/${mode}`, query, { preserveScroll: true })}
            />
        </PlatformLayout>
    );
}
