import { router } from '@inertiajs/react';

import { ListingSearch, type ListingSearchFilters, type ListingSearchResults } from '@/components/soldly/listing-search';
import PlatformLayout from '@/layouts/platform-layout';

interface SearchProps {
    mode: 'buy' | 'rent' | 'sold';
    title: string;
    filters: ListingSearchFilters;
    results: ListingSearchResults;
    propertyTypes: Record<string, string>;
}

const intros: Record<SearchProps['mode'], string> = {
    buy: 'Homes for sale from local agencies and private sellers, in one search.',
    rent: 'Homes for rent from local agencies.',
    sold: 'Homes recently sold by local agencies and private sellers.',
};

/** Buy, Rent and Sold on the main site: every participating agency's and private seller's homes (Sprint 29.1). */
export default function Search({ mode, title, filters, results, propertyTypes }: SearchProps) {
    const tabs = (['buy', 'rent', 'sold'] as const).map((m) => ({
        label: m === 'buy' ? 'Buy' : m === 'rent' ? 'Rent' : 'Sold',
        href: `/${m}`,
        active: m === mode,
    }));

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
                sellerFilter={mode !== 'rent'}
                onSearch={(query) => router.get(`/${mode}`, query, { preserveScroll: true })}
            />
        </PlatformLayout>
    );
}
