import { router } from '@inertiajs/react';
import { Send, Users } from 'lucide-react';

import { type Demand, DemandSummary } from '@/components/soldly/demand-summary';

export interface BuyerPanel {
    demand: Demand;
    send: {
        kind: 'invite' | 'preview';
        allowed: boolean;
        reason: string | null;
        audience: number | null;
        stats: { sent: number; opened: number; replied: number };
    } | null;
}

/**
 * Demand for one listing, and "send to matched buyers" (an invitation once live, a preview before).
 * SoldSolo sends it; the seller sees counts, and a buyer's details only when the buyer replies.
 */
export function BuyerDemandPanel({ panel, base }: { panel: BuyerPanel; base: string }) {
    const send = panel.send;
    const preview = send?.kind === 'preview';

    return (
        <section className="border-brand-line mt-3 rounded-xl border bg-white p-4 text-sm" aria-label="Buyers for this home">
            <h3 className="flex items-center gap-2 font-semibold">
                <Users className="size-4" aria-hidden /> Buyers for this home
            </h3>
            <div className="mt-2">
                <DemandSummary demand={panel.demand} subject="a home like this" listed={send?.kind === 'invite'} />
            </div>
            {send && (
                <div className="mt-3 grid gap-2">
                    {send.stats.sent > 0 && (
                        <p className="text-brand-muted">
                            {preview ? 'Preview' : 'Sent'} to {send.stats.sent} matched {send.stats.sent === 1 ? 'buyer' : 'buyers'}:{' '}
                            {send.stats.opened} opened, {send.stats.replied} replied.
                        </p>
                    )}
                    {send.allowed ? (
                        <>
                            <button
                                type="button"
                                disabled={!send.audience}
                                onClick={() => router.post(`${base}/buyers/${send.kind}`, {}, { preserveScroll: true })}
                                className="bg-brand-ink inline-flex min-h-11 items-center justify-center gap-2 justify-self-start rounded-full px-5 font-semibold text-white disabled:opacity-60"
                            >
                                <Send className="size-4" aria-hidden />
                                {preview ? 'Preview to matched buyers' : 'Send to matched buyers'}
                                {send.audience ? ` (${send.audience})` : ''}
                            </button>
                            <p className="text-brand-muted">
                                {send.audience
                                    ? 'Only buyers who match closely and asked to hear from sellers. SoldSolo sends it; you see their details only if they reply.'
                                    : 'No new matched buyers who asked to hear from sellers right now.'}
                            </p>
                        </>
                    ) : (
                        send.reason && <p className="text-brand-muted">{send.reason}</p>
                    )}
                </div>
            )}
        </section>
    );
}
