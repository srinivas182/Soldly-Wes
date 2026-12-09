import { usePage } from '@inertiajs/react';

import { type SharedData } from '@/types';

/** The flash "status" message from the last action, announced to screen readers. */
export function FlashStatus() {
    const { flash } = usePage<SharedData & { flash: { status?: unknown } }>().props;

    if (typeof flash.status !== 'string' || flash.status === '') {
        return null;
    }

    return (
        <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
            {flash.status}
        </p>
    );
}
