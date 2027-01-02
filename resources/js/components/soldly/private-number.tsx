import { Link, router, useForm } from '@inertiajs/react';
import { Phone } from 'lucide-react';

export interface PrivateNumberData {
    consented: boolean;
    notice_url: string;
    number: string | null;
    texts: boolean;
    has_mobile: boolean;
    minutes_limit: number;
    texts_limit: number;
    can_try?: boolean;
    live?: boolean;
    /** Sprint 71.11: this month's use, and the add-on to buy more. */
    minutes_used?: number | null;
    texts_used?: number | null;
    top_up?: { name: string; price_cents: number; minutes: number; texts: number; url: string } | null;
    /** Sprint 73.2: the shared number's code, and whether buyer texts also go to the seller's phone. */
    code?: string | null;
    forward_texts?: boolean;
    /** Sprint 73.3: a number without a code, as an add-on. */
    own_number?: { name: string; price_cents: number; url: string } | null;
}

/** Sprint 71.11: offer more once 80% of either allowance is used. */
export function nearLimit(d: PrivateNumberData): boolean {
    const m = d.minutes_limit > 0 && (d.minutes_used ?? 0) >= d.minutes_limit * 0.8;
    const t = d.texts_limit > 0 && (d.texts_used ?? 0) >= d.texts_limit * 0.8;
    return m || t;
}

/**
 * Sprint 71.5 (Wes's minutes, point 7): the seller's private number. Their own mobile is never shown to buyers;
 * calls and texts come through this number once they agree to the Privacy Notice.
 */
export function PrivateNumber({ listingId, data }: { listingId: string; data: PrivateNumberData }) {
    const form = useForm<{ agree: boolean }>({ agree: false });
    const errors = form.errors as Partial<Record<'agree' | 'phone', string>>;
    const included = `Included in your package: ${data.minutes_limit} minutes and ${data.texts_limit} texts a month.`;

    return (
        <section aria-labelledby={`private-number-${listingId}`} className="border-brand-line rounded-xl border bg-white p-4">
            <h3 id={`private-number-${listingId}`} className="flex items-center gap-2 font-semibold">
                <Phone className="size-4" aria-hidden="true" /> Your private number
            </h3>
            <p className="mt-1 text-sm">Your own mobile is never shown to buyers. They call and text your private number instead.</p>

            {data.number ? (
                <>
                    <p className="mt-3 text-lg font-semibold">{data.number}</p>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                        {data.code && (
                            <li>
                                Buyers call this number and key in code {data.code}, or text it starting with {data.code}. A buyer who has called or
                                texted before goes straight through.
                            </li>
                        )}
                        <li>
                            Calls come to your mobile from this number. You hear the address first; press 1 to take the call. If you don’t, our
                            assistant answers.
                        </li>
                        <li>Buyer texts arrive in your inbox, and we tell you by email. Reply there and it goes to the buyer from this number.</li>
                    </ul>
                    {data.own_number && (
                        <p className="bg-brand-mint mt-3 rounded-lg p-3 text-sm">
                            Want buyers to reach you without a code?{' '}
                            <Link href={data.own_number.url} className="text-brand-green font-semibold underline">
                                {data.own_number.name} for ${(data.own_number.price_cents / 100).toFixed(2)}
                            </Link>
                        </p>
                    )}
                    <label className="mt-3 flex items-start gap-3 text-sm">
                        <input
                            type="checkbox"
                            className="accent-brand-green mt-0.5 size-4"
                            checked={!!data.forward_texts}
                            onChange={(e) =>
                                router.post(
                                    `/seller/listings/${listingId}/private-number/forward`,
                                    { on: e.target.checked },
                                    { preserveScroll: true },
                                )
                            }
                        />
                        <span>
                            Also send buyer texts to my mobile
                            <span className="text-brand-muted block text-xs">
                                Each one uses a text from your monthly allowance. Reply to the text to answer.
                            </span>
                        </span>
                    </label>
                    {data.minutes_used !== null && data.minutes_used !== undefined ? (
                        <p className="mt-2 text-sm">
                            This month: {data.minutes_used} of {data.minutes_limit} minutes, {data.texts_used ?? 0} of {data.texts_limit} texts.
                        </p>
                    ) : (
                        <p className="text-brand-muted mt-2 text-xs">{included}</p>
                    )}
                    {data.top_up && nearLimit(data) && (
                        <div className="bg-tone-orange-bg text-tone-orange-fg mt-3 rounded-lg p-3 text-sm">
                            <p>
                                {(data.minutes_used ?? 0) >= data.minutes_limit || (data.texts_used ?? 0) >= data.texts_limit
                                    ? 'This month’s calls or texts are used up: calls go to our assistant and texts stay in your inbox until next month.'
                                    : 'You have used most of this month’s calls or texts.'}
                            </p>
                            <Link href={data.top_up.url} className="mt-2 inline-flex min-h-11 items-center font-semibold underline">
                                Add {data.top_up.minutes} minutes and {data.top_up.texts} texts for ${(data.top_up.price_cents / 100).toFixed(2)}
                            </Link>
                        </div>
                    )}
                    {data.can_try && (
                        <button
                            type="button"
                            onClick={() => router.post(`/seller/listings/${listingId}/private-number/try`, {}, { preserveScroll: true })}
                            className="border-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                        >
                            Try it: a test buyer texts this number
                        </button>
                    )}
                </>
            ) : data.consented && !data.live ? (
                <p className="mt-3 text-sm">You have agreed. Your private number is set up when your listing goes live. {included}</p>
            ) : data.consented ? (
                // Sprint 71.8: agreed and live, but no number yet (usually no mobile saved): say what to do and try again.
                <div className="mt-3 text-sm">
                    {data.has_mobile ? (
                        <p>You have agreed. Your listing is live, so your number can be set up now.</p>
                    ) : (
                        <p className="bg-tone-orange-bg text-tone-orange-fg rounded-lg p-3">
                            Add your mobile number in{' '}
                            <Link href="/settings/profile" className="font-semibold underline">
                                Settings
                            </Link>{' '}
                            so we can put buyers through to you, then set up your number here.
                        </p>
                    )}
                    {(errors.agree || errors.phone) && (
                        <p className="text-tone-red-fg mt-2" role="alert">
                            {errors.agree ?? errors.phone}
                        </p>
                    )}
                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => router.post(`/seller/listings/${listingId}/privacy-consent`, { agree: true }, { preserveScroll: true })}
                        className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white disabled:opacity-60"
                    >
                        Set up my number now
                    </button>
                    <p className="text-brand-muted mt-2 text-xs">{included}</p>
                </div>
            ) : (
                <form
                    className="mt-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/seller/listings/${listingId}/privacy-consent`, { preserveScroll: true });
                    }}
                >
                    {!data.has_mobile && (
                        <p className="bg-tone-orange-bg text-tone-orange-fg mb-3 rounded-lg p-3 text-sm">
                            Add your mobile number in{' '}
                            <Link href="/settings/profile" className="font-semibold underline">
                                Settings
                            </Link>{' '}
                            so we can put buyers through to you.
                        </p>
                    )}
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-5 shrink-0"
                            checked={form.data.agree}
                            onChange={(e) => form.setData('agree', e.target.checked)}
                            aria-describedby={errors.agree || errors.phone ? `agree-error-${listingId}` : undefined}
                        />
                        <span>
                            I agree to the{' '}
                            <a href={data.notice_url} target="_blank" rel="noreferrer" className="font-semibold underline">
                                Privacy Notice<span className="sr-only"> (opens in a new tab)</span>
                            </a>{' '}
                            and to SoldSolo putting buyers’ calls and texts through to my mobile from a private number.
                        </span>
                    </label>
                    {(errors.agree || errors.phone) && (
                        <p id={`agree-error-${listingId}`} className="text-tone-red-fg mt-1 text-sm" role="alert">
                            {errors.agree ?? errors.phone}
                        </p>
                    )}
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        Agree and set up my number
                    </button>
                    <p className="text-brand-muted mt-2 text-xs">{included}</p>
                </form>
            )}
        </section>
    );
}
