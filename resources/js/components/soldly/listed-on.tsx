import { Fragment, type ReactNode } from 'react';

/**
 * Where listings go, in the owner's order and in bold everywhere (Sprint 37.3, owner 14 December
 * 2026): socialrealestate.ai first, then realestate.com.au and Domain.
 */
export const LISTING_PLACES = [
    { key: 'sre', label: 'socialrealestate.ai' },
    { key: 'rea', label: 'realestate.com.au' },
    { key: 'domain', label: 'Domain' },
] as const;

/** "a, b and c" with each name in bold. */
function boldList(labels: string[]): ReactNode {
    return labels.map((label, i) => (
        <Fragment key={label}>
            {i > 0 && (i === labels.length - 1 ? ' and ' : ', ')}
            <strong className="font-semibold">{label}</strong>
        </Fragment>
    ));
}

/**
 * "Listed on socialrealestate.ai, realestate.com.au and Domain". Pass `channels` to show only the
 * places a package or listing really uses, still in this order.
 */
export function ListedOn({ channels, prefix = 'Listed on ' }: { channels?: string[] | null; prefix?: string }) {
    const labels = LISTING_PLACES.filter((p) => !channels || channels.includes(p.key)).map((p) => p.label);
    if (labels.length === 0) return null;

    return (
        <>
            {prefix}
            {boldList(labels)}
        </>
    );
}

/**
 * Text from lists (features, plans, packages): socialrealestate.ai, realestate.com.au and Domain
 * are always in bold (Sprint 37.3), and **this** is bold too.
 */
export function Rich({ text }: { text: string }) {
    const marked =
        text.replace(/\*\*/g, '').length === text.length ? text.replace(/(socialrealestate\.ai|realestate\.com\.au|\bDomain\b)/g, '**$1**') : text;
    const parts = marked.split(/\*\*(.+?)\*\*/g);

    return (
        <>
            {parts.map((part, i) =>
                i % 2 === 1 ? (
                    <strong key={i} className="font-semibold">
                        {part}
                    </strong>
                ) : (
                    <Fragment key={i}>{part}</Fragment>
                ),
            )}
        </>
    );
}
