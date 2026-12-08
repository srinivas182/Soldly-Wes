interface KpiTileProps {
    label: string;
    value: string | number;
    note?: string;
    trend?: 'up' | 'down' | 'neutral';
}

export function KpiTile({ label, value, note, trend = 'neutral' }: KpiTileProps) {
    const noteColour = trend === 'up' ? 'text-tone-green-fg' : trend === 'down' ? 'text-tone-red-fg' : 'text-brand-muted';

    return (
        <div className="border-brand-line rounded-2xl border bg-white p-5">
            <p className="text-brand-muted text-sm">{label}</p>
            <p className="mt-1 text-3xl font-bold tracking-tight">{value}</p>
            {note && <p className={`mt-0.5 text-xs font-semibold ${noteColour}`}>{note}</p>}
        </div>
    );
}
