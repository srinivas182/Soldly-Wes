import { Fragment } from 'react';

const LABELS: Record<string, string> = {
    sre: 'socialrealestate.ai',
    rea: 'realestate.com.au',
    domain: 'Domain',
    website: 'our website',
};

/** socialrealestate.ai first, then realestate.com.au, Domain and the website (Sprint 37.3). */
const ORDER = ['sre', 'rea', 'domain', 'website'];

/** Where a package is published, shown to sellers on every package card (Sprint 30.2); portals in bold (Sprint 37.3). */
export function PackageChannels({ channels, className = '' }: { channels?: string[] | null; className?: string }) {
    const shown = ORDER.filter((c) => (channels ?? []).includes(c));
    if (shown.length === 0) {
        return null;
    }
    return (
        <p className={`text-sm ${className}`}>
            <span className="font-medium">Listed on: </span>
            {shown.map((c, i) => (
                <Fragment key={c}>
                    {i > 0 && ', '}
                    {c === 'website' ? LABELS[c] : <strong className="font-semibold">{LABELS[c]}</strong>}
                </Fragment>
            ))}
        </p>
    );
}
