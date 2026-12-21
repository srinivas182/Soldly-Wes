import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { type SharedData } from '@/types';

/**
 * "Book a demo" (Sprint 52.4): HQ's booking page (GoHighLevel, Calendly) in a new tab when set in Admin → Plans and
 * pricing, otherwise our own demo page.
 */
export function DemoLink({ className, children }: { className?: string; children: ReactNode }) {
    const url = usePage<SharedData>().props.brand?.demoUrl ?? '/demo';

    if (/^https:\/\//.test(url)) {
        return (
            <a href={url} target="_blank" rel="noopener" className={className}>
                {children}
                <span className="sr-only"> (opens in a new tab)</span>
            </a>
        );
    }

    return (
        <Link href={url} className={className}>
            {children}
        </Link>
    );
}
