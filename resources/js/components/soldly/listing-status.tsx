import { router } from '@inertiajs/react';
import { useState } from 'react';

interface ListingStatusControlsProps {
    /** e.g. /seller/listings/01J... */
    base: string;
    options: Record<string, string>;
    address: string;
}

const button = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/** Under offer, back on the market, sold or leased, or withdrawn. "Sold" asks for the price first. */
export function ListingStatusControls({ base, options, address }: ListingStatusControlsProps) {
    const [selling, setSelling] = useState(false);
    const [price, setPrice] = useState('');
    const [disclose, setDisclose] = useState(false);
    const entries = Object.entries(options);

    if (entries.length === 0) {
        return null;
    }

    const send = (status: string, extra: Record<string, unknown> = {}) =>
        router.post(`${base}/status`, { status, ...extra }, { preserveScroll: true, onSuccess: () => setSelling(false) });

    return (
        <div className="mt-2 space-y-2">
            <div className="flex flex-wrap gap-2" role="group" aria-label={`Change the status of ${address}`}>
                {entries.map(([status, label]) =>
                    status === 'sold' ? (
                        <button key={status} type="button" className={button} aria-expanded={selling} onClick={() => setSelling(!selling)}>
                            {label}
                        </button>
                    ) : (
                        <button
                            key={status}
                            type="button"
                            className={button}
                            onClick={() => {
                                if (
                                    status !== 'withdrawn' ||
                                    window.confirm(`Take ${address} off the market? The page will show it is no longer available.`)
                                ) {
                                    send(status);
                                }
                            }}
                        >
                            {label}
                        </button>
                    ),
                )}
            </div>
            {selling && (
                <form
                    className="border-brand-line space-y-3 rounded-xl border bg-white p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        send('sold', { sold_price: price === '' ? null : Number(price), disclose_price: disclose });
                    }}
                >
                    <p className="text-sm font-semibold">Congratulations. Mark it as {options.sold?.toLowerCase()}</p>
                    {options.sold === 'Sold' && (
                        <>
                            <label className="block text-sm font-medium">
                                Sale price (optional)
                                <input
                                    type="number"
                                    inputMode="numeric"
                                    min={1000}
                                    className="border-brand-line mt-1 block w-full rounded-lg border px-3 py-2"
                                    value={price}
                                    onChange={(e) => setPrice(e.target.value)}
                                />
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={disclose}
                                    disabled={price === ''}
                                    onChange={(e) => setDisclose(e.target.checked)}
                                />
                                Show the sale price on the listing page
                            </label>
                        </>
                    )}
                    <button
                        type="submit"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Confirm
                    </button>
                </form>
            )}
        </div>
    );
}
