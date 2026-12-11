import { ShieldAlert } from 'lucide-react';

import { type SaleStep, SaleSteps } from '@/components/soldly/sale-steps';

export interface TrackerSale {
    status: string;
    steps: SaleStep[];
}

/** Read-only steps to settlement for buyers and vendors, with the bank-detail fraud warning. */
export function SaleTracker({ sale }: { sale: TrackerSale }) {
    return (
        <section aria-labelledby="tracker-title" className="mt-5 rounded-2xl bg-white p-5">
            <h2 id="tracker-title" className="text-lg font-semibold">
                Steps to settlement <span className="text-brand-muted text-sm font-normal">· {sale.status}</span>
            </h2>
            <p className="text-brand-muted mb-3 text-sm">Dates come from the contract and are confirmed by the conveyancers.</p>
            <SaleSteps steps={sale.steps} />
            <FraudWarning />
        </section>
    );
}

export function FraudWarning() {
    return (
        <p className="bg-tone-orange-bg text-tone-orange-fg mt-4 flex items-start gap-2 rounded-xl p-3 text-sm" role="note">
            <ShieldAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>
                SoldSolo will never ask for your bank details. Confirm any payment instructions by phone with your conveyancer, on a number you
                already have. Conveyancers using PEXA can send you a PEXA Key invitation to share bank details safely.
            </span>
        </p>
    );
}
