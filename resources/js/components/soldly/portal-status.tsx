import { AlertTriangle, ExternalLink, Info } from 'lucide-react';

export interface PortalProblem {
    key: string;
    message: string;
    fix: string | null;
    blocks: boolean;
}

export interface PortalRow {
    key: string;
    name: string;
    status: string;
    label: string;
    ad_url: string | null;
    last_sent_at?: string | null;
    problems?: PortalProblem[];
}

const tone: Record<string, string> = {
    live: 'bg-tone-green-bg text-tone-green-fg',
    rejected: 'bg-tone-red-bg text-tone-red-fg',
    on_hold: 'bg-tone-orange-bg text-tone-orange-fg',
    queued: 'bg-tone-blue-bg text-tone-blue-fg',
    sending: 'bg-tone-blue-bg text-tone-blue-fg',
    draft: 'bg-tone-orange-bg text-tone-orange-fg', // Sprint 63.1: on socialrealestate.ai, waiting for a package
};

/** A portal's status as a small coloured label. */
export function PortalChip({ portal }: { portal: PortalRow }) {
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${tone[portal.status] ?? 'bg-gray-100 text-gray-700'}`}
        >
            {portal.name}: {portal.label}
        </span>
    );
}

/**
 * Where the listing stands on each portal, with anything a portal would reject explained in
 * plain words and a button to the part of the studio that fixes it.
 */
export function PortalStatusPanel({ portals, onFix }: { portals: PortalRow[]; onFix?: (section: string) => void }) {
    if (portals.length === 0) {
        return null;
    }
    // The same problem often applies to every portal: show it once.
    const seen = new Set<string>();
    const problems: (PortalProblem & { portals: string[] })[] = [];
    for (const portal of portals) {
        for (const problem of portal.problems ?? []) {
            const id = problem.key === 'portal_error' ? `${portal.key}:${problem.message}` : problem.key;
            const existing = problems.find((p) => p.key + p.message === problem.key + problem.message);
            if (existing) {
                existing.portals.push(portal.name);
            } else if (!seen.has(id)) {
                seen.add(id);
                problems.push({ ...problem, portals: [portal.name] });
            }
        }
    }

    return (
        <section aria-labelledby="portals-title" className="border-brand-line rounded-2xl border bg-white p-4">
            <h3 id="portals-title" className="font-semibold">
                Portals
            </h3>
            <ul className="mt-2 flex flex-wrap gap-2" aria-label="Status on each portal">
                {portals.map((portal) => (
                    <li key={portal.key} className="flex items-center gap-1">
                        <PortalChip portal={portal} />
                        {portal.ad_url && (
                            <a
                                href={portal.ad_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex"
                                aria-label={`See the ad on ${portal.name} (opens in a new tab)`}
                            >
                                <ExternalLink className="size-3.5" aria-hidden="true" />
                            </a>
                        )}
                    </li>
                ))}
            </ul>
            {problems.length > 0 && (
                <ul className="mt-3 space-y-2 text-sm">
                    {problems.map((problem) => (
                        <li
                            key={problem.key + problem.message}
                            className={`flex gap-2 rounded-xl p-3 ${problem.blocks ? 'bg-tone-orange-bg text-tone-orange-fg' : 'bg-tone-blue-bg text-tone-blue-fg'}`}
                        >
                            {problem.blocks ? (
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            ) : (
                                <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            )}
                            <span className="flex-1">
                                {problem.message}
                                {problem.portals.length < portals.length && (
                                    <span className="block text-xs opacity-80">For {problem.portals.join(', ')}</span>
                                )}
                            </span>
                            {problem.fix && onFix && (
                                <button type="button" onClick={() => onFix(problem.fix as string)} className="shrink-0 font-semibold underline">
                                    Fix it
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
