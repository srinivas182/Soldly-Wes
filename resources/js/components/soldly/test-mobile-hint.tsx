import { usePage } from '@inertiajs/react';

/** An Australian mobile in the right shape, for testers without one (retest set 3, 30 Dec 2026). */
export const TEST_MOBILE = '0412 345 678';

/**
 * Under every mobile box that sends a code, on the demo site only: no real texts are sent there, so testers can
 * use any Australian mobile and the demo code. Nothing shows on the live site. "Use it" fills the box.
 */
export function TestMobileHint({ onUse }: { onUse?: (mobile: string) => void }) {
    const demo = usePage<{ demo?: { mobile_code?: string | null } | null }>().props.demo;
    if (!demo) {
        return null;
    }
    const code = demo.mobile_code ?? null;

    return (
        <p className="bg-tone-amber-bg mt-1 rounded-lg px-2 py-1 text-xs font-normal text-neutral-800">
            Demo site: no real texts are sent. Use an Australian mobile such as <strong>{TEST_MOBILE}</strong>
            {code ? (
                <>
                    , then type the code <strong>{code}</strong>
                </>
            ) : (
                ' and find the code in Messages sent'
            )}
            .{' '}
            {onUse && (
                <button type="button" className="font-semibold underline" onClick={() => onUse(TEST_MOBILE)}>
                    Use it
                </button>
            )}
        </p>
    );
}
