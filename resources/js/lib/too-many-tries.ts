/**
 * When a form is sent too often (a rate limit, HTTP 429), say so in plain words instead of the
 * framework's full-page "429 | TOO MANY REQUESTS" error (Sprint 26.3).
 */
export const TOO_MANY_TRIES = 'Too many tries in a short time. Please wait a few minutes, then try again.';

const NOTICE_ID = 'too-many-tries';

export function showTooManyTries(doc: Document = document): HTMLElement {
    let notice = doc.getElementById(NOTICE_ID);
    if (!notice) {
        notice = doc.createElement('div');
        notice.id = NOTICE_ID;
        notice.setAttribute('role', 'alert');
        notice.className =
            'fixed inset-x-4 bottom-4 z-[100] mx-auto max-w-md rounded-xl bg-[#13241f] px-4 py-3 text-sm font-medium text-white shadow-lg sm:inset-x-auto sm:right-4';
        doc.body.appendChild(notice);
    }
    notice.textContent = TOO_MANY_TRIES;
    window.setTimeout(() => notice?.remove(), 8000);

    return notice;
}

/** Inertia's "invalid" event: a response that was not a page. Returns true when it was handled. */
export function handleInvalidResponse(event: { preventDefault: () => void; detail: { response: { status: number } } }): boolean {
    if (event.detail.response.status !== 429) {
        return false;
    }
    event.preventDefault();
    showTooManyTries();

    return true;
}
