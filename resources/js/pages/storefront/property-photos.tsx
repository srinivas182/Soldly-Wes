import { ArrowLeft, Camera, FileText, LayoutPanelTop } from 'lucide-react';

import type { PagePhoto } from '@/components/soldly/listing-page';
import StorefrontLayout from '@/layouts/storefront-layout';

interface FloorPlan {
    id: number;
    src: string;
    pdf: boolean;
}

/**
 * Every photo and floor plan of a listing at full size, one under the other (Sprint 68.1). The listing page opens
 * it in a new tab from "All photos" and "Floor plan"; "#floor-plans" jumps straight to the plans.
 */
export default function PropertyPhotos({
    address,
    listingUrl,
    photos,
    floorPlans,
}: {
    address: string;
    listingUrl: string;
    photos: PagePhoto[];
    floorPlans: FloorPlan[];
}) {
    return (
        <StorefrontLayout title={`Photos: ${address}`} bot={false}>
            <div className="border-brand-line sticky top-0 z-10 border-b bg-white/95 backdrop-blur">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-6">
                    <a href={listingUrl} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline-offset-4 hover:underline">
                        <ArrowLeft className="size-4" aria-hidden="true" /> Back to the listing
                    </a>
                    <nav aria-label="On this page" className="ml-auto flex gap-2 text-sm font-semibold">
                        {photos.length > 0 && (
                            <a href="#photos" className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3">
                                <Camera className="size-4" aria-hidden="true" /> {photos.length} {photos.length === 1 ? 'photo' : 'photos'}
                            </a>
                        )}
                        {floorPlans.length > 0 && (
                            <a href="#floor-plans" className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3">
                                <LayoutPanelTop className="size-4" aria-hidden="true" />{' '}
                                {floorPlans.length === 1 ? 'Floor plan' : `${floorPlans.length} floor plans`}
                            </a>
                        )}
                    </nav>
                </div>
            </div>

            <div className="mx-auto max-w-5xl px-4 pt-6 pb-16 sm:px-6">
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">{address}</h1>

                {photos.length > 0 ? (
                    <section id="photos" aria-label="Photos" className="mt-6 scroll-mt-24 space-y-6">
                        {photos.map((photo, i) => (
                            <figure key={photo.id}>
                                <img
                                    src={photo.src}
                                    srcSet={photo.srcset}
                                    sizes="(min-width: 1024px) 976px, 100vw"
                                    alt={photo.alt}
                                    loading={i < 2 ? 'eager' : 'lazy'}
                                    className="w-full rounded-xl bg-gray-100"
                                />
                                <figcaption className="text-brand-muted mt-2 flex flex-wrap gap-x-3 text-sm">
                                    <span>
                                        Photo {i + 1} of {photos.length}
                                    </span>
                                    {photo.altered && <span className="font-semibold">Digitally altered</span>}
                                </figcaption>
                            </figure>
                        ))}
                    </section>
                ) : (
                    <p className="text-brand-muted mt-6">There are no photos of this home yet.</p>
                )}

                {floorPlans.length > 0 && (
                    <section id="floor-plans" aria-labelledby="floor-plans-title" className="mt-12 scroll-mt-24">
                        <h2 id="floor-plans-title" className="text-xl font-bold tracking-tight">
                            {floorPlans.length === 1 ? 'Floor plan' : 'Floor plans'}
                        </h2>
                        <div className="mt-4 space-y-6">
                            {floorPlans.map((plan, i) =>
                                plan.pdf ? (
                                    <div key={plan.id} className="border-brand-line overflow-hidden rounded-xl border bg-white">
                                        <object data={plan.src} type="application/pdf" className="h-[80vh] w-full" aria-label={`Floor plan ${i + 1}`}>
                                            <p className="p-4">This browser can't show the PDF here.</p>
                                        </object>
                                        <a
                                            href={plan.src}
                                            className="border-brand-line flex min-h-11 items-center gap-1.5 border-t px-4 font-semibold underline"
                                        >
                                            <FileText className="size-4" aria-hidden="true" /> Open floor plan {i + 1} (PDF)
                                        </a>
                                    </div>
                                ) : (
                                    <img
                                        key={plan.id}
                                        src={plan.src}
                                        alt={`Floor plan ${i + 1}`}
                                        loading="lazy"
                                        className="border-brand-line w-full rounded-xl border bg-white"
                                    />
                                ),
                            )}
                        </div>
                    </section>
                )}
            </div>
        </StorefrontLayout>
    );
}
