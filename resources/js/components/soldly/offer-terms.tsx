import { Plus, X } from 'lucide-react';

import InputError from '@/components/input-error';

export type OfferCondition = {
    type: string;
    days?: number | string | null;
    lender?: string | null;
    details?: string | null;
};

export type OfferTermsData = {
    price: string;
    deposit: string;
    deposit_percent: string;
    settlement_days: string;
    conditions: OfferCondition[];
    inclusions: string;
    exclusions: string;
    buyer_names: string[];
    conveyancer: string;
    message: string;
    open_until: string;
};

/** Terms as shown back to people: what the server sends for each version. */
export interface PresentedTerms {
    number: number;
    price: number;
    price_text: string;
    deposit: number | null;
    deposit_percent: number | null;
    deposit_text: string | null;
    settlement_days: number | null;
    conditions: OfferCondition[];
    conditions_text: string;
    inclusions: string | null;
    exclusions: string | null;
    buyer_names: string[];
    conveyancer: string | null;
    message: string | null;
    open_until: string | null;
    made_by: string;
    at: string;
}

export const emptyTerms: OfferTermsData = {
    price: '',
    deposit: '',
    deposit_percent: '',
    settlement_days: '',
    conditions: [],
    inclusions: '',
    exclusions: '',
    buyer_names: [''],
    conveyancer: '',
    message: '',
    open_until: '',
};

/** Form values from a version, for updating or countering it. */
export function termsFrom(v: PresentedTerms | null | undefined): OfferTermsData {
    if (!v) return emptyTerms;
    return {
        price: String(v.price),
        deposit: v.deposit !== null ? String(v.deposit) : '',
        deposit_percent: v.deposit_percent !== null ? String(v.deposit_percent) : '',
        settlement_days: v.settlement_days !== null ? String(v.settlement_days) : '',
        conditions: v.conditions,
        inclusions: v.inclusions ?? '',
        exclusions: v.exclusions ?? '',
        buyer_names: v.buyer_names.length > 0 ? v.buyer_names : [''],
        conveyancer: v.conveyancer ?? '',
        message: '',
        open_until: '',
    };
}

export const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const label = 'block text-sm font-medium';

interface Props<T extends OfferTermsData> {
    data: T;
    setData: <K extends keyof T>(key: K, value: T[K]) => void;
    errors: Partial<Record<string, string>>;
    conditions: Record<string, string>;
    /** Buyer-facing forms ask for names and a conveyancer; counters don't. */
    buyerDetails?: boolean;
}

/** Price and terms of an offer: used by buyers, by sellers and agents entering an offer, and for counters. */
export function OfferTermsFields<T extends OfferTermsData>({ data, setData, errors, conditions, buyerDetails = true }: Props<T>) {
    const setCondition = (i: number, patch: Partial<OfferCondition>) =>
        setData('conditions' as keyof T, data.conditions.map((c, j) => (j === i ? { ...c, ...patch } : c)) as T[keyof T]);

    return (
        <div className="grid gap-4">
            <label className={label}>
                Offer price ($)
                <input
                    className={field}
                    inputMode="numeric"
                    autoComplete="off"
                    value={data.price}
                    onChange={(e) => setData('price' as keyof T, e.target.value.replace(/[^0-9]/g, '') as T[keyof T])}
                    aria-describedby="price-error"
                />
                <InputError id="price-error" message={errors.price} />
            </label>
            <div className="grid grid-cols-2 gap-3">
                <label className={label}>
                    Deposit ($)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={data.deposit}
                        onChange={(e) => setData('deposit' as keyof T, e.target.value.replace(/[^0-9]/g, '') as T[keyof T])}
                    />
                    <InputError message={errors.deposit} />
                </label>
                <label className={label}>
                    or deposit (%)
                    <input
                        className={field}
                        inputMode="decimal"
                        value={data.deposit_percent}
                        onChange={(e) => setData('deposit_percent' as keyof T, e.target.value.replace(/[^0-9.]/g, '') as T[keyof T])}
                    />
                    <InputError message={errors.deposit_percent} />
                </label>
            </div>
            <label className={label}>
                Settlement (days after the contract)
                <input
                    className={field}
                    inputMode="numeric"
                    placeholder="e.g. 30, 60 or 90"
                    value={data.settlement_days}
                    onChange={(e) => setData('settlement_days' as keyof T, e.target.value.replace(/[^0-9]/g, '') as T[keyof T])}
                />
                <InputError message={errors.settlement_days} />
            </label>

            <fieldset className="grid gap-2">
                <legend className="text-sm font-medium">Conditions</legend>
                {data.conditions.length === 0 && <p className="text-brand-muted text-sm">No conditions: an unconditional offer.</p>}
                {data.conditions.map((c, i) => (
                    <div key={i} className="border-brand-line grid gap-2 rounded-xl border p-3">
                        <div className="flex items-center gap-2">
                            <label className="sr-only" htmlFor={`condition-${i}`}>
                                Condition {i + 1}
                            </label>
                            <select
                                id={`condition-${i}`}
                                className={field}
                                value={c.type}
                                onChange={(e) => setCondition(i, { type: e.target.value })}
                            >
                                {Object.entries(conditions).map(([key, text]) => (
                                    <option key={key} value={key}>
                                        {text}
                                    </option>
                                ))}
                            </select>
                            <button
                                type="button"
                                className="text-brand-muted rounded p-2"
                                aria-label={`Remove condition ${i + 1}`}
                                onClick={() => setData('conditions' as keyof T, data.conditions.filter((_, j) => j !== i) as T[keyof T])}
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <label className="text-xs font-medium">
                                Days
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={c.days ?? ''}
                                    onChange={(e) => setCondition(i, { days: e.target.value.replace(/[^0-9]/g, '') })}
                                />
                            </label>
                            {c.type === 'finance' ? (
                                <label className="text-xs font-medium">
                                    Lender
                                    <input className={field} value={c.lender ?? ''} onChange={(e) => setCondition(i, { lender: e.target.value })} />
                                </label>
                            ) : (
                                <label className="text-xs font-medium">
                                    Details
                                    <input className={field} value={c.details ?? ''} onChange={(e) => setCondition(i, { details: e.target.value })} />
                                </label>
                            )}
                        </div>
                    </div>
                ))}
                <button
                    type="button"
                    className="text-brand-green inline-flex items-center gap-1 justify-self-start text-sm font-semibold"
                    onClick={() => setData('conditions' as keyof T, [...data.conditions, { type: 'finance', days: '21' }] as T[keyof T])}
                >
                    <Plus className="size-4" aria-hidden /> Add a condition
                </button>
                <InputError message={errors.conditions} />
            </fieldset>

            <div className="grid gap-3 sm:grid-cols-2">
                <label className={label}>
                    Included in the sale (optional)
                    <textarea
                        rows={2}
                        className={field}
                        value={data.inclusions}
                        onChange={(e) => setData('inclusions' as keyof T, e.target.value as T[keyof T])}
                    />
                </label>
                <label className={label}>
                    Left out (optional)
                    <textarea
                        rows={2}
                        className={field}
                        value={data.exclusions}
                        onChange={(e) => setData('exclusions' as keyof T, e.target.value as T[keyof T])}
                    />
                </label>
            </div>

            {buyerDetails && (
                <>
                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Buyers' names as they will appear on the contract</legend>
                        {data.buyer_names.map((n, i) => (
                            <input
                                key={i}
                                className={field}
                                aria-label={`Buyer ${i + 1} full name`}
                                value={n}
                                onChange={(e) =>
                                    setData('buyer_names' as keyof T, data.buyer_names.map((x, j) => (j === i ? e.target.value : x)) as T[keyof T])
                                }
                            />
                        ))}
                        {data.buyer_names.length < 4 && (
                            <button
                                type="button"
                                className="text-brand-green inline-flex items-center gap-1 justify-self-start text-sm font-semibold"
                                onClick={() => setData('buyer_names' as keyof T, [...data.buyer_names, ''] as T[keyof T])}
                            >
                                <Plus className="size-4" aria-hidden /> Add another buyer
                            </button>
                        )}
                    </fieldset>
                    <label className={label}>
                        Your conveyancer or solicitor (optional)
                        <input
                            className={field}
                            value={data.conveyancer}
                            onChange={(e) => setData('conveyancer' as keyof T, e.target.value as T[keyof T])}
                        />
                    </label>
                </>
            )}
            <label className={label}>
                Open until (optional)
                <input
                    type="datetime-local"
                    className={field}
                    value={data.open_until}
                    onChange={(e) => setData('open_until' as keyof T, e.target.value as T[keyof T])}
                />
                <InputError message={errors.open_until} />
            </label>
            <label className={label}>
                Message (optional)
                <textarea
                    rows={3}
                    className={field}
                    value={data.message}
                    onChange={(e) => setData('message' as keyof T, e.target.value as T[keyof T])}
                />
            </label>
        </div>
    );
}

/** One version of an offer, read-only. */
export function TermsSummary({ terms }: { terms: PresentedTerms }) {
    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt className="text-brand-muted">Price</dt>
            <dd className="font-semibold">{terms.price_text}</dd>
            {terms.deposit_text && (
                <>
                    <dt className="text-brand-muted">Deposit</dt>
                    <dd>{terms.deposit_text}</dd>
                </>
            )}
            {terms.settlement_days !== null && (
                <>
                    <dt className="text-brand-muted">Settlement</dt>
                    <dd>{terms.settlement_days} days</dd>
                </>
            )}
            <dt className="text-brand-muted">Conditions</dt>
            <dd>{terms.conditions_text}</dd>
            {terms.inclusions && (
                <>
                    <dt className="text-brand-muted">Included</dt>
                    <dd>{terms.inclusions}</dd>
                </>
            )}
            {terms.exclusions && (
                <>
                    <dt className="text-brand-muted">Left out</dt>
                    <dd>{terms.exclusions}</dd>
                </>
            )}
            {terms.open_until && (
                <>
                    <dt className="text-brand-muted">Open until</dt>
                    <dd>
                        {new Date(terms.open_until).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}
                    </dd>
                </>
            )}
            {terms.message && (
                <>
                    <dt className="text-brand-muted">Message</dt>
                    <dd className="whitespace-pre-wrap">{terms.message}</dd>
                </>
            )}
        </dl>
    );
}
