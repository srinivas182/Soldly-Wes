/** Format whole dollars or cents as Australian currency for public pages. */
export function formatDollars(dollars: number): string {
    return new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD', maximumFractionDigits: 0 }).format(Math.round(dollars));
}

export function formatCents(cents: number): string {
    return formatDollars(cents / 100);
}

/** Cents as dollars and cents, for invoices and payments. */
export function formatCentsExact(cents: number): string {
    return new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD', minimumFractionDigits: 2 }).format(cents / 100);
}

/** Whole dollars as "$149", anything else with its cents, "$163.90" (Sprint 38.4: GST adds cents). */
export function formatPrice(cents: number): string {
    return cents % 100 === 0 ? formatCents(cents) : formatCentsExact(cents);
}
