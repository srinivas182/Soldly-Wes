export interface Demand {
    count: number | null;
    strong?: number | null;
    partial?: number | null;
    threshold: number;
    hint?: { price: number; extra: number } | null;
}

const money = (n: number) => (n >= 1_000_000 ? `$${(n / 1_000_000).toFixed(2).replace(/\.?0+$/, '')}m` : `$${Math.round(n / 1000)}k`);

/**
 * Real buyer demand from scored matching: counts only, never fewer than the threshold, never who.
 * Used on the estimate, the seller's dashboard and listing, and agency views.
 */
export function DemandSummary({ demand, subject = 'a home like this', listed = false }: { demand: Demand; subject?: string; listed?: boolean }) {
    if (demand.count === null) {
        return (
            <p>
                Fewer than {demand.threshold} buyers match {subject} so far.{' '}
                {listed
                    ? 'As more buyers sign up, the ones who match are told about it.'
                    : "We're gathering more, and matching buyers are told when it lists."}
            </p>
        );
    }
    const parts = [
        demand.strong != null ? `${demand.strong} match closely` : null,
        demand.partial != null ? `${demand.partial} match partly` : null,
    ].filter((p): p is string => p !== null);

    return (
        <div>
            <p>
                <span className="text-2xl font-bold">{demand.count} buyers</span> are looking for {subject}.
            </p>
            {parts.length > 0 && <p className="text-brand-muted text-sm">{parts.join(', ')}.</p>}
            {demand.hint && (
                <p className="mt-1 text-sm">
                    {demand.hint.extra} more buyers match if the price guide starts at {money(demand.hint.price)}.
                </p>
            )}
        </div>
    );
}
