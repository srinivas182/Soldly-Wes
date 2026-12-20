import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';

/**
 * A row of board columns that scrolls sideways (Sprint 50.1). When columns run past an edge, that edge gets a
 * shadow and a round arrow that scrolls one column; the board can also be scrolled with the arrow keys.
 */
export function ScrollBoard({ label, children, step = 272 }: { label: string; children: ReactNode; step?: number }) {
    const ref = useRef<HTMLDivElement>(null);
    const [edges, setEdges] = useState({ left: false, right: false });

    const measure = useCallback(() => {
        const el = ref.current;
        if (!el) return;
        const left = el.scrollLeft > 4;
        const right = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
        setEdges((e) => (e.left === left && e.right === right ? e : { left, right }));
    }, []);

    useEffect(() => {
        measure();
        const el = ref.current;
        if (!el) return;
        el.addEventListener('scroll', measure, { passive: true });
        window.addEventListener('resize', measure);
        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
        observer?.observe(el);

        return () => {
            el.removeEventListener('scroll', measure);
            window.removeEventListener('resize', measure);
            observer?.disconnect();
        };
    }, [measure]);

    const scroll = (direction: 1 | -1) => {
        const el = ref.current;
        if (!el) return;
        if (typeof el.scrollBy === 'function') {
            el.scrollBy({ left: direction * step, behavior: 'smooth' });
        } else {
            el.scrollLeft += direction * step;
        }
        window.setTimeout(measure, 350);
    };

    const arrow =
        'border-brand-line text-brand-ink absolute top-10 z-10 flex size-10 items-center justify-center rounded-full border bg-white shadow-md hover:bg-brand-mint focus-visible:outline-2';

    return (
        <div className="relative">
            <div
                ref={ref}
                role="region"
                aria-label={label}
                tabIndex={0}
                className="flex gap-3 overflow-x-auto scroll-smooth pb-4 focus-visible:outline-2"
                onKeyDown={(e) => {
                    if (e.target !== e.currentTarget) return;
                    if (e.key === 'ArrowRight') scroll(1);
                    if (e.key === 'ArrowLeft') scroll(-1);
                }}
            >
                {children}
            </div>
            {edges.left && (
                <>
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 left-0 w-10 bg-gradient-to-r from-black/10 to-transparent"
                    />
                    <button type="button" className={`${arrow} -left-2`} aria-label="Show earlier columns" onClick={() => scroll(-1)}>
                        <ChevronLeft className="size-5" aria-hidden="true" />
                    </button>
                </>
            )}
            {edges.right && (
                <>
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 right-0 w-10 bg-gradient-to-l from-black/10 to-transparent"
                    />
                    <button type="button" className={`${arrow} -right-2`} aria-label="Show more columns" onClick={() => scroll(1)}>
                        <ChevronRight className="size-5" aria-hidden="true" />
                    </button>
                </>
            )}
        </div>
    );
}
