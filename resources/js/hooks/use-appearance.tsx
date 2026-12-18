/**
 * Soldly is a light-only design (tester report, 18 Dec 2026). The starter kit used to follow the
 * computer's dark mode, but only some parts of the page changed, so text went white on cream and
 * input boxes went black. Now the page is always light, whatever the computer is set to, and any
 * old saved choice is cleared.
 */

// Guarded so the module can load during server-side rendering, where there is no window.
const isBrowser = typeof window !== 'undefined';

export function initializeTheme() {
    if (!isBrowser) {
        return;
    }
    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';
    try {
        localStorage.removeItem('appearance');
    } catch {
        // Storage can be blocked (private browsing); nothing to clear then.
    }
}
