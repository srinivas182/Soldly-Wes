/** The "Go independent" savings calculator (Sprint 35.7): pure sums, all amounts in dollars. */

export interface IndependentInputs {
    sales: number; // sales a year
    price: number; // average sale price
    rate: number; // commission, % of the sale price
    share: number; // the agent's share of commission today, %
    feesToday: number; // what they pay their agency or franchise a month today (desk fee, levies)
    costsOwn: number; // what running their own business would cost a month, apart from SoldSolo
    planMonthly: number; // the SoldSolo plan, a month
}

export const EXAMPLE: Omit<IndependentInputs, 'planMonthly'> = { sales: 20, price: 850_000, rate: 2.2, share: 50, feesToday: 0, costsOwn: 800 };

export interface IndependentResult {
    commission: number;
    keepToday: number;
    keepOwn: number;
    difference: number;
}

const clamp = (n: number, min: number, max: number) => (Number.isFinite(n) ? Math.min(Math.max(n, min), max) : min);

export function calculate(i: IndependentInputs): IndependentResult {
    const sales = clamp(i.sales, 0, 1000);
    const price = clamp(i.price, 0, 100_000_000);
    const rate = clamp(i.rate, 0, 10) / 100;
    const share = clamp(i.share, 0, 100) / 100;
    const commission = sales * price * rate;
    const keepToday = commission * share - clamp(i.feesToday, 0, 1_000_000) * 12;
    const keepOwn = commission - (clamp(i.planMonthly, 0, 1_000_000) + clamp(i.costsOwn, 0, 1_000_000)) * 12;

    return {
        commission: Math.round(commission),
        keepToday: Math.round(keepToday),
        keepOwn: Math.round(keepOwn),
        difference: Math.round(keepOwn - keepToday),
    };
}

const KEYS = ['sales', 'price', 'rate', 'share', 'feesToday', 'costsOwn'] as const;

/** The figures from a shared link, falling back to the example for anything missing or odd. */
export function fromQuery(search: string): Omit<IndependentInputs, 'planMonthly'> & { plan: string | null } {
    const q = new URLSearchParams(search);
    const out = { ...EXAMPLE };
    for (const k of KEYS) {
        const v = Number(q.get(k));
        if (q.has(k) && Number.isFinite(v) && v >= 0) out[k] = v;
    }

    return { ...out, plan: q.get('plan') };
}

export function toQuery(i: Omit<IndependentInputs, 'planMonthly'>, plan: string): string {
    const q = new URLSearchParams();
    for (const k of KEYS) q.set(k, String(i[k]));
    q.set('plan', plan);

    return q.toString();
}
