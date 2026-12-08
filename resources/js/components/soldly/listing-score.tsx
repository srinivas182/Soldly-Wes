import { cn } from '@/lib/utils';

export interface ScoreResult {
    score: number;
    parts: { key: string; label: string; points: number; max: number; tip: string | null }[];
    next: { tip: string; gain: number } | null;
}

/** The Listing Score as a ring with the number in the middle. */
export function ScoreRing({ score, size = 'md' }: { score: number; size?: 'sm' | 'md' }) {
    const colour = score >= 80 ? 'var(--color-brand-green, #1F5C4A)' : score >= 50 ? '#B45309' : '#B91C1C';
    const px = size === 'sm' ? 40 : 64;
    return (
        <span
            role="img"
            aria-label={`Listing Score ${score} out of 100`}
            className={cn('relative inline-flex shrink-0 items-center justify-center rounded-full font-bold', size === 'sm' ? 'text-sm' : 'text-xl')}
            style={{ width: px, height: px, background: `conic-gradient(${colour} ${score * 3.6}deg, #E5E7EB 0deg)` }}
        >
            <span className="absolute inset-1 rounded-full bg-white" aria-hidden="true" />
            <span className="relative" aria-hidden="true">
                {score}
            </span>
        </span>
    );
}

/** Score, the next best fix, and the breakdown. */
export function ListingScorePanel({ result, showParts = false }: { result: ScoreResult; showParts?: boolean }) {
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex items-center gap-4">
                <ScoreRing score={result.score} />
                <div>
                    <p className="font-semibold">Listing Score</p>
                    {result.next ? (
                        <p className="text-sm">
                            Next: {result.next.tip} <span className="text-brand-green font-semibold">+{result.next.gain}</span>
                        </p>
                    ) : (
                        <p className="text-sm">Everything buyers look for is here.</p>
                    )}
                </div>
            </div>
            {showParts && (
                <ul className="mt-4 space-y-2">
                    {result.parts.map((p) => (
                        <li key={p.key}>
                            <div className="flex justify-between text-sm">
                                <span>{p.label}</span>
                                <span className="font-medium">
                                    {p.points} of {p.max}
                                </span>
                            </div>
                            <div className="mt-1 h-2 rounded-full bg-gray-200" aria-hidden="true">
                                <div className="bg-brand-green h-2 rounded-full" style={{ width: `${(p.points / p.max) * 100}%` }} />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
