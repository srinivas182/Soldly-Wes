import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, CheckCircle2, ChevronLeft, ChevronRight, ImagePlus, Lock, Sparkles } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { AiDraft } from '@/components/soldly/ai-draft';
import { type AiState, AiWriter } from '@/components/soldly/ai-writer';
import { type Demand, DemandSummary } from '@/components/soldly/demand-summary';
import { ListingScorePanel, type ScoreResult } from '@/components/soldly/listing-score';
import { ListingStatusControls } from '@/components/soldly/listing-status';
import { MarketingPieces } from '@/components/soldly/marketing-pieces';
import { type EnhanceAllowance, type MediaItem, MediaManager, type PhotoCoachSummary } from '@/components/soldly/media-manager';
import { PackageJobsChecklist, type PackageJobsData } from '@/components/soldly/package-jobs';
import { PageHeader } from '@/components/soldly/page-header';
import { PortalChoice, type PortalExtras } from '@/components/soldly/portal-choice';
import { type PortalRow, PortalStatusPanel } from '@/components/soldly/portal-status';
import { PrivateNumber, type PrivateNumberData } from '@/components/soldly/private-number';
import { SreAccountConsent, type SreAccountPanel } from '@/components/soldly/sre-account-consent';
import { type SreListingPackages, SrePackagePicker } from '@/components/soldly/sre-package-picker';
import { listingStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';
import { type SharedData } from '@/types';

export interface StudioField {
    key: string;
    label: string;
    type: 'select' | 'number' | 'decimal' | 'money' | 'text' | 'textarea' | 'checkbox' | 'date' | 'datetime' | 'features';
    options?: Record<string, string>;
    groups?: Record<string, Record<string, string>>;
    /** Sprint 71.1: each group's heading, and what each accessibility item means. */
    group_labels?: Record<string, string>;
    meanings?: Record<string, string>;
    help?: string;
    suffix?: string;
    required?: boolean;
}

export interface StudioSection {
    key: string;
    title: string;
    fields: StudioField[];
}

type Value = string | number | boolean | string[] | null;

export interface StudioListing {
    id: string;
    address: string;
    category: string;
    listing_type: string;
    status: string;
    status_label: string;
    state: string;
    sections: StudioSection[];
    values: Record<string, Value>;
    price_display: string | null;
    warnings: string[];
    missing: string | null;
    /** What is still needed before it can be sent for approval, with the step to fix it (Sprint 51.2). */
    still_needed?: { key: string; label: string; fix: string; step: string }[];
    /** Sprint 71.3: a private seller's portals and the price of each extra one. */
    portal_extras?: PortalExtras | null;
    private_number?: PrivateNumberData | null;
    photos: number;
    has_package: boolean;
    wording?: { key: string; message: string; found: string }[];
    ai?: AiState;
    score?: ScoreResult;
    photoCoach?: PhotoCoachSummary;
    enhance?: EnhanceAllowance;
    publicUrl?: string | null;
    statusOptions?: Record<string, string>;
    agency_led?: boolean;
    portals?: PortalRow[];
    /** SRE packages for agency listings (Sprint 31.2). */
    sre_packages?: SreListingPackages | null;
}

interface StudioProps {
    area: Extract<AreaKey, 'seller' | 'agency' | 'agent' | 'admin'>;
    base: string;
    listing: StudioListing;
    canEdit: boolean;
    lockReason: string | null;
    fixedFields?: string[];
    media: MediaItem[];
    mediaLimits: { max_photos: number; max_floor_plans: number; max_documents: number; max_upload_kb: number };
    docKinds: Record<string, string>;
    legal?: { done: number; total: number; blocking_live: number; blocking_signing: number };
    demand?: Demand | null;
    /** Sprint 31.3: the lead agent's socialrealestate.ai account, asked for with consent. */
    sreAccount?: ({ mine: true } & SreAccountPanel) | { mine: false; agent: string } | null;
    /** Sprint 15C.3: what the package promises the seller, as the agent's checklist. */
    packageJobs?: PackageJobsData | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2 disabled:bg-gray-50';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

function FieldInput({
    f,
    value,
    disabled,
    error,
    onChange,
}: {
    f: StudioField;
    value: Value;
    disabled: boolean;
    error?: string;
    onChange: (v: Value) => void;
}) {
    const id = `f-${f.key.replace(/\./g, '-')}`;
    const describedBy = [f.help ? `${id}-help` : null, error ? `${id}-error` : null].filter(Boolean).join(' ') || undefined;
    const label = (
        <label htmlFor={id} className="font-medium">
            {f.label}
            {f.required && <span className="text-brand-muted font-normal"> (needed before it goes live)</span>}
        </label>
    );
    const help = f.help && (
        <p id={`${id}-help`} className="text-brand-muted mt-1 text-sm">
            {f.help}
        </p>
    );
    const err = error && (
        <p id={`${id}-error`} className="text-tone-red-fg mt-1 text-sm" role="alert">
            {error}
        </p>
    );

    if (f.type === 'checkbox') {
        return (
            <div>
                <label htmlFor={id} className="flex items-start gap-3">
                    <input
                        id={id}
                        type="checkbox"
                        className="mt-1 size-5"
                        disabled={disabled}
                        checked={Boolean(value)}
                        aria-describedby={describedBy}
                        onChange={(e) => onChange(e.target.checked)}
                    />
                    <span className="font-medium">{f.label}</span>
                </label>
                {help}
                {err}
            </div>
        );
    }

    if (f.type === 'features') {
        const chosen = Array.isArray(value) ? value : [];
        return (
            <fieldset aria-describedby={describedBy}>
                <legend className="sr-only">{f.label}</legend>
                <div className="space-y-5">
                    {Object.entries(f.groups ?? {}).map(([group, items]) => (
                        <div key={group}>
                            <p className="mb-2 font-semibold">{f.group_labels?.[group] ?? group}</p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {Object.entries(items).map(([slug, name]) => (
                                    <label
                                        key={slug}
                                        className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 ${chosen.includes(slug) ? 'border-brand-green bg-brand-mint/40' : 'border-brand-line bg-white'}`}
                                    >
                                        <input
                                            type="checkbox"
                                            className="size-5"
                                            disabled={disabled}
                                            checked={chosen.includes(slug)}
                                            onChange={(e) => onChange(e.target.checked ? [...chosen, slug] : chosen.filter((s) => s !== slug))}
                                        />
                                        <span>
                                            {name}
                                            {f.meanings?.[slug] && <span className="text-brand-muted block text-xs">{f.meanings[slug]}</span>}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
                {err}
            </fieldset>
        );
    }

    if (f.type === 'select') {
        return (
            <div>
                {label}
                <select
                    id={id}
                    className={field}
                    disabled={disabled}
                    value={value === null ? '' : String(value)}
                    aria-describedby={describedBy}
                    aria-invalid={error ? true : undefined}
                    onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)}
                >
                    <option value="">Choose</option>
                    {f.groups
                        ? Object.entries(f.groups).map(([group, items]) => (
                              <optgroup key={group} label={group.charAt(0).toUpperCase() + group.slice(1)}>
                                  {Object.entries(items).map(([v, l]) => (
                                      <option key={v} value={v}>
                                          {l}
                                      </option>
                                  ))}
                              </optgroup>
                          ))
                        : Object.entries(f.options ?? {}).map(([v, l]) => (
                              <option key={v} value={v}>
                                  {l}
                              </option>
                          ))}
                </select>
                {help}
                {err}
            </div>
        );
    }

    if (f.type === 'textarea') {
        const text = typeof value === 'string' ? value : '';
        return (
            <div>
                {label}
                <textarea
                    id={id}
                    rows={10}
                    className={field}
                    disabled={disabled}
                    value={text}
                    aria-describedby={describedBy}
                    onChange={(e) => onChange(e.target.value)}
                />
                <p className="text-brand-muted mt-1 text-sm">{text.trim() === '' ? 0 : text.trim().split(/\s+/).length} words</p>
                {help}
                {err}
            </div>
        );
    }

    const numeric = f.type === 'number' || f.type === 'decimal' || f.type === 'money';
    const inputType = f.type === 'date' ? 'date' : f.type === 'datetime' ? 'datetime-local' : 'text';
    return (
        <div>
            {label}
            <input
                id={id}
                type={inputType}
                inputMode={f.type === 'decimal' ? 'decimal' : numeric ? 'numeric' : undefined}
                className={field}
                disabled={disabled}
                maxLength={f.key === 'headline' ? 80 : undefined}
                value={value === null || value === undefined ? '' : String(value)}
                aria-describedby={describedBy}
                aria-invalid={error ? true : undefined}
                onChange={(e) => {
                    const raw = f.type === 'money' ? e.target.value.replace(/[$,\s]/g, '') : e.target.value;
                    onChange(raw === '' ? null : numeric && f.type !== 'decimal' && /^\d+$/.test(raw) ? Number(raw) : raw);
                }}
            />
            {f.key === 'headline' && <p className="text-brand-muted mt-1 text-sm">{String(value ?? '').length} of 80 characters</p>}
            {help}
            {err}
        </div>
    );
}

/**
 * The Listing Studio: one form for every kind of property, in short steps, saved as you go.
 * Sellers, agency staff and the SoldSolo team all use it.
 */
/** Signed out (401), page expired (419) or a new version is live (409): the page needs a refresh. */
const OUT_OF_DATE = [401, 409, 419];

export default function Studio({
    area,
    base,
    listing: initial,
    canEdit,
    lockReason,
    fixedFields = [],
    media: initialMedia,
    mediaLimits,
    docKinds,
    legal,
    demand,
    sreAccount = null,
    packageJobs = null,
}: StudioProps) {
    const [media, setMedia] = useState(initialMedia);
    const [listing, setListing] = useState(initial);
    // A solo agent publishes their own listings; there is nobody to send them to (story test, 29 Dec 2026).
    const solo = usePage<SharedData>().props.currentAgency?.solo === true;
    const [values, setValues] = useState(initial.values);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [status, setStatus] = useState<'idle' | 'saving' | 'saved' | 'error' | 'stale'>('idle');
    // QA, 2 Jan 2027 (Srini agreed): every listing opens on page 1; a new seller listing shows "Let AI write your listing" there.
    const [step, setStep] = useState(0);
    const [aiStartHidden, setAiStartHidden] = useState(() => {
        try {
            return window.localStorage.getItem(`ai-start-skipped:${initial.id}`) === '1';
        } catch {
            return false;
        }
    });
    const pending = useRef<Record<string, Value>>({});
    const aiFields = useRef<Set<string>>(new Set());
    const timer = useRef<number | undefined>(undefined);

    // Wes's minutes (31 Dec 2026): photos and documents before the headline and description, so "Write it for me" can
    // use them. Sprint 71.9 (Srini, after Parul's set 3): just above "Headline and description", not first.
    const sectionSteps = listing.sections.map((s) => ({ key: s.key, title: s.title }));
    const wordsAt = sectionSteps.findIndex((s) => s.key === 'words');
    const photosStep = { key: 'photos', title: 'Photos and documents' };
    const steps = [
        ...(wordsAt < 0 ? [...sectionSteps, photosStep] : [...sectionSteps.slice(0, wordsAt), photosStep, ...sectionSteps.slice(wordsAt)]),
        { key: 'review', title: 'Review' },
    ];
    const current = steps[Math.min(step, steps.length - 1)];

    const flush = useCallback(async () => {
        const body: Record<string, unknown> = { ...pending.current };
        pending.current = {};
        if (aiFields.current.size > 0) {
            body.ai_fields = Array.from(aiFields.current);
            aiFields.current = new Set();
        }
        if (Object.keys(body).length === 0) {
            return;
        }
        setStatus('saving');
        try {
            const response = await fetch(base, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });
            const json = OUT_OF_DATE.includes(response.status) ? {} : await response.json();
            if (response.ok) {
                setListing(json.listing as StudioListing);
                setErrors((e) => Object.fromEntries(Object.entries(e).filter(([k]) => !(k in body))));
                setStatus('saved');
            } else if (OUT_OF_DATE.includes(response.status)) {
                // The page was open from before a sign-in timed out or a new version went live
                // (OVER-02, 19 Dec 2026): say so, keep what was typed, and offer a refresh.
                const { ai_fields: _ai, ...unsaved } = body; // eslint-disable-line @typescript-eslint/no-unused-vars
                pending.current = { ...(unsaved as Record<string, Value>), ...pending.current };
                setStatus('stale');
            } else if (response.status === 422) {
                setErrors((e) => ({
                    ...e,
                    ...Object.fromEntries(Object.entries(json.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]])),
                }));
                setStatus('error');
            } else {
                setStatus('error');
            }
        } catch {
            setStatus('error');
        }
    }, [base]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const change = (key: string, value: Value, fromAi = false) => {
        if (fromAi) {
            aiFields.current.add(key);
        } else {
            aiFields.current.delete(key);
        }
        setValues((v) => ({ ...v, [key]: value }));
        pending.current[key] = value;
        window.clearTimeout(timer.current);
        // Choices that change the form save straight away; typing waits for a pause.
        const instant = fromAi || ['property_type', 'sale_method', 'price_mode'].includes(key) || typeof value === 'boolean' || Array.isArray(value);
        timer.current = window.setTimeout(() => void flush(), instant ? 0 : 700);
    };

    // Parul, 31 Dec set 3 (Sprint 71.9): moving on keeps your place; only if the step's top is out of sight does the
    // page move, to the step itself rather than the top of the page.
    const stepPanel = useRef<HTMLElement>(null);
    const go = (i: number) => {
        void flush();
        setStep(i);
        requestAnimationFrame(() => {
            const panel = stepPanel.current;
            if (panel && panel.getBoundingClientRect().top < 0) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            panel?.querySelector<HTMLElement>('#step-title')?.focus({ preventScroll: true });
        });
    };

    const section = listing.sections.find((s) => s.key === current.key);
    const saveText = {
        idle: '',
        saving: 'Saving…',
        saved: 'All changes saved',
        error: 'Could not save. Check the highlighted fields.',
        stale: 'This page is out of date. Refresh the page to keep saving.',
    }[status];

    return (
        <BackOfficeShell area={area} title={`Edit ${listing.address}`}>
            <PageHeader
                title={listing.address}
                description={
                    !canEdit
                        ? 'Your listing.'
                        : area === 'seller' && ['active', 'under_offer'].includes(listing.status)
                          ? 'Your listing is live. Changes save as you go and update your listing page and the portals.'
                          : area === 'seller' || area === 'agent'
                            ? 'Your listing. Changes save as you go.'
                            : 'Editing as the approver. Changes save as you go.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={`${base}/preview`}
                            target="_blank"
                            rel="noopener"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Preview as buyers see it<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                        <StatusBadge tone={listingStatusTone[listing.status]}>{listing.status_label}</StatusBadge>
                    </div>
                }
            />
            {!canEdit && lockReason && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 flex items-start gap-2 rounded-2xl px-5 py-4">
                    <Lock className="mt-0.5 size-5 shrink-0" aria-hidden="true" /> {lockReason}
                </p>
            )}

            {(listing.publicUrl || (area !== 'seller' && listing.statusOptions && Object.keys(listing.statusOptions).length > 0)) && (
                <div className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4">
                    {listing.publicUrl && (
                        <a href={listing.publicUrl} target="_blank" rel="noreferrer" className="text-brand-green font-medium underline">
                            View the listing page<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                    )}
                    {area !== 'seller' && listing.statusOptions && (
                        <ListingStatusControls base={base} options={listing.statusOptions} address={listing.address} />
                    )}
                </div>
            )}

            {packageJobs && <PackageJobsChecklist data={packageJobs} base={base} />}

            {legal && legal.total > 0 && area !== 'admin' && (
                <Link
                    href={`${base}/legal`}
                    className={`mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border px-5 py-4 ${legal.blocking_live > 0 ? 'bg-tone-orange-bg text-tone-orange-fg border-transparent' : 'border-brand-line bg-white'}`}
                >
                    <span className="flex items-center gap-2 font-semibold">
                        {legal.blocking_live > 0 ? (
                            <AlertTriangle className="size-5" aria-hidden="true" />
                        ) : (
                            <CheckCircle2 className="text-brand-green size-5" aria-hidden="true" />
                        )}
                        Legal and documents: {legal.done} of {legal.total} done
                    </span>
                    <span className="text-sm">
                        {legal.blocking_live > 0
                            ? `${legal.blocking_live} needed before it can go live`
                            : legal.blocking_signing > 0
                              ? `${legal.blocking_signing} needed before a buyer signs`
                              : 'See your state checklist'}
                    </span>
                </Link>
            )}

            {demand && area !== 'admin' && (
                <section className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4" aria-label="Buyers for this home">
                    <DemandSummary demand={demand} subject="this home" listed={['active', 'under_offer'].includes(listing.status)} />
                </section>
            )}

            {listing.photos > 0 && <MarketingPieces base={base} hasPhotos={listing.photos > 0} />}
            {area !== 'admin' && (
                <p className="mb-5 text-sm">
                    <Link href={`${base}/languages`} className="underline">
                        Other languages for overseas buyers
                    </Link>
                </p>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                <div className="space-y-4">
                    {listing.score && <ListingScorePanel result={listing.score} />}
                    <nav aria-label="Listing steps">
                        <p className="text-brand-muted mb-2 text-sm lg:hidden">
                            Step {step + 1} of {steps.length}
                        </p>
                        <ol className="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:overflow-visible">
                            {steps.map((s, i) => (
                                <li key={s.key} className="shrink-0">
                                    <button
                                        type="button"
                                        onClick={() => go(i)}
                                        aria-current={i === step ? 'step' : undefined}
                                        className={`flex min-h-11 w-full items-center gap-2 rounded-xl px-3 text-left text-sm font-medium ${i === step ? 'bg-brand-ink text-white' : 'bg-white'}`}
                                    >
                                        <span className="inline-flex size-6 items-center justify-center rounded-full border text-xs">{i + 1}</span>
                                        {s.title}
                                    </button>
                                </li>
                            ))}
                        </ol>
                    </nav>
                </div>

                <section
                    ref={stepPanel}
                    aria-labelledby="step-title"
                    className="border-brand-line min-w-0 scroll-mt-20 rounded-2xl border bg-white p-5 sm:p-6"
                >
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="step-title" tabIndex={-1} className="text-xl font-semibold outline-none">
                            {current.title}
                        </h2>
                        <p
                            className={`text-sm ${status === 'error' || status === 'stale' ? 'text-tone-red-fg' : 'text-brand-muted'}`}
                            role="status"
                            aria-live="polite"
                        >
                            {status === 'saved' && <Check className="mr-1 inline size-4" aria-hidden="true" />}
                            {saveText}
                            {status === 'stale' && (
                                <button type="button" className="ml-2 font-semibold underline" onClick={() => window.location.reload()}>
                                    Refresh
                                </button>
                            )}
                        </p>
                    </div>

                    {step === 0 &&
                        area === 'seller' &&
                        listing.ai?.available &&
                        !aiStartHidden &&
                        media.filter((m) => m.type === 'photo').length === 0 &&
                        !values.headline &&
                        !values.description && (
                            <section
                                aria-labelledby="ai-start-title"
                                className="from-brand-mint/60 border-brand-line mb-6 rounded-2xl border bg-gradient-to-br to-white p-5"
                            >
                                <h3 id="ai-start-title" className="flex items-center gap-2 text-lg font-semibold">
                                    <Sparkles className="size-5" aria-hidden="true" /> Let AI write your listing
                                </h3>
                                <p className="mt-1 max-w-xl text-sm">
                                    Add your photos and AI writes the headline, the description and the features from them, in 30 seconds to a minute.
                                    You check everything before it goes anywhere.
                                </p>
                                <div className="mt-3 flex flex-wrap items-center gap-3">
                                    <button
                                        type="button"
                                        className="bg-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white"
                                        onClick={() => {
                                            const i = steps.findIndex((st) => st.key === 'photos');
                                            if (i >= 0) go(i);
                                        }}
                                    >
                                        <ImagePlus className="size-5" aria-hidden="true" /> Add photos
                                    </button>
                                    <button
                                        type="button"
                                        className="min-h-11 text-sm font-semibold underline"
                                        onClick={() => {
                                            setAiStartHidden(true);
                                            try {
                                                window.localStorage.setItem(`ai-start-skipped:${listing.id}`, '1');
                                            } catch {
                                                // a private window may refuse storage: it is hidden for now anyway
                                            }
                                        }}
                                    >
                                        Skip this, I&apos;ll fill it in myself
                                    </button>
                                </div>
                            </section>
                        )}

                    {current.key === 'words' && listing.ai && (
                        <AiWriter
                            base={base}
                            ai={listing.ai}
                            photos={media.filter((m) => m.type === 'photo').length}
                            hasDescription={Boolean(values.description)}
                            disabled={!canEdit}
                            onListing={(updated) => {
                                const next = updated as StudioListing;
                                setListing(next);
                                setValues((v) => ({ ...v, features: next.values.features }));
                            }}
                            onUse={(fieldKey, text) => change(fieldKey, text, true)}
                        />
                    )}

                    {section && (
                        <div className="grid gap-5 sm:grid-cols-2">
                            {section.fields.map((f) => (
                                <div
                                    key={f.key}
                                    className={
                                        ['textarea', 'features', 'checkbox'].includes(f.type) || f.key === 'headline' || f.key === 'property_type'
                                            ? 'sm:col-span-2'
                                            : ''
                                    }
                                >
                                    <FieldInput
                                        f={
                                            fixedFields.includes(f.key)
                                                ? { ...f, help: 'Fixed once your listing is live. Contact us if it is wrong.' }
                                                : f
                                        }
                                        value={values[f.key] ?? null}
                                        disabled={!canEdit || fixedFields.includes(f.key)}
                                        error={errors[f.key]}
                                        onChange={(v) => change(f.key, v)}
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    {current.key === 'words' && (listing.wording?.length ?? 0) > 0 && (
                        <ul className="mt-5 space-y-2">
                            {listing.wording?.map((w) => (
                                <li key={w.key + w.found} className="bg-tone-orange-bg text-tone-orange-fg flex gap-2 rounded-xl p-3 text-sm">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                    <span>
                                        “{w.found}”: {w.message}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {current.key === 'words' && listing.ai && Object.keys(listing.ai.assisted).length > 0 && (
                        <p className="text-brand-muted mt-3 text-sm">
                            {Object.entries(listing.ai.assisted)
                                .map(
                                    ([f, how]) =>
                                        `${f === 'headline' ? 'Headline' : 'Description'}: ${how === 'ai' ? 'written by the AI' : 'written by the AI, then edited'}`,
                                )
                                .join(' · ')}
                            . The approver sees this.
                        </p>
                    )}

                    {current.key === 'price' && listing.listing_type === 'sale' && (
                        <div className="mt-5 space-y-2">
                            {listing.price_display && (
                                <p>
                                    Buyers will see: <strong>{listing.price_display}</strong>
                                </p>
                            )}
                            {listing.warnings.map((w) => (
                                <p key={w} className="bg-tone-orange-bg text-tone-orange-fg flex gap-2 rounded-xl p-3 text-sm">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {w}
                                </p>
                            ))}
                        </div>
                    )}

                    {current.key === 'photos' && listing.ai && (
                        <AiDraft
                            base={base}
                            ai={listing.ai}
                            photos={media.filter((m) => m.type === 'photo').length}
                            headline={typeof values.headline === 'string' ? values.headline : null}
                            disabled={!canEdit}
                            onListing={(updated, nextMedia) => {
                                const next = updated as StudioListing;
                                setListing(next);
                                setValues((v) => ({ ...v, ...next.values }));
                                if (Array.isArray(nextMedia)) {
                                    setMedia(nextMedia as typeof media);
                                }
                            }}
                            onHeadline={(text) => change('headline', text, true)}
                            onSeeWords={() => {
                                const i = steps.findIndex((s) => s.key === 'words');
                                if (i >= 0) go(i);
                            }}
                            onLooksGood={() => {
                                const i = steps.findIndex((s) => s.key === 'review');
                                if (i >= 0) go(i);
                            }}
                        />
                    )}

                    {current.key === 'photos' && (
                        <MediaManager
                            base={base}
                            media={media}
                            limits={mediaLimits}
                            docKinds={docKinds}
                            state={listing.state}
                            disabled={!canEdit}
                            coach={listing.photoCoach}
                            enhance={listing.enhance ?? null}
                            onChange={(next, updated) => {
                                setMedia(next);
                                setListing(updated as StudioListing);
                            }}
                        />
                    )}

                    {current.key === 'review' && (
                        <div className="space-y-4">
                            {listing.score && <ListingScorePanel result={listing.score} showParts />}
                            {listing.portals && (
                                <PortalStatusPanel
                                    portals={listing.portals}
                                    onFix={(key) => {
                                        const i = steps.findIndex((s) => s.key === key);
                                        if (i >= 0) go(i);
                                    }}
                                />
                            )}
                            {sreAccount?.mine === true && <SreAccountConsent sre={sreAccount} action={`/${area}/socialrealestate/account`} />}
                            {sreAccount?.mine === false && (
                                <p className="bg-tone-blue-bg text-tone-blue-fg rounded-xl p-3 text-sm">
                                    socialrealestate.ai is waiting for {sreAccount.agent || 'the lead agent'} to agree to their account being created.
                                </p>
                            )}
                            {listing.sre_packages && (area === 'agency' || area === 'agent') && (
                                <SrePackagePicker sre={listing.sre_packages} base={base} />
                            )}
                            {area === 'seller' && listing.portal_extras && (
                                <PortalChoice
                                    base={base}
                                    extras={listing.portal_extras}
                                    disabled={!canEdit || !(listing.status === 'draft' || listing.status === 'withdrawn')}
                                />
                            )}
                            {area === 'seller' && listing.private_number && <PrivateNumber listingId={listing.id} data={listing.private_number} />}
                            {(listing.still_needed ?? []).length > 0 ? (
                                <div className="bg-tone-orange-bg text-tone-orange-fg rounded-xl p-4" role="status">
                                    <p className="flex gap-2 font-semibold">
                                        <AlertTriangle className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                        Still to add before it can be sent for approval
                                    </p>
                                    <ul className="mt-2 space-y-2">
                                        {(listing.still_needed ?? []).map((n) => (
                                            <li
                                                key={n.key}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white/70 px-3 py-2 text-sm"
                                            >
                                                <span>
                                                    <strong>{n.label}:</strong> {n.fix}
                                                </span>
                                                <button
                                                    type="button"
                                                    className="text-brand-ink min-h-9 font-semibold underline underline-offset-4"
                                                    aria-label={`Fix: ${n.label}`}
                                                    onClick={() => {
                                                        const i = steps.findIndex((st) => st.key === n.step);
                                                        if (i >= 0) go(i);
                                                    }}
                                                >
                                                    Fix
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ) : (
                                <p className="bg-tone-green-bg text-tone-green-fg flex gap-2 rounded-xl p-4">
                                    <CheckCircle2 className="mt-0.5 size-5 shrink-0" aria-hidden="true" /> Everything buyers need is in. It can be
                                    sent for approval.
                                </p>
                            )}
                            {listing.warnings.map((w) => (
                                <p key={w} className="text-tone-orange-fg text-sm">
                                    {w}
                                </p>
                            ))}
                            {area !== 'seller' && listing.agency_led && (listing.status === 'draft' || listing.status === 'withdrawn') && (
                                <div className="flex flex-wrap items-center gap-3">
                                    <a
                                        href={`${base}/preview`}
                                        className="border-brand-line inline-flex min-h-12 items-center rounded-full border bg-white px-6 font-medium"
                                    >
                                        Preview first
                                    </a>
                                    <button
                                        type="button"
                                        disabled={!canEdit || (listing.still_needed ?? []).length > 0}
                                        onClick={() => router.post(`${base}/submit`, {}, { preserveScroll: true })}
                                        className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                                    >
                                        {solo ? 'Publish' : 'Send for approval'}
                                    </button>
                                    <span className="text-brand-muted text-sm">
                                        {solo
                                            ? 'It goes live straight away and is sent to the portals.'
                                            : 'Your principal or admin approves it, then it goes live and to the portals.'}
                                    </span>
                                    <SubmitMessage />
                                </div>
                            )}
                            {area === 'seller' &&
                                (listing.status === 'draft' || listing.status === 'withdrawn') &&
                                (listing.has_package ? (
                                    <div className="flex flex-wrap items-center gap-3">
                                        <a
                                            href={`${base}/preview`}
                                            className="border-brand-line inline-flex min-h-12 items-center rounded-full border bg-white px-6 font-medium"
                                        >
                                            Preview first
                                        </a>
                                        <button
                                            type="button"
                                            disabled={!canEdit || (listing.still_needed ?? []).length > 0}
                                            onClick={() => router.post(`/seller/listings/${listing.id}/submit`)}
                                            className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                                        >
                                            Submit for approval
                                        </button>
                                    </div>
                                ) : (
                                    <Link
                                        href={`/seller/listings/${listing.id}/package`}
                                        className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white"
                                    >
                                        Choose a package to publish
                                    </Link>
                                ))}
                        </div>
                    )}

                    <div className="border-brand-line mt-8 flex justify-between gap-3 border-t pt-5">
                        <button
                            type="button"
                            className="inline-flex min-h-11 items-center gap-1 rounded-full px-4 text-sm font-semibold disabled:opacity-40"
                            disabled={step === 0}
                            onClick={() => go(step - 1)}
                        >
                            <ChevronLeft className="size-4" aria-hidden="true" /> Back
                        </button>
                        {step < steps.length - 1 && (
                            <button
                                type="button"
                                className="bg-brand-ink inline-flex min-h-11 items-center gap-1 rounded-full px-5 text-sm font-semibold text-white"
                                onClick={() => go(step + 1)}
                            >
                                Next: {steps[step + 1].title} <ChevronRight className="size-4" aria-hidden="true" />
                            </button>
                        )}
                    </div>
                </section>
            </div>
        </BackOfficeShell>
    );
}

/** What the server said after "Send for approval" (Sprint 48.25). */
function SubmitMessage() {
    const { flash, errors } = usePage<SharedData>().props;
    const error = (errors as Record<string, string> | undefined)?.listing;
    if (error) {
        return (
            <p role="alert" className="text-tone-red-fg w-full text-sm font-medium">
                {error}
            </p>
        );
    }

    return typeof flash?.status === 'string' && flash.status.startsWith('Sent for approval') ? (
        <p role="status" className="bg-tone-green-bg text-tone-green-fg w-full rounded-xl px-4 py-2 text-sm font-medium">
            {flash.status}
        </p>
    ) : null;
}
