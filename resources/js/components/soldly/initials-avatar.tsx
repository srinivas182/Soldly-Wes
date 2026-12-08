import { cn } from '@/lib/utils';

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

export function InitialsAvatar({ name, className }: { name: string; className?: string }) {
    return (
        <span
            className={cn(
                'bg-brand-mint text-brand-green inline-flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                className,
            )}
            aria-hidden="true"
        >
            {initials(name)}
        </span>
    );
}
