/**
 * The last error on the page, so "Report a problem" can include it (Sprint 35.1). Only the
 * message is kept; the server strips emails, long numbers and tokens before storing it.
 */
let last: string | null = null;

export function watchErrors(): void {
    if (typeof window === 'undefined') return;
    window.addEventListener('error', (e) => {
        last = String(e.message || '').slice(0, 500) || last;
    });
    window.addEventListener('unhandledrejection', (e) => {
        const reason = e.reason instanceof Error ? e.reason.message : String(e.reason ?? '');
        last = reason.slice(0, 500) || last;
    });
}

export function lastError(): string | null {
    return last;
}
