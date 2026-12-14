import { usePage } from '@inertiajs/react';

/**
 * The GST Soldly adds to its own prices, as a percentage (Sprint 38.4); 0 when none is added.
 * Outside an Inertia page (a component on its own in a test) there is no rate, so 0.
 */
export function useGstPercent(): number {
    try {
        return usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    } catch {
        return 0;
    }
}
