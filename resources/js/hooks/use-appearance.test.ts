import { describe, expect, it } from 'vitest';

import { initializeTheme } from './use-appearance';

describe('initializeTheme', () => {
    it('always shows the light design, even after an old dark-mode choice', () => {
        localStorage.setItem('appearance', 'dark');
        document.documentElement.classList.add('dark');

        initializeTheme();

        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(localStorage.getItem('appearance')).toBeNull();
    });
});
