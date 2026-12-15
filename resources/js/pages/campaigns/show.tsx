import { router, useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { PostPreview, type PostPreviewData } from '@/components/soldly/post-preview';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

import { type CampaignResults, resultsLine, statusLabels } from '../areas/agency/marketing/campaigns';

export type CampaignShowProps = {
    area: AreaKey;
    campaign: {
        id: number;
        moment: string;
        label: string;
        status: string;
        caption: string | null;
        captions?: { facebook: string; instagram: string; linkedin: string };
        tone?: string;
        alt_text?: string | null;
        issues?: Record<string, { key: string; message: string; found: string }[]>;
        email_subject: string | null;
        email_intro: string | null;
        sms_text: string | null;
        scheduled_at: string | null;
        send_at?: string | null;
        sent_at: string | null;
        link: string;
    };
    previews?: PostPreviewData[];
    listing: { address: string; status: string; just_sold_consent: boolean | null; public_id: string };
    items: { id?: number; channel: string; account: string | null; status: string; error: string | null; metrics: Record<string, number> }[];
    audience: number | null;
    results: CampaignResults;
    letterbox: {
        partner: { name: string; minimum: number; turnaround: number; postcard: number; dl_flyer: number; fee_percent: number } | null;
        orders: { id: number; piece: string; quantity: number; area: string; status: string; price_cents: number; delivered_at: string | null }[];
        moment: string;
        available: boolean;
    };
    tones?: Record<string, string>;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const outline = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-5 text-sm font-medium';
const channelLabels: Record<string, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    linkedin: 'LinkedIn',
    email: 'Email',
    sms: 'Text message',
};
const itemStatus: Record<string, string> = {
    pending: 'Not sent yet',
    sent: 'Posted',
    failed: "Didn't post",
    skipped: 'Skipped',
    cancelled: 'Cancelled',
};
const money = (cents: number) => `$${(cents / 100).toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

function LetterboxOrder({ area, id, letterbox }: { area: AreaKey; id: number; letterbox: CampaignShowProps['letterbox'] }) {
    const p = letterbox.partner;
    const form = useForm({ piece: 'postcard', quantity: p?.minimum ?? 500, area: '' });
    if (!letterbox.available) return null;
    const per100 = p ? (form.data.piece === 'postcard' ? p.postcard : p.dl_flyer) : 0;
    const subtotal = Math.ceil(form.data.quantity / 100) * per100;
    const total = subtotal + Math.round((subtotal * (p?.fee_percent ?? 0)) / 100);

    return (
        <SectionCard title="Letterbox drop" className="mt-6">
            {letterbox.orders.length > 0 && (
                <ul className="mb-4 divide-y text-sm">
                    {letterbox.orders.map((o) => (
                        <li key={o.id} className="py-2">
                            {o.quantity.toLocaleString()} {o.piece === 'postcard' ? 'postcards' : 'DL flyers'} · {o.area} · {money(o.price_cents)} ·{' '}
                            {o.status === 'delivered'
                                ? `Delivered ${o.delivered_at ?? ''}`
                                : o.status === 'printing'
                                  ? 'Printing'
                                  : o.status === 'paid'
                                    ? 'With the partner'
                                    : 'Not paid'}
                        </li>
                    ))}
                </ul>
            )}
            {p === null ? (
                <p className="text-brand-muted text-sm">
                    There's no letterbox partner in this state yet. Download the postcard or DL flyer from the listing's marketing pieces and use your
                    own printer.
                </p>
            ) : (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/${area}/campaigns/${id}/letterbox`);
                    }}
                    className="grid gap-3 sm:grid-cols-3"
                >
                    <label className="block text-sm font-medium">
                        Piece
                        <select className={field} value={form.data.piece} onChange={(e) => form.setData('piece', e.target.value)}>
                            <option value="postcard">A6 postcard</option>
                            <option value="dl_flyer">DL flyer</option>
                        </select>
                    </label>
                    <label className="block text-sm font-medium">
                        How many
                        <input
                            type="number"
                            className={field}
                            min={p.minimum}
                            step={100}
                            value={form.data.quantity}
                            onChange={(e) => form.setData('quantity', Number(e.target.value))}
                        />
                    </label>
                    <label className="block text-sm font-medium sm:col-span-3">
                        Streets or area to cover
                        <textarea
                            className={field}
                            rows={2}
                            value={form.data.area}
                            onChange={(e) => form.setData('area', e.target.value)}
                            placeholder="For example: every house within 500m of the property"
                        />
                        {form.errors.area && <span className="text-tone-red-fg block text-xs">{form.errors.area}</span>}
                        {form.errors.quantity && <span className="text-tone-red-fg block text-xs">{form.errors.quantity}</span>}
                    </label>
                    <p className="text-sm sm:col-span-2">
                        {p.name} prints and delivers in about {p.turnaround} days, with photos as proof. About <strong>{money(total)}</strong>{' '}
                        including GST and SoldSolo's {p.fee_percent}% fee.
                    </p>
                    <div>
                        <button type="submit" className={solid} disabled={form.processing || form.data.quantity < p.minimum}>
                            Pay and order
                        </button>
                    </div>
                </form>
            )}
        </SectionCard>
    );
}

/** One campaign: words, approval, results and letterbox (Sprint 12.5). */
export default function CampaignShow({ area, campaign, listing, items, audience, results, letterbox, tones = {}, previews = [] }: CampaignShowProps) {
    const form = useForm({
        captions: campaign.captions ?? { facebook: campaign.caption ?? '', instagram: campaign.caption ?? '', linkedin: campaign.caption ?? '' },
        alt_text: campaign.alt_text ?? '',
        email_subject: campaign.email_subject ?? '',
        email_intro: campaign.email_intro ?? '',
        sms_text: campaign.sms_text ?? '',
        send_at: campaign.send_at ?? '',
        approve: false,
    });
    const editable = campaign.status === 'waiting' || campaign.status === 'scheduled';
    const has = (c: string) => items.some((i) => i.channel === c);
    const save = (approve: boolean) => {
        // Only send the time when it changed, so saving words never trips over a time that just passed.
        form.transform((d) => ({ ...d, approve, send_at: d.send_at !== (campaign.send_at ?? '') ? d.send_at : '' }));
        form.put(`/${area}/campaigns/${campaign.id}`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area={area} title={`${campaign.label} campaign`}>
            <PageHeader title={`${campaign.label}: ${listing.address}`} description={statusLabels[campaign.status] ?? campaign.status} />
            <FlashStatus />
            {campaign.status === 'waiting' && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mb-4 rounded-xl p-3 text-sm">
                    Check the words below, then approve. Nothing goes out until you do.
                </p>
            )}
            {campaign.scheduled_at && campaign.status === 'scheduled' && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-4 rounded-xl p-3 text-sm">Goes out {campaign.scheduled_at}.</p>
            )}

            {campaign.moment === 'sold' && (
                <SectionCard title="The vendor's consent" className="mb-6">
                    <p className="text-sm">
                        {listing.just_sold_consent
                            ? 'The vendor agreed. Pieces show the address and the price, if it was disclosed.'
                            : 'Without the vendor’s consent, pieces show only “Sold in” the suburb.'}
                    </p>
                    {editable && (
                        <label className="mt-2 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={!!listing.just_sold_consent}
                                onChange={(e) =>
                                    router.post(`/${area}/campaigns/${campaign.id}/consent`, { consent: e.target.checked }, { preserveScroll: true })
                                }
                            />
                            The vendor agreed to show the address and price
                        </label>
                    )}
                </SectionCard>
            )}

            {previews.length > 0 && (
                <SectionCard title="See it before it posts" className="mb-6">
                    <p className="text-brand-muted mb-4 text-sm">
                        How each post will look in the feed, with the words cut where the app shows “…more”. Save changes to update these.
                        {editable && ' Leave out any post you don’t want; the rest still goes.'}
                    </p>
                    <div className="flex flex-wrap gap-4">
                        {previews.map((p) => (
                            <PostPreview key={p.item_id ?? p.channel} post={p} brand="Your page">
                                {editable && p.item_id !== undefined && (p.status === 'pending' || p.left_out) && (
                                    <button
                                        type="button"
                                        className="text-brand-green text-sm font-medium underline"
                                        onClick={() =>
                                            router.post(
                                                `/${area}/campaigns/${campaign.id}/items/${p.item_id}`,
                                                { include: !!p.left_out },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {p.left_out ? `Put the ${p.name} post back` : `Leave the ${p.name} post out`}
                                    </button>
                                )}
                            </PostPreview>
                        ))}
                    </div>
                    {previews.some((p) => !p.ready && !p.left_out) && (
                        <p className="text-tone-orange-fg mt-4 text-sm" role="status">
                            Some posts need a look. You can still approve; fix the words or reconnect the account first if you can.
                        </p>
                    )}
                </SectionCard>
            )}

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    save(false);
                }}
            >
                <SectionCard title="The words">
                    <fieldset disabled={!editable} className="space-y-4">
                        {(has('facebook') || has('instagram') || has('linkedin')) && (
                            <div className="space-y-3">
                                {Object.keys(tones).length > 0 && editable && (
                                    <div
                                        className="flex flex-wrap items-center gap-2 text-sm"
                                        role="group"
                                        aria-label="Write the posts again in a tone"
                                    >
                                        <span className="font-medium">Tone:</span>
                                        {Object.entries(tones).map(([k, v]) => (
                                            <button
                                                key={k}
                                                type="button"
                                                aria-pressed={campaign.tone === k}
                                                className={`rounded-full border px-3 py-1 ${campaign.tone === k ? 'border-brand-green bg-brand-mint/50 font-semibold' : 'border-brand-line bg-white'}`}
                                                onClick={() =>
                                                    router.post(`/${area}/campaigns/${campaign.id}/rewrite`, { tone: k }, { preserveScroll: true })
                                                }
                                            >
                                                {v}
                                            </button>
                                        ))}
                                        <span className="text-brand-muted text-xs">Choosing a tone writes the posts again.</span>
                                    </div>
                                )}
                                {(['facebook', 'instagram', 'linkedin'] as const)
                                    .filter((p) => has(p))
                                    .map((p) => (
                                        <div key={p}>
                                            <label className="block text-sm font-medium">
                                                {channelLabels[p]} post
                                                <textarea
                                                    className={field}
                                                    rows={p === 'instagram' ? 6 : 5}
                                                    maxLength={p === 'instagram' ? 2200 : 2000}
                                                    value={form.data.captions[p]}
                                                    onChange={(e) => form.setData('captions', { ...form.data.captions, [p]: e.target.value })}
                                                />
                                            </label>
                                            {(campaign.issues?.[p] ?? []).map((i) => (
                                                <span key={i.key + i.found} className="text-tone-orange-fg mt-1 block text-xs font-normal">
                                                    “{i.found}”: {i.message}
                                                </span>
                                            ))}
                                        </div>
                                    ))}
                                <label className="block text-sm font-medium">
                                    Image description for screen readers
                                    <input
                                        className={field}
                                        maxLength={200}
                                        value={form.data.alt_text}
                                        onChange={(e) => form.setData('alt_text', e.target.value)}
                                    />
                                </label>
                            </div>
                        )}
                        {has('email') && (
                            <>
                                <label className="block text-sm font-medium">
                                    Email subject
                                    <input
                                        className={field}
                                        maxLength={160}
                                        value={form.data.email_subject}
                                        onChange={(e) => form.setData('email_subject', e.target.value)}
                                    />
                                </label>
                                <label className="block text-sm font-medium">
                                    Email opening
                                    <textarea
                                        className={field}
                                        rows={3}
                                        maxLength={1000}
                                        value={form.data.email_intro}
                                        onChange={(e) => form.setData('email_intro', e.target.value)}
                                    />
                                </label>
                                {audience !== null && (
                                    <p className="text-brand-muted text-xs">
                                        Goes to {audience.toLocaleString()} {audience === 1 ? 'person' : 'people'} who agreed to hear from you.
                                    </p>
                                )}
                            </>
                        )}
                        {has('sms') && (
                            <label className="block text-sm font-medium">
                                Text message
                                <textarea
                                    className={field}
                                    rows={2}
                                    maxLength={300}
                                    value={form.data.sms_text}
                                    onChange={(e) => form.setData('sms_text', e.target.value)}
                                />
                                <span className="text-brand-muted block text-xs">
                                    {form.data.sms_text.length} characters. Opt-out words are added for you.
                                </span>
                            </label>
                        )}
                    </fieldset>
                    <p className="text-brand-muted mt-3 text-xs">
                        Links go to{' '}
                        <a className="underline" href={campaign.link} target="_blank" rel="noreferrer">
                            the listing<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                        .
                    </p>
                    {editable && (
                        <div className="mt-4 max-w-xs text-sm">
                            <label className="block font-medium">
                                Send time
                                <input
                                    type="datetime-local"
                                    className={field}
                                    aria-describedby="send-time-help"
                                    value={form.data.send_at}
                                    onChange={(e) => form.setData('send_at', e.target.value)}
                                />
                            </label>
                            <span id="send-time-help" className="text-brand-muted block text-xs">
                                {campaign.status === 'waiting'
                                    ? 'Leave empty to send at your usual time.'
                                    : 'Change it and save. Local time for the listing.'}
                            </span>
                            {form.errors.send_at && <span className="text-tone-red-fg block text-xs">{form.errors.send_at}</span>}
                        </div>
                    )}
                    {editable && (
                        <div className="mt-4 flex flex-wrap gap-3">
                            {campaign.status === 'waiting' && (
                                <button type="button" className={solid} disabled={form.processing} onClick={() => save(true)}>
                                    Approve
                                </button>
                            )}
                            <button type="submit" className={outline} disabled={form.processing}>
                                Save changes
                            </button>
                            <button
                                type="button"
                                className="text-tone-red-fg min-h-11 text-sm underline"
                                onClick={() => router.post(`/${area}/campaigns/${campaign.id}/cancel`)}
                            >
                                Cancel campaign
                            </button>
                        </div>
                    )}
                </SectionCard>
            </form>

            <SectionCard title="Where it goes" className="mt-6">
                <ul className="divide-y text-sm">
                    {items.map((i, n) => (
                        <li key={n} className="py-2">
                            <span className="font-medium">{channelLabels[i.channel] ?? i.channel}</span>
                            {i.account && <span className="text-brand-muted"> · {i.account}</span>}
                            <span> · {itemStatus[i.status] ?? i.status}</span>
                            {i.error && <span className="text-tone-amber-fg block">{i.error}</span>}
                        </li>
                    ))}
                </ul>
                {campaign.status === 'sent' && <p className="mt-3 text-sm">{resultsLine(results)}</p>}
            </SectionCard>

            <LetterboxOrder area={area} id={campaign.id} letterbox={letterbox} />
        </BackOfficeShell>
    );
}
