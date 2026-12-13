import { Bath, BedDouble, Car, Home } from 'lucide-react';

export interface PropertyCardData {
    id: string;
    url: string;
    address: string;
    suburb: string;
    headline: string | null;
    price: string;
    status: string;
    status_label: string;
    type: string;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    land: string | null;
    photo: string | null;
    photo_altered: boolean;
    /** Agency name or "Private seller" (main site search, Sprint 29.1). */
    listed_by?: string | null;
}

/** Beds, baths and cars with icons and words screen readers can read. */
export function KeyFacts({ beds, baths, cars, land }: Pick<PropertyCardData, 'beds' | 'baths' | 'cars' | 'land'>) {
    const items = [
        beds !== null && beds > 0 && { icon: BedDouble, text: `${beds} bed${beds === 1 ? '' : 's'}` },
        baths !== null && baths > 0 && { icon: Bath, text: `${baths} bath${baths === 1 ? '' : 's'}` },
        cars !== null && cars > 0 && { icon: Car, text: `${cars} car${cars === 1 ? '' : 's'}` },
        land !== null && { icon: Home, text: land },
    ].filter(Boolean) as { icon: typeof Home; text: string }[];

    return (
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
            {items.map(({ icon: Icon, text }) => (
                <li key={text} className="inline-flex items-center gap-1.5">
                    <Icon className="size-4" aria-hidden="true" /> {text}
                </li>
            ))}
        </ul>
    );
}

/** A listing in search results and on the storefront home. */
export function PropertyCard({ property }: { property: PropertyCardData }) {
    return (
        <article className="border-brand-line overflow-hidden rounded-2xl border bg-white">
            <a href={property.url} className="block">
                <div className="relative bg-gray-100">
                    {property.photo ? (
                        <img src={property.photo} alt="" loading="lazy" className="aspect-[4/3] w-full object-cover" />
                    ) : (
                        <div className="aspect-[4/3] w-full" />
                    )}
                    {property.status !== 'active' && (
                        <span className="bg-brand-ink absolute top-3 left-3 rounded-full px-3 py-1 text-xs font-semibold text-white">
                            {property.status_label}
                        </span>
                    )}
                    {property.photo_altered && (
                        <span className="absolute right-3 bottom-3 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold">
                            Digitally altered
                        </span>
                    )}
                </div>
                <div className="space-y-1.5 p-4">
                    <p className="text-lg font-bold">{property.price}</p>
                    <h3 className="font-semibold">{property.address}</h3>
                    <p className="text-brand-muted text-sm">{property.type}</p>
                    {property.listed_by && <p className="text-brand-muted text-sm">Listed by {property.listed_by}</p>}
                    <KeyFacts beds={property.beds} baths={property.baths} cars={property.cars} land={property.land} />
                </div>
            </a>
        </article>
    );
}
