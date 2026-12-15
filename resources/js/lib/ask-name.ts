import { usePage } from '@inertiajs/react';

import { type SharedData } from '@/types';

/**
 * "Ask <brand>": the one name for the AI assistant everywhere (back office, website and HQ). The brand comes from
 * the server (.env), so a rename needs no code change. Safe outside Inertia (component tests).
 */
export function useAskName(): string {
    try {
        const name = usePage<SharedData>().props.name ?? '';

        return name ? `Ask ${name}` : 'Ask';
    } catch {
        return 'Ask';
    }
}
