/** POST JSON to Laravel with the XSRF cookie (Sprint 35.3). */
export function csrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export async function postJson<T>(url: string, body: Record<string, unknown>): Promise<T> {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!res.ok) {
        const data = (await res.json().catch(() => ({}))) as { message?: string; errors?: Record<string, string[]> };
        throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'Something went wrong. Try again.');
    }
    return (await res.json()) as T;
}
