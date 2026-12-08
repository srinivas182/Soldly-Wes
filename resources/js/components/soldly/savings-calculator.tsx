import { useId, useState } from 'react';

import { formatCents, formatDollars } from '@/lib/money';

interface SavingsCalculatorProps {
    /** Typical agent commission, for example 0.025 for 2.5%. */
    commissionRate: number;
    defaultPrice: number;
    packageName: string | null;
    packagePriceCents: number | null;
}

const MIN = 200_000;
const MAX = 5_000_000;
const STEP = 10_000;

export function savings(price: number, rate: number, packageCents: number | null): { commission: number; keep: number } {
    const commission = Math.round(price * rate);
    const keep = Math.max(0, commission - Math.round((packageCents ?? 0) / 100));

    return { commission, keep };
}

/** "How much could you keep?" Commission compared with a fixed-price package. */
export function SavingsCalculator({ commissionRate, defaultPrice, packageName, packagePriceCents }: SavingsCalculatorProps) {
    const id = useId();
    const [price, setPrice] = useState(Math.min(MAX, Math.max(MIN, defaultPrice)));
    const { commission, keep } = savings(price, commissionRate, packagePriceCents);
    const percent = Math.round(commissionRate * 1000) / 10;

    return (
        <div className="border-brand-line rounded-3xl border bg-white p-6 sm:p-8">
            <h2 className="text-2xl font-bold">How much could you keep?</h2>
            <label htmlFor={`${id}-price`} className="mt-5 flex items-baseline justify-between gap-3 font-medium">
                Expected sale price
                <span className="text-xl font-bold">{formatDollars(price)}</span>
            </label>
            <input
                id={`${id}-price`}
                type="range"
                min={MIN}
                max={MAX}
                step={STEP}
                value={price}
                onChange={(e) => setPrice(Number(e.target.value))}
                aria-valuetext={formatDollars(price)}
                className="sf-accent mt-3 w-full"
            />
            <div className="mt-6 grid grid-cols-2 gap-3" aria-live="polite">
                <div className="bg-brand-cream rounded-2xl p-4">
                    <p className="text-brand-muted text-sm">Typical commission ({percent}%)</p>
                    <p className="text-2xl font-bold">{formatDollars(commission)}</p>
                </div>
                <div className="bg-tone-green-bg rounded-2xl p-4">
                    <p className="text-tone-green-fg text-sm">You keep</p>
                    <p className="text-tone-green-fg text-2xl font-bold">{formatDollars(keep)}</p>
                </div>
            </div>
            <p className="text-brand-muted mt-4 text-sm">
                Compared with a {percent}% agent commission
                {packageName && packagePriceCents !== null ? ` and our ${packageName} package (${formatCents(packagePriceCents)})` : ''}. Your agent's
                rate may differ.
            </p>
        </div>
    );
}
