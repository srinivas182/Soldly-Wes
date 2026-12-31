import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { useLockBodyScroll } from './use-lock-body-scroll';

function Panel({ locked = true }: { locked?: boolean }) {
    useLockBodyScroll(locked);
    return <div>panel</div>;
}

describe('useLockBodyScroll', () => {
    it('stops the page scrolling while the panel is open and puts it back after', () => {
        document.body.style.overflow = 'auto';
        const { unmount } = render(<Panel />);
        expect(document.body.style.overflow).toBe('hidden');
        unmount();
        expect(document.body.style.overflow).toBe('auto');
    });

    it('does nothing when not locked', () => {
        document.body.style.overflow = '';
        render(<Panel locked={false} />);
        expect(document.body.style.overflow).toBe('');
    });
});
