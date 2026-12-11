import { type LucideIcon } from 'lucide-react';

interface KpiTileProps {
    label: string;
    icon?: LucideIcon;
    value: string | number;
    note?: string;
    trend?: 'up' | 'down' | 'neutral';
}

export function KpiTile({ label, value, note, trend = 'neutral', icon: Icon }: KpiTileProps) {
    const noteColour = trend === 'up' ? 'text-tone-green-fg' : trend === 'down' ? 'text-tone-red-fg' : 'text-brand-muted';

    return (
        <div className="border-brand-line rounded-2xl border bg-white p-5 shadow-[0_1px_2px_rgba(16,40,32,0.04)]">
            <div className="flex items-start justify-between gap-3">
                <p className="text-brand-muted text-sm">{label}</p>
                {Icon && (
                    <span className="bg-brand-green/10 text-brand-green inline-flex size-9 shrink-0 items-center justify-center rounded-xl">
                        <Icon className="size-[18px]" aria-hidden="true" />
                    </span>
                )}
            </div>
            <p className="mt-1 text-3xl font-bold tracking-tight">{value}</p>
            {note && <p className={`mt-0.5 text-xs font-semibold ${noteColour}`}>{note}</p>}
        </div>
    );
}
