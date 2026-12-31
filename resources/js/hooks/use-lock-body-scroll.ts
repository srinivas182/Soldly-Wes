import { useEffect } from 'react';

/**
 * While a panel or viewer is open over the page, only the panel scrolls (retest 31 Dec 2026): the page behind it
 * stays where it was, so two scroll bars never fight. The page's own setting comes back when the panel closes.
 */
export function useLockBodyScroll(locked = true): void {
    useEffect(() => {
        if (!locked) {
            return;
        }
        const body = document.body;
        const previous = { overflow: body.style.overflow, paddingRight: body.style.paddingRight };
        // Keep the page from shifting sideways when its scroll bar goes away.
        const bar = window.innerWidth - document.documentElement.clientWidth;
        body.style.overflow = 'hidden';
        if (bar > 0) {
            body.style.paddingRight = `${bar}px`;
        }

        return () => {
            body.style.overflow = previous.overflow;
            body.style.paddingRight = previous.paddingRight;
        };
    }, [locked]);
}
