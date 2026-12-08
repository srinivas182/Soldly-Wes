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
