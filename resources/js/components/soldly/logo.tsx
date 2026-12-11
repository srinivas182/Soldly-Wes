import { BrandMark } from '@/components/soldly/brand-mark';
import { cn } from '@/lib/utils';

interface LogoProps {
    /** Light text for dark backgrounds. */
    inverted?: boolean;
    className?: string;
}

/** The SoldSolo logo: mark and wordmark (Sprint 19.2). */
export function Logo({ inverted = false, className }: LogoProps) {
    return (
        <span
            className={cn('inline-flex items-center gap-2.5 text-xl font-bold tracking-tight', inverted ? 'text-white' : 'text-brand-ink', className)}
        >
            <BrandMark className="size-8 shrink-0" />
            <span>
                Sold<span className={inverted ? 'text-[#e3c677]' : 'text-brand-green'}>Solo</span>
            </span>
        </span>
    );
}
