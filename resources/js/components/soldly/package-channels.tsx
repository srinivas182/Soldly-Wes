const LABELS: Record<string, string> = {
    website: 'our website',
    rea: 'realestate.com.au',
    domain: 'Domain',
    sre: 'socialrealestate.ai',
};

/** Where a package is published, shown to sellers on every package card (Sprint 30.2). */
export function PackageChannels({ channels, className = '' }: { channels?: string[] | null; className?: string }) {
    const shown = (channels ?? []).filter((c) => LABELS[c]);
    if (shown.length === 0) {
        return null;
    }
    return (
        <p className={`text-sm ${className}`}>
            <span className="font-medium">Listed on: </span>
            {shown.map((c) => LABELS[c]).join(', ')}
        </p>
    );
}
