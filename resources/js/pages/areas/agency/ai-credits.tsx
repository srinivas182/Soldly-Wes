import { useAskName } from '@/lib/ask-name';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';

interface Props {
    summary: { included: number; used: number; included_left: number; bought: number; left: number; percent_used: number };
    bySource: { label: string; used: number }[];
    byPerson: { name: string; used: number }[];
    pack: { credits: number; price_cents: number; gst_cents: number };
    topups: { id: number; credits: number; price_cents: number; at: string }[];
    outcomes: { used: number; edited: number; discarded: number };
    copilotOn: boolean;
}

/**
 * Soldly AI credits (Sprint 39.1): one balance for the copilot, the website bot and the phone line.
 * Included credits renew on the 1st; bought credits never expire.
 */
export default function AiCredits({ summary, bySource, byPerson, pack, topups, outcomes, copilotOn }: Props) {
    const askName = useAskName();
    const { errors, flash } = usePage<{ errors: Record<string, string>; flash?: { status?: string | null } }>().props;
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);
    const drafts = outcomes.used + outcomes.edited + outcomes.discarded;
    const useful = drafts === 0 ? null : Math.round(((outcomes.used + outcomes.edited) / drafts) * 100);
    const low = summary.left === 0 ? 'none' : summary.percent_used >= 80 ? 'low' : null;

    return (
        <BackOfficeShell area="agency" title="AI credits">
            <PageHeader
                title="AI credits"
                description={`One balance for ${askName}, your website bot and the AI phone line. A website bot conversation or an ${askName} request uses one credit.`}
                actions={
                    <a
                        href="/agency/website-bot"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                    >
                        Website bot
                    </a>
                }
            />
            <FlashStatus />
            {low && (
                <p role="status" className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">
                    {low === 'none'
                        ? 'You have no AI credits left this month. Your website bot is taking visitors’ details for a call back until you top up.'
                        : `You’ve used ${summary.percent_used}% of your AI credits this month.`}
                </p>
            )}
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Tile label="Left now" value={summary.left} strong />
                <Tile label="Used this month" value={summary.used} />
                <Tile label="Included each month" value={summary.included} note={`${summary.included_left} of them left; they renew on the 1st`} />
            </div>
            <div
                className="bg-brand-cream mb-6 h-3 overflow-hidden rounded-full"
                role="meter"
                aria-label="AI credits used this month"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={summary.percent_used}
            >
                <div
                    className={`h-full ${summary.percent_used >= 80 ? 'bg-amber-500' : 'bg-brand-green'}`}
                    style={{ width: `${summary.percent_used}%` }}
                />
            </div>
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="This month">
                    <h3 className="text-sm font-semibold">By what used them</h3>
                    <ul className="mt-2 space-y-1 text-sm">
                        {bySource.map((s) => (
                            <li key={s.label} className="flex justify-between gap-3">
                                <span>{s.label}</span>
                                <span>{s.used}</span>
                            </li>
                        ))}
                    </ul>
                    <h3 className="mt-5 text-sm font-semibold">By person</h3>
                    {byPerson.length === 0 ? (
                        <p className="text-brand-muted mt-2 text-sm">Nobody on the team has used {askName} this month.</p>
                    ) : (
                        <ul className="mt-2 space-y-1 text-sm">
                            {byPerson.map((p) => (
                                <li key={p.name} className="flex justify-between gap-3">
                                    <span>{p.name}</span>
                                    <span>{p.used}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-brand-muted mt-4 text-sm">
                        {useful === null
                            ? `Once agents use ${askName} drafts, you’ll see how often they were useful.`
                            : `${useful}% of ${askName} drafts were used or edited (${outcomes.used} used as written, ${outcomes.edited} edited, ${outcomes.discarded} thrown away).`}
                    </p>
                    {!copilotOn && <p className="text-brand-muted mt-2 text-sm">{askName} isn’t switched on yet. Searches still work.</p>}
                    <p className="text-brand-muted mt-2 text-sm">
                        Searches and the morning brief are free. Prompts and answers are deleted after 30 days.
                    </p>
                </SectionCard>
                <SectionCard title="Top up">
                    <p className="text-sm">
                        {summary.bought > 0 ? `${summary.bought} bought credits left. ` : ''}A pack adds {pack.credits} credits for{' '}
                        {formatPrice(pack.price_cents)} + GST ({formatPrice(pack.price_cents + pack.gst_cents)}). Bought credits never expire and are
                        used after the month’s included ones.
                    </p>
                    {/* A confirm step and one purchase per click (CRED-02, 19 Dec 2026: two quick clicks bought twice). */}
                    {confirming ? (
                        <div className="border-brand-line mt-3 rounded-xl border bg-white p-3" role="group" aria-label="Confirm the top-up">
                            <p className="text-sm font-medium">
                                Add {pack.credits} credits for {formatPrice(pack.price_cents + pack.gst_cents)} including GST? It goes on your next
                                invoice.
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    disabled={busy}
                                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                                    onClick={() => {
                                        setBusy(true);
                                        router.post(
                                            '/agency/ai-credits/top-up',
                                            {},
                                            { preserveScroll: true, onFinish: () => (setBusy(false), setConfirming(false)) },
                                        );
                                    }}
                                >
                                    {busy ? 'Adding…' : `Yes, add ${pack.credits} credits`}
                                </button>
                                <button
                                    type="button"
                                    className="min-h-11 px-3 text-sm underline"
                                    disabled={busy}
                                    onClick={() => setConfirming(false)}
                                >
                                    Cancel
                                </button>
                            </div>
                        </div>
                    ) : (
                        <button
                            type="button"
                            className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                            onClick={() => setConfirming(true)}
                        >
                            Add {pack.credits} credits
                        </button>
                    )}
                    {flash?.status && String(flash.status).includes('AI credits added') && (
                        <p role="status" className="bg-tone-green-bg mt-2 rounded-lg px-3 py-2 text-sm">
                            {String(flash.status)}
                        </p>
                    )}
                    {errors.topup && (
                        <p role="alert" className="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">
                            {errors.topup}
                        </p>
                    )}
                    <p className="text-brand-muted mt-2 text-xs">It goes on your next invoice.</p>
                    {topups.length > 0 && (
                        <ul className="mt-4 space-y-1 text-sm">
                            {topups.map((t) => (
                                <li key={t.id}>
                                    {new Date(t.at).toLocaleDateString('en-AU')}: {t.credits} credits, {formatPrice(t.price_cents)} + GST
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}

function Tile({ label, value, note, strong = false }: { label: string; value: number; note?: string; strong?: boolean }) {
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-4">
            <p className="text-brand-muted text-sm">{label}</p>
            <p className={`mt-1 text-3xl ${strong ? 'font-extrabold' : 'font-bold'}`}>{value.toLocaleString('en-AU')}</p>
            {note && <p className="text-brand-muted mt-1 text-xs">{note}</p>}
        </div>
    );
}
