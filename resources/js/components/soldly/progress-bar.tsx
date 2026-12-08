interface ProgressBarProps {
    value: number;
    label: string;
    tone?: 'green' | 'orange';
}

export function ProgressBar({ value, label, tone = 'green' }: ProgressBarProps) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuenow={clamped}
            aria-valuemin={0}
            aria-valuemax={100}
            className="bg-tone-gray-bg h-2 overflow-hidden rounded-full"
        >
            <div className={`h-full rounded-full ${tone === 'green' ? 'bg-brand-green' : 'bg-brand-orange'}`} style={{ width: `${clamped}%` }} />
        </div>
    );
}
