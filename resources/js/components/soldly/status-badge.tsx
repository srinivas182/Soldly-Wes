import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

export type Tone = 'green' | 'orange' | 'red' | 'gray' | 'blue' | 'purple';

const toneClasses: Record<Tone, string> = {
    green: 'bg-tone-green-bg text-tone-green-fg',
    orange: 'bg-tone-orange-bg text-tone-orange-fg',
    red: 'bg-tone-red-bg text-tone-red-fg',
    gray: 'bg-tone-gray-bg text-tone-gray-fg',
    blue: 'bg-tone-blue-bg text-tone-blue-fg',
    purple: 'bg-tone-purple-bg text-tone-purple-fg',
};

/** Listing status (ListingStatus enum values) to colour. */
export const listingStatusTone: Record<string, Tone> = {
    draft: 'orange',
    pending_approval: 'purple',
    active: 'green',
    under_offer: 'blue',
    sold: 'gray',
    leased: 'gray',
    off_market: 'gray',
    withdrawn: 'gray',
    archived: 'gray',
};

/** Portal status (PortalListingStatus enum values) to colour. */
export const portalStatusTone: Record<string, Tone> = {
    live: 'green',
    on_hold: 'orange',
    queued: 'blue',
    sending: 'blue',
    rejected: 'red',
    removed: 'gray',
    not_selected: 'gray',
};

interface StatusBadgeProps {
    tone?: Tone;
    children: ReactNode;
    className?: string;
}

export function StatusBadge({ tone = 'gray', children, className }: StatusBadgeProps) {
    return (
        <span
            data-tone={tone}
            className={cn(
                'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                toneClasses[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}
