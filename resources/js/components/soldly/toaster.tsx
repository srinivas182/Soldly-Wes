import { CircleAlert, CircleCheck, TriangleAlert, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/**
 * Toast messages for success, failure and warning (QA round 4, Parul's suggestion). One toaster for the
 * whole app: the server's flash messages, form errors and failed requests all show here, top right,
 * and go after a few seconds. Success is announced politely; errors are announced straight away.
 */
export type ToastTone = 'success' | 'error' | 'warning';

export interface Toast {
    id: number;
    tone: ToastTone;
    message: string;
}

type Listener = (toasts: Toast[]) => void;

const LIFETIME: Record<ToastTone, number> = { success: 5000, warning: 7000, error: 8000 };

let toasts: Toast[] = [];
let nextId = 1;
const listeners = new Set<Listener>();

function emit(): void {
    listeners.forEach((l) => l(toasts));
}

export function dismissToast(id: number): void {
    toasts = toasts.filter((t) => t.id !== id);
    emit();
}

/** Show a toast. The same message twice in a row is shown once. */
export function toast(tone: ToastTone, message: string): number | null {
    const text = message.trim();
    if (text === '') return null;
    const same = toasts.find((t) => t.message === text && t.tone === tone);
    if (same) return same.id;
    const id = nextId++;
    toasts = [...toasts.slice(-3), { id, tone, message: text }];
    emit();
    if (typeof window !== 'undefined') {
        window.setTimeout(() => dismissToast(id), LIFETIME[tone]);
    }
    return id;
}

/** Status codes some pages send instead of words; codes without words here are left to the page. */
const CODES: Record<string, string> = {
    'verification-link-sent': 'A new confirmation link is on its way. Check your email.',
    'profile-updated': 'Your details are saved.',
    'password-updated': 'Your password is changed.',
};

/** Turns a flash status into words, or null when it is a code the page shows itself. */
export function flashText(status: unknown): string | null {
    if (typeof status !== 'string' || status.trim() === '') return null;
    if (CODES[status]) return CODES[status];
    return /\s/.test(status) ? status : null;
}

/** True when the page already shows this message (an inline notice), so the toast would repeat it. */
export function shownOnPage(message: string, doc: Document = document): boolean {
    const nodes = doc.querySelectorAll('[role="status"], [role="alert"], p, div');
    for (const node of Array.from(nodes)) {
        if (node.closest('[data-toaster]')) continue;
        if (node.children.length > 3) continue;
        if ((node.textContent ?? '').trim() === message) return true;
    }
    return false;
}

export interface FlashProps {
    status?: unknown;
    error?: unknown;
    warning?: unknown;
}

/** Shows the flash messages of a page that just arrived. */
export function toastFlash(flash: FlashProps | null | undefined, doc: Document = document): void {
    if (!flash) return;
    const status = flashText(flash.status);
    const error = typeof flash.error === 'string' ? flash.error : null;
    const warning = typeof flash.warning === 'string' ? flash.warning : null;
    // Wait a moment for the page to draw, then skip what it already shows inline.
    window.setTimeout(() => {
        if (error) toast('error', error);
        if (warning) toast('warning', warning);
        if (status && !shownOnPage(status, doc)) toast('success', status);
    }, 60);
}

/** The first form error, for a toast when a form is refused (the field may be off screen). */
export function firstError(errors: Record<string, unknown> | null | undefined): string | null {
    if (!errors) return null;
    for (const value of Object.values(errors)) {
        if (typeof value === 'string' && value.trim() !== '') return value;
        if (Array.isArray(value) && typeof value[0] === 'string') return value[0];
    }
    return null;
}

/** Plain words for a request that failed without a page (a permission error, a server fault). */
export function failureText(status: number): string {
    if (status === 403) return "You don't have permission to do that.";
    if (status === 404) return 'That could not be found. It may have been removed.';
    if (status === 419) return 'This page was open too long. Refresh it and try again.';
    if (status === 503) return 'SoldSolo is busy for a moment. Try again in a minute.';
    return 'Something went wrong. Please try again.';
}

const STYLE: Record<ToastTone, { box: string; Icon: typeof CircleCheck; label: string }> = {
    success: { box: 'border-emerald-200 bg-emerald-50 text-emerald-900', Icon: CircleCheck, label: 'Done' },
    error: { box: 'border-red-200 bg-red-50 text-red-900', Icon: CircleAlert, label: 'Problem' },
    warning: { box: 'border-amber-200 bg-amber-50 text-amber-900', Icon: TriangleAlert, label: 'Warning' },
};

export function Toaster() {
    const [list, setList] = useState<Toast[]>(toasts);
    useEffect(() => {
        listeners.add(setList);
        setList(toasts);
        return () => {
            listeners.delete(setList);
        };
    }, []);

    return (
        <div
            data-toaster
            aria-label="Notifications"
            role="region"
            className="pointer-events-none fixed inset-x-3 z-[200] flex flex-col items-stretch gap-2 sm:inset-x-auto sm:right-4 sm:w-96"
            style={{ top: 'calc(var(--demo-banner, 0px) + 0.75rem)' }}
        >
            {list.map((t) => {
                const { box, Icon, label } = STYLE[t.tone];
                return (
                    <div
                        key={t.id}
                        role={t.tone === 'error' ? 'alert' : 'status'}
                        className={`pointer-events-auto flex items-start gap-2 rounded-xl border px-3 py-2.5 text-sm shadow-lg ${box}`}
                    >
                        <Icon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <p className="min-w-0 flex-1">
                            <span className="sr-only">{label}: </span>
                            {t.message}
                        </p>
                        <button
                            type="button"
                            onClick={() => dismissToast(t.id)}
                            className="-m-1 inline-flex size-8 shrink-0 items-center justify-center rounded-full hover:bg-black/5"
                            aria-label="Close this message"
                        >
                            <X className="size-4" aria-hidden="true" />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
