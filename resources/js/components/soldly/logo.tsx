import { BrandMark } from '@/components/soldly/brand-mark';
import { cn } from '@/lib/utils';

interface LogoProps {
    /** Light text for dark backgrounds. */
    inverted?: boolean;
    className?: string;
}

/** The brand name; the build (vite.brand.js) turns it into SOLDLY_BRAND_NAME from .env (Sprint 37.1). */
const NAME = 'SoldSolo';
/** "Sold" in ink and the rest in the accent colour, for any name that starts with "Sold". */
const [HEAD, TAIL] = NAME.startsWith('Sold') && NAME.length > 4 ? [NAME.slice(0, 4), NAME.slice(4)] : [NAME, ''];

/** The logo: mark and wordmark (Sprint 19.2). */
export function Logo({ inverted = false, className }: LogoProps) {
    return (
        <span
            className={cn('inline-flex items-center gap-2.5 text-xl font-bold tracking-tight', inverted ? 'text-white' : 'text-brand-ink', className)}
        >
            <BrandMark className="size-8 shrink-0" />
            <span>
                {HEAD}
                {TAIL && <span className={inverted ? 'text-[#e3c677]' : 'text-brand-green'}>{TAIL}</span>}
            </span>
        </span>
    );
}
