import { Home } from 'lucide-react';

import { cn } from '@/lib/utils';

interface LogoProps {
    /** Light text for dark backgrounds. */
    inverted?: boolean;
    className?: string;
}

export function Logo({ inverted = false, className }: LogoProps) {
    return (
        <span className={cn('inline-flex items-center gap-2.5 text-xl font-bold', inverted ? 'text-white' : 'text-brand-ink', className)}>
            <span className="bg-brand-green inline-flex size-8 items-center justify-center rounded-lg text-white" aria-hidden="true">
                <Home className="size-[18px]" />
            </span>
            Soldly
        </span>
    );
}
