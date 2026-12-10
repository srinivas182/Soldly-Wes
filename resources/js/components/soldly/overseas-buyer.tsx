import { useEffect, useState } from 'react';

export type Money = { aud: number; currency: string; rates: Record<string, number>; foreign_buyers: boolean };

const KEY = 'soldly:currency';

/** Roughly what an AUD price is in another currency, rounded for display. */
export function convert(aud: number, rate: number): number {
    const value = aud * rate;
    const step = value >= 1_000_000 ? 1000 : 100;

    return Math.round(value / step) * step;
}

/** The price in the buyer's own currency, at the Reserve Bank's latest rate. The AUD price stays the real one (Sprint 18.5). */
export function CurrencyPrice({ money }: { money: Money }) {
    const [currency, setCurrency] = useState('');
    useEffect(() => {
        try {
            setCurrency(window.localStorage.getItem(KEY) ?? '');
        } catch {
            // storage unavailable: no remembered choice
        }
    }, []);
    const choose = (c: string) => {
        setCurrency(c);
        try {
            window.localStorage.setItem(KEY, c);
        } catch {
            // ignore
        }
    };
    if (money.aud <= 0) {
        return null;
    }
    const rate = money.rates[currency];

    return (
        <div className="text-sm">
            <label className="text-brand-muted">
                See the price in{' '}
                <select className="border-brand-line rounded-lg border bg-white px-2 py-1" value={currency} onChange={(e) => choose(e.target.value)}>
                    <option value="">Australian dollars</option>
                    {Object.keys(money.rates).map((c) => (
                        <option key={c} value={c}>
                            {c}
                        </option>
                    ))}
                </select>
            </label>
            {rate !== undefined && (
                <p className="mt-1">
                    About {new Intl.NumberFormat('en-AU', { style: 'currency', currency, maximumFractionDigits: 0 }).format(convert(money.aud, rate))}{' '}
                    at today’s Reserve Bank rate. The Australian dollar price is the real one.
                </p>
            )}
            {currency !== '' && !money.foreign_buyers && (
                <p className="text-brand-muted mt-1">
                    Buying from overseas? Foreign buyers generally can’t buy established homes in Australia until 30 June 2029.
                </p>
            )}
        </div>
    );
}

/** Links to read the listing in another language, when an approved translation exists. */
export function LanguageLinks({
    languages,
    available,
    current,
}: {
    languages: Record<string, { name: string; native: string }>;
    available: string[];
    current: string | null;
}) {
    if (available.length === 0) {
        return null;
    }

    return (
        <nav aria-label="Read in another language" className="flex flex-wrap gap-3 text-sm">
            {current !== null && (
                <a href="?" className="underline">
                    English
                </a>
            )}
            {available
                .filter((code) => code !== current)
                .map((code) => (
                    <a key={code} href={`?lang=${code}`} lang={code} hrefLang={code} className="underline">
                        {languages[code]?.native ?? code}
                    </a>
                ))}
        </nav>
    );
}
