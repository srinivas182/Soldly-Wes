import { usePage } from '@inertiajs/react';

import { BrandMark } from '@/components/soldly/brand-mark';
import { type SharedData } from '@/types';

/** Logo in the back-office sidebar (Sprint 19.2). */
export default function AppLogo() {
    const { name } = usePage<SharedData>().props;

    return (
        <>
            <BrandMark className="size-8 shrink-0" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">{name || 'SoldSolo'}</span>
            </div>
        </>
    );
}
