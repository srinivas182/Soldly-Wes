import { usePage } from '@inertiajs/react';

/** A real ABN that passes the check, for testers (owner, 19 Dec 2026). Shown on the demo site only. */
export const TEST_ABN = '51 824 753 556';

/**
 * Under every ABN box on the demo site: the ABN testers can use. Nothing shows on the live site.
 * "Use it" fills the box when the form gives a setter.
 */
export function TestAbnHint({ onUse }: { onUse?: (abn: string) => void }) {
    const demo = usePage<{ demo?: unknown }>().props.demo;
    if (!demo) {
        return null;
    }

    return (
        <p className="bg-tone-amber-bg mt-1 rounded-lg px-2 py-1 text-xs text-neutral-800">
            Demo site: use the test ABN <strong>{TEST_ABN}</strong>.{' '}
            {onUse && (
                <button type="button" className="font-semibold underline" onClick={() => onUse(TEST_ABN)}>
                    Use it
                </button>
            )}
        </p>
    );
}
