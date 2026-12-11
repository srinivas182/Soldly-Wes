/**
 * Formats and escapes the document title.
 *
 * Inertia's <Head> builds the <title> tag as an HTML string without escaping, on the server and
 * in the browser. Titles can contain text other people control (an agency's storefront name, an
 * address), so everything is escaped here, in the one place every title passes through.
 */
export function escapeHtml(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/** Storefront titles already end with the storefront's name; everything else gets SoldSolo's. */
export function pageTitle(title: string, appName = 'SoldSolo'): string {
    return escapeHtml(title.includes(' · ') ? title : `${title} · ${appName}`);
}
