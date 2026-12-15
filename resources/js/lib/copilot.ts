/** Calls the copilot's JSON endpoints (Sprint 14.5). Throws an Error with a plain message on failure. */
export type CopilotArea = 'agent' | 'agency';

export interface CopilotSource {
    type: string;
    label: string;
    href: string | null;
}

export interface CopilotResult {
    id: number;
    feature: string;
    status: 'done' | 'transcribing' | 'failed';
    answer: string | null;
    sources: CopilotSource[];
    json: Record<string, unknown> | null;
    top: { title: string; why: string | null; href: string | null; label: string | null }[] | null;
    appointments: { at: string; kind: string; title: string; brief: string }[] | null;
    figures_replaced: number;
    counted: boolean;
}

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

export async function copilot<T = Record<string, unknown>>(
    area: CopilotArea,
    path: string,
    options: { method?: string; body?: object | FormData } = {},
): Promise<T> {
    const isForm = typeof FormData !== 'undefined' && options.body instanceof FormData;
    let response: Response;
    try {
        response = await fetch(`/${area}/copilot${path}`, {
            method: options.method ?? (options.body ? 'POST' : 'GET'),
            headers: {
                ...(isForm || !options.body ? {} : { 'Content-Type': 'application/json' }),
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: options.body ? (isForm ? (options.body as FormData) : JSON.stringify(options.body)) : undefined,
        });
    } catch {
        throw new Error('Couldn’t reach the AI assistant. Check your connection and try again.');
    }
    const json = await response.json().catch(() => ({}));
    if (!response.ok) {
        if (response.status === 429) throw new Error('That’s a lot of requests in a minute. Wait a moment and try again.');
        const errors = (json.errors ?? {}) as Record<string, string[]>;
        throw new Error(Object.values(errors)[0]?.[0] ?? json.message ?? 'Something went wrong. Please try again.');
    }
    return json as T;
}

/** Tells SoldSolo whether a draft was used as is, edited or thrown away (shown to principals). */
export function reportOutcome(area: CopilotArea, id: number, outcome: 'used' | 'edited' | 'discarded'): void {
    void copilot(area, `/requests/${id}/outcome`, { body: { outcome } }).catch(() => undefined);
}
