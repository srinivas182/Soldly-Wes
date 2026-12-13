import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { type NewsletterReport, ReportLine } from '@/components/soldly/newsletters-list';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';

export interface NewsletterBlock {
    type: 'heading' | 'text' | 'listings' | 'button' | 'market' | 'article';
    text?: string;
    title?: string;
    label?: string;
    url?: string;
    ids?: number[];
    rows?: Record<string, string>[];
}

export interface NewsletterEditorProps {
    newsletter: {
        id: number;
        kind: string;
        subject: string;
        blocks: NewsletterBlock[];
        audience: { groups?: string[]; tag?: string | null; everyone?: boolean };
        status: string;
        editable: boolean;
        scheduled_at: string | null;
        sent_at: string | null;
    };
    audience_count: number;
    groups: Record<string, string>;
    listings: { id: number; label: string }[];
    preview: string;
    report: NewsletterReport | null;
    can_manage: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium disabled:opacity-50';
const blockLabel: Record<NewsletterBlock['type'], string> = {
    heading: 'Heading',
    text: 'Text',
    listings: 'Homes',
    button: 'Button',
    market: 'Suburb prices',
    article: 'Article',
};
const addable: NewsletterBlock['type'][] = ['heading', 'text', 'listings', 'button', 'article'];
const fresh = (type: NewsletterBlock['type']): NewsletterBlock =>
    type === 'listings'
        ? { type, title: '', ids: [] }
        : type === 'button'
          ? { type, label: '', url: 'https://' }
          : type === 'article'
            ? { type, title: '', text: '' }
            : { type, text: '' };

/** Move one item in a list from one place to another. */
export function moved<T>(list: T[], from: number, to: number): T[] {
    const next = [...list];
    const [item] = next.splice(from, 1);
    next.splice(Math.max(0, Math.min(to, next.length)), 0, item);
    return next;
}

/** One newsletter: blocks to drag into order, who gets it, a live preview, then send (Sprint 33.5). */
export function NewsletterEditor({
    area,
    newsletter,
    audience_count,
    groups,
    listings,
    preview,
    report,
    can_manage,
}: NewsletterEditorProps & { area: 'agent' | 'agency' }) {
    const [subject, setSubject] = useState(newsletter.subject);
    const [blocks, setBlocks] = useState<NewsletterBlock[]>(newsletter.blocks);
    const [audience, setAudience] = useState({
        groups: newsletter.audience.groups ?? Object.keys(groups),
        tag: newsletter.audience.tag ?? '',
        everyone: !!newsletter.audience.everyone,
    });
    const [dragging, setDragging] = useState<number | null>(null);
    const [at, setAt] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [dirty, setDirty] = useState(false);
    const editable = newsletter.editable;
    const set = (i: number, patch: Partial<NewsletterBlock>) => {
        setBlocks(blocks.map((b, j) => (j === i ? { ...b, ...patch } : b)));
        setDirty(true);
    };
    const reorder = (from: number, to: number) => {
        setBlocks(moved(blocks, from, to));
        setDirty(true);
    };
    const base = `/${area}/newsletters/${newsletter.id}`;
    const save = (then?: () => void) =>
        router.put(
            base,
            { subject, blocks: blocks as unknown as Record<string, string>[], audience: { ...audience, tag: audience.tag || null } },
            {
                preserveScroll: true,
                onError: setErrors,
                onSuccess: () => {
                    setErrors({});
                    setDirty(false);
                    then?.();
                },
            },
        );
    const send = () => save(() => router.post(`${base}/send`, at ? { at } : {}, { preserveScroll: true, onError: setErrors }));

    return (
        <BackOfficeShell area={area} title={subject || 'Newsletter'}>
            <PageHeader
                title={newsletter.kind === 'market_update' ? 'Monthly market update' : 'Newsletter'}
                description={editable ? 'Drag the blocks into order, or use Up and Down. The preview updates when you save.' : undefined}
                actions={
                    <Link href={`/${area}/newsletters`} className={ghost}>
                        All newsletters
                    </Link>
                }
            />
            <FlashStatus />
            {report && (
                <SectionCard title="How it went" className="mb-5">
                    <ReportLine report={report} />
                    <p className="text-brand-muted mt-2 text-xs">
                        Opens are counted when the email’s images load, so some opens are missed. Bounces and complaints appear once Amazon SES sends
                        us its delivery reports.
                    </p>
                </SectionCard>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.1fr_1fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title="Email">
                        <label className="block text-sm font-medium">
                            Subject
                            <input
                                className={field}
                                value={subject}
                                maxLength={150}
                                disabled={!editable}
                                onChange={(e) => {
                                    setSubject(e.target.value);
                                    setDirty(true);
                                }}
                            />
                            <InputError message={errors.subject} />
                        </label>
                        <p className="text-brand-muted mt-2 text-xs">
                            You can use {'{first_name}'}, {'{agent_name}'} and {'{agency}'}.
                        </p>
                        <ol className="mt-4 grid gap-3">
                            {blocks.map((b, i) => (
                                <li
                                    key={i}
                                    draggable={editable}
                                    onDragStart={() => setDragging(i)}
                                    onDragOver={(e) => e.preventDefault()}
                                    onDrop={() => {
                                        if (dragging !== null && dragging !== i) reorder(dragging, i);
                                        setDragging(null);
                                    }}
                                    className={`border-brand-line rounded-xl border bg-white p-3 ${dragging === i ? 'opacity-50' : ''}`}
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        {editable && (
                                            <span aria-hidden="true" className="text-brand-muted cursor-grab select-none">
                                                ⠿
                                            </span>
                                        )}
                                        <span className="text-sm font-semibold">{blockLabel[b.type]}</span>
                                        {editable && (
                                            <span className="ml-auto flex gap-1">
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    disabled={i === 0}
                                                    onClick={() => reorder(i, i - 1)}
                                                    aria-label={`Move ${blockLabel[b.type]} block up`}
                                                >
                                                    Up
                                                </button>
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    disabled={i === blocks.length - 1}
                                                    onClick={() => reorder(i, i + 1)}
                                                    aria-label={`Move ${blockLabel[b.type]} block down`}
                                                >
                                                    Down
                                                </button>
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    disabled={blocks.length === 1}
                                                    onClick={() => {
                                                        setBlocks(blocks.filter((_, j) => j !== i));
                                                        setDirty(true);
                                                    }}
                                                    aria-label={`Remove ${blockLabel[b.type]} block`}
                                                >
                                                    Remove
                                                </button>
                                            </span>
                                        )}
                                    </div>
                                    <fieldset disabled={!editable} className="mt-2 grid gap-2">
                                        {(b.type === 'heading' || b.type === 'text') && (
                                            <label className="text-sm">
                                                <span className="sr-only">{blockLabel[b.type]}</span>
                                                {b.type === 'heading' ? (
                                                    <input
                                                        className={field}
                                                        value={b.text ?? ''}
                                                        maxLength={150}
                                                        onChange={(e) => set(i, { text: e.target.value })}
                                                    />
                                                ) : (
                                                    <textarea
                                                        className={field}
                                                        rows={4}
                                                        maxLength={5000}
                                                        value={b.text ?? ''}
                                                        onChange={(e) => set(i, { text: e.target.value })}
                                                    />
                                                )}
                                            </label>
                                        )}
                                        {(b.type === 'article' || b.type === 'listings' || b.type === 'market') && (
                                            <label className="text-sm">
                                                Title
                                                <input
                                                    className={field}
                                                    value={b.title ?? ''}
                                                    maxLength={150}
                                                    onChange={(e) => set(i, { title: e.target.value })}
                                                />
                                            </label>
                                        )}
                                        {b.type === 'article' && (
                                            <label className="text-sm">
                                                Article
                                                <textarea
                                                    className={field}
                                                    rows={6}
                                                    maxLength={5000}
                                                    value={b.text ?? ''}
                                                    onChange={(e) => set(i, { text: e.target.value })}
                                                />
                                            </label>
                                        )}
                                        {b.type === 'button' && (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                <label className="text-sm">
                                                    Button words
                                                    <input
                                                        className={field}
                                                        value={b.label ?? ''}
                                                        maxLength={60}
                                                        onChange={(e) => set(i, { label: e.target.value })}
                                                    />
                                                </label>
                                                <label className="text-sm">
                                                    Link
                                                    <input
                                                        className={field}
                                                        type="url"
                                                        value={b.url ?? ''}
                                                        maxLength={500}
                                                        onChange={(e) => set(i, { url: e.target.value })}
                                                    />
                                                </label>
                                            </div>
                                        )}
                                        {b.type === 'listings' && (
                                            <fieldset className="text-sm">
                                                <legend className="font-medium">Homes (up to 6)</legend>
                                                <div className="mt-1 grid max-h-48 gap-1 overflow-y-auto">
                                                    {listings.map((l) => {
                                                        const ids = b.ids ?? [];
                                                        const on = ids.includes(l.id);
                                                        return (
                                                            <label key={l.id} className="flex items-center gap-2">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={on}
                                                                    disabled={!on && ids.length >= 6}
                                                                    onChange={() =>
                                                                        set(i, { ids: on ? ids.filter((x) => x !== l.id) : [...ids, l.id] })
                                                                    }
                                                                />
                                                                {l.label}
                                                            </label>
                                                        );
                                                    })}
                                                </div>
                                            </fieldset>
                                        )}
                                        {b.type === 'market' && (
                                            <p className="text-brand-muted text-sm">
                                                {plural(b.rows?.length ?? 0, 'row')} of suburb prices from Soldly’s data.
                                            </p>
                                        )}
                                    </fieldset>
                                    <InputError message={errors[`blocks.${i}`]} />
                                </li>
                            ))}
                        </ol>
                        <InputError message={errors.blocks} />
                        {editable && (
                            <div className="mt-3 flex flex-wrap gap-2">
                                <span className="self-center text-sm">Add:</span>
                                {addable.map((t) => (
                                    <button
                                        key={t}
                                        type="button"
                                        className={ghost}
                                        disabled={blocks.length >= 20}
                                        onClick={() => {
                                            setBlocks([...blocks, fresh(t)]);
                                            setDirty(true);
                                        }}
                                    >
                                        {blockLabel[t]}
                                    </button>
                                ))}
                            </div>
                        )}
                    </SectionCard>
                    <SectionCard title="Who gets it">
                        <fieldset disabled={!editable} className="grid gap-2 text-sm">
                            {Object.entries(groups).map(([k, label]) => (
                                <label key={k} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={audience.groups.includes(k)}
                                        onChange={(e) => {
                                            setAudience({
                                                ...audience,
                                                groups: e.target.checked ? [...audience.groups, k] : audience.groups.filter((g) => g !== k),
                                            });
                                            setDirty(true);
                                        }}
                                    />
                                    {label}
                                </label>
                            ))}
                            <label className="mt-1">
                                Only people tagged (optional)
                                <input
                                    className={field}
                                    value={audience.tag}
                                    maxLength={40}
                                    onChange={(e) => {
                                        setAudience({ ...audience, tag: e.target.value });
                                        setDirty(true);
                                    }}
                                />
                            </label>
                            {can_manage && (
                                <label className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={audience.everyone}
                                        onChange={(e) => {
                                            setAudience({ ...audience, everyone: e.target.checked });
                                            setDirty(true);
                                        }}
                                    />
                                    Send to the whole agency’s contacts, not just mine
                                </label>
                            )}
                        </fieldset>
                        <p className="mt-3 text-sm">
                            {dirty
                                ? 'Save to see how many people this reaches.'
                                : `${plural(audience_count, 'person', 'people')} who agreed to marketing email.`}
                        </p>
                    </SectionCard>
                    {editable && (
                        <SectionCard title="Send">
                            <div className="flex flex-wrap items-end gap-2">
                                <button type="button" className={ghost} onClick={() => save()}>
                                    Save draft
                                </button>
                                <label className="text-sm">
                                    Send later (optional)
                                    <input type="datetime-local" className={field} value={at} onChange={(e) => setAt(e.target.value)} />
                                </label>
                                <button type="button" className={button} onClick={send}>
                                    {at ? 'Schedule' : 'Send now'}
                                </button>
                                {newsletter.status === 'waiting' && can_manage && (
                                    <button
                                        type="button"
                                        className={button}
                                        onClick={() => router.post(`${base}/approve`, {}, { preserveScroll: true })}
                                    >
                                        Approve and send
                                    </button>
                                )}
                                {(newsletter.status === 'scheduled' || newsletter.status === 'waiting') && (
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() => router.post(`${base}/cancel`, {}, { preserveScroll: true })}
                                    >
                                        Cancel the send
                                    </button>
                                )}
                            </div>
                            <InputError message={errors.send ?? errors.at} />
                        </SectionCard>
                    )}
                </div>
                <SectionCard title="Preview">
                    <iframe title="Newsletter preview" srcDoc={preview} sandbox="" className="border-brand-line h-[720px] w-full rounded-xl border" />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
