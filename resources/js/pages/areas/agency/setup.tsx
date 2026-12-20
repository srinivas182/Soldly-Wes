import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { type AgencyOffice, AgencyOffices } from '@/components/soldly/agency-offices';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Checklist, SetupChecklist } from '@/components/soldly/setup-checklist';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface SetupProps {
    agency: {
        name: string;
        legal_name: string | null;
        abn: string | null;
        abn_checked: boolean;
        abn_lookup?: boolean;
        gst_registered: boolean;
        phone: string | null;
        licence_number: string | null;
        licence_state: string | null;
        licence_verified: boolean;
    };
    storefront: { name: string; tagline: string | null; primary_color: string; logo_url: string | null; url: string } | null;
    subscription: { plan: string; status: string; status_label: string; trial_days_left: number | null; has_card: boolean } | null;
    states: string[];
    offices?: AgencyOffice[];
    officeLimit?: number | null;
    canEdit: boolean;
    checklist: Checklist;
    moving?: { answered: boolean; source: string | null; sources: { key: string; label: string; api: boolean }[] };
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2 disabled:bg-gray-50';
const button = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';

/** Agency onboarding: business details and licence, storefront brand, and what is left to do. */
export default function Setup({
    agency,
    storefront,
    subscription,
    states,
    offices = [],
    officeLimit = null,
    canEdit,
    checklist,
    moving,
}: SetupProps) {
    const { flash } = usePage<SharedData>().props;
    const details = useForm({
        name: agency.name,
        phone: agency.phone ?? '',
        licence_number: agency.licence_number ?? '',
        licence_state: agency.licence_state ?? '',
    });
    const brand = useForm({
        name: storefront?.name ?? '',
        tagline: storefront?.tagline ?? '',
        primary_color: storefront?.primary_color ?? '#1F5C4A',
        logo: null as File | null,
        remove_logo: false as boolean,
    });

    const saveDetails: FormEventHandler = (e) => {
        e.preventDefault();
        details.put('/agency/setup/details', { preserveScroll: true });
    };
    const saveBrand: FormEventHandler = (e) => {
        e.preventDefault();
        brand.post('/agency/setup/brand', { preserveScroll: true, forceFormData: true, onSuccess: () => brand.setData('logo', null) });
    };

    return (
        <BackOfficeShell area="agency" title="Set up your agency">
            <PageHeader
                title="Set up your agency"
                description={
                    subscription
                        ? `${subscription.plan} plan · ${subscription.status_label}${subscription.trial_days_left !== null ? `, ${subscription.trial_days_left} days left` : ''}`
                        : undefined
                }
            />
            {flash.status === 'trial-started' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Your free trial has started. Here is what to do next.
                </p>
            )}
            <SetupChecklist checklist={checklist} />
            {moving && !moving.answered && canEdit && <ComingFrom moving={moving} />}

            <div className="grid gap-5 xl:grid-cols-2">
                <SectionCard title="Business details and licence">
                    <form id="licence" onSubmit={saveDetails} className="space-y-4" noValidate>
                        <dl className="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <dt className="text-brand-muted">Legal name</dt>
                                <dd className="font-medium">{agency.legal_name ?? 'Not set'}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">ABN</dt>
                                <dd className="font-medium">
                                    {agency.abn ?? 'Not set'}
                                    {agency.abn_checked && <span className="text-tone-green-fg"> · checked</span>}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">GST</dt>
                                <dd className="font-medium">{agency.gst_registered ? 'Registered' : 'Not registered'}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Licence</dt>
                                <dd className="flex items-center gap-1 font-medium">
                                    {agency.licence_verified ? (
                                        <>
                                            <CheckCircle2 className="text-brand-green size-4" aria-hidden="true" /> Verified
                                        </>
                                    ) : (
                                        <>
                                            <Clock className="size-4" aria-hidden="true" /> Being checked
                                        </>
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <div>
                            <label htmlFor="agency-name" className="font-medium">
                                Trading name
                            </label>
                            <input
                                id="agency-name"
                                className={field}
                                disabled={!canEdit}
                                value={details.data.name}
                                onChange={(e) => details.setData('name', e.target.value)}
                            />
                            <InputError message={details.errors.name} className="mt-1" />
                        </div>
                        <div>
                            <label htmlFor="agency-phone" className="font-medium">
                                Office phone
                            </label>
                            <input
                                id="agency-phone"
                                type="tel"
                                className={field}
                                disabled={!canEdit}
                                value={details.data.phone}
                                onChange={(e) => details.setData('phone', e.target.value)}
                            />
                            <InputError message={details.errors.phone} className="mt-1" />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
                            <div>
                                <label htmlFor="licence-number" className="font-medium">
                                    Licence number
                                </label>
                                <input
                                    id="licence-number"
                                    className={field}
                                    disabled={!canEdit}
                                    value={details.data.licence_number}
                                    onChange={(e) => details.setData('licence_number', e.target.value)}
                                />
                                <InputError message={details.errors.licence_number} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="licence-state" className="font-medium">
                                    State
                                </label>
                                <select
                                    id="licence-state"
                                    className={field}
                                    disabled={!canEdit}
                                    value={details.data.licence_state}
                                    onChange={(e) => details.setData('licence_state', e.target.value)}
                                >
                                    {states.map((s) => (
                                        <option key={s} value={s}>
                                            {s}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={details.errors.licence_state} className="mt-1" />
                            </div>
                        </div>
                        <p className="text-brand-muted text-sm">Changing your licence means we check it again before listings go to the portals.</p>
                        {canEdit && (
                            <button type="submit" disabled={details.processing} className={button}>
                                Save details
                            </button>
                        )}
                        {flash.status === 'details-saved' && (
                            <p role="status" className="text-tone-green-fg text-sm">
                                Saved.
                            </p>
                        )}
                    </form>
                    {canEdit && <AbnForm agency={agency} status={typeof flash.status === 'string' ? flash.status : null} />}
                </SectionCard>

                {storefront && (
                    <SectionCard title="Storefront brand">
                        <form id="brand" onSubmit={saveBrand} className="space-y-4" noValidate>
                            <p className="text-sm">
                                Your storefront:{' '}
                                <a href={storefront.url} className="text-brand-green font-medium underline" target="_blank" rel="noreferrer">
                                    {storefront.url.replace(/^https?:\/\//, '')}
                                </a>
                                {' · '}
                                <a href="/agency/storefront" className="text-brand-green font-medium underline">
                                    Hero photo, about, team and contact
                                </a>
                            </p>
                            <div>
                                <label htmlFor="sf-name" className="font-medium">
                                    Storefront name
                                </label>
                                <input
                                    id="sf-name"
                                    className={field}
                                    disabled={!canEdit}
                                    value={brand.data.name}
                                    onChange={(e) => brand.setData('name', e.target.value)}
                                />
                                <InputError message={brand.errors.name} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="sf-tagline" className="font-medium">
                                    Tagline <span className="text-brand-muted font-normal">(optional)</span>
                                </label>
                                <input
                                    id="sf-tagline"
                                    className={field}
                                    disabled={!canEdit}
                                    value={brand.data.tagline}
                                    onChange={(e) => brand.setData('tagline', e.target.value)}
                                />
                                <InputError message={brand.errors.tagline} className="mt-1" />
                            </div>
                            <div className="flex flex-wrap items-end gap-4">
                                <div>
                                    <label htmlFor="sf-colour" className="font-medium">
                                        Brand colour
                                    </label>
                                    <input
                                        id="sf-colour"
                                        type="color"
                                        className="mt-1.5 block h-11 w-20 cursor-pointer rounded-lg border"
                                        disabled={!canEdit}
                                        value={brand.data.primary_color}
                                        onChange={(e) => brand.setData('primary_color', e.target.value)}
                                    />
                                </div>
                                <div className="flex-1">
                                    <label htmlFor="sf-logo" className="font-medium">
                                        Logo <span className="text-brand-muted font-normal">(PNG, JPG or WebP, up to 2 MB)</span>
                                    </label>
                                    <input
                                        id="sf-logo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        className="mt-1.5 block w-full text-sm"
                                        disabled={!canEdit}
                                        onChange={(e) => brand.setData('logo', e.target.files?.[0] ?? null)}
                                    />
                                </div>
                            </div>
                            <InputError message={brand.errors.primary_color ?? brand.errors.logo} />
                            {storefront.logo_url && (
                                <div className="flex items-center gap-4">
                                    <img src={storefront.logo_url} alt="Current logo" className="h-12 w-auto rounded" />
                                    {canEdit && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="size-4"
                                                checked={brand.data.remove_logo}
                                                onChange={(e) => brand.setData('remove_logo', e.target.checked)}
                                            />
                                            Remove logo
                                        </label>
                                    )}
                                </div>
                            )}
                            {canEdit && (
                                <button type="submit" disabled={brand.processing} className={button}>
                                    Save brand
                                </button>
                            )}
                            {flash.status === 'brand-saved' && (
                                <p role="status" className="text-tone-green-fg text-sm">
                                    Saved. Your storefront now uses this brand.
                                </p>
                            )}
                        </form>
                    </SectionCard>
                )}
            </div>
            <AgencyOffices offices={offices} limit={officeLimit} canEdit={canEdit} />
        </BackOfficeShell>
    );
}

/**
 * The legal name, ABN and GST on sellers' tax invoices (Sprint 23.3, AO-06). Checked with ABN Lookup
 * when SoldSolo has it set up; otherwise saved for the SoldSolo team to check.
 */
function AbnForm({ agency, status }: { agency: SetupProps['agency']; status: string | null }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ abn: agency.abn ?? '', legal_name: agency.legal_name ?? '', gst_registered: agency.gst_registered as boolean });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put('/agency/setup/abn', { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <div className="border-brand-line mt-5 border-t pt-4">
            {status === 'abn-checked' && (
                <p role="status" className="text-tone-green-fg mb-3 text-sm">
                    ABN checked with the Australian Business Register. Your legal name and GST were filled in from it.
                </p>
            )}
            {status === 'abn-saved' && (
                <p role="status" className="text-tone-green-fg mb-3 text-sm">
                    Saved. SoldSolo will check your ABN, usually within one business day.
                </p>
            )}
            {!open ? (
                <button type="button" className="text-brand-green text-sm font-semibold underline" onClick={() => setOpen(true)}>
                    {agency.abn ? 'Change legal name or ABN' : 'Add your ABN'}
                </button>
            ) : (
                <form onSubmit={save} className="space-y-4" noValidate>
                    <p className="text-brand-muted text-sm">
                        Sellers&apos; tax invoices show these details. Invoices already sent keep the details they had.
                        {agency.abn_lookup ? ' We check the ABN with the Australian Business Register and fill in the rest.' : ''}
                    </p>
                    <div>
                        <label htmlFor="agency-abn" className="font-medium">
                            ABN
                        </label>
                        <input
                            id="agency-abn"
                            inputMode="numeric"
                            autoComplete="off"
                            className={field}
                            value={form.data.abn}
                            onChange={(e) => form.setData('abn', e.target.value)}
                            aria-describedby={form.errors.abn ? 'agency-abn-error' : undefined}
                        />
                        <InputError id="agency-abn-error" message={form.errors.abn} className="mt-1" />
                        <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                    </div>
                    <div>
                        <label htmlFor="agency-legal-name" className="font-medium">
                            Legal name{agency.abn_lookup ? ' (filled in from the ABN register)' : ''}
                        </label>
                        <input
                            id="agency-legal-name"
                            className={field}
                            value={form.data.legal_name}
                            onChange={(e) => form.setData('legal_name', e.target.value)}
                        />
                        <InputError message={form.errors.legal_name} className="mt-1" />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.gst_registered}
                            onChange={(e) => form.setData('gst_registered', e.target.checked)}
                        />
                        Registered for GST
                    </label>
                    <div className="flex flex-wrap gap-3">
                        <button type="submit" disabled={form.processing} className={button}>
                            Save ABN
                        </button>
                        <button type="button" className="text-sm font-semibold underline" onClick={() => setOpen(false)}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}

/** "Coming from another system?" at sign-up (Sprint 34.4): one tap to bring the data in during the trial. */
function ComingFrom({ moving }: { moving: NonNullable<SetupProps['moving']> }) {
    const [source, setSource] = useState<string>(moving.source ?? '');
    const chosen = moving.sources.find((s) => s.key === source);
    const go = (next: 'import' | 'connect' | 'skip') => router.post('/agency/setup/move', { source: next === 'skip' ? null : source, next });

    return (
        <SectionCard title="Coming from another system?" className="mb-5">
            <p className="text-brand-muted text-sm">
                Bring your contacts, listings and sold history across during your free trial. It’s free, and you can undo it for 7 days.
            </p>
            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3" role="group" aria-label="Your old system">
                {moving.sources.map((s) => (
                    <button
                        key={s.key}
                        type="button"
                        aria-pressed={source === s.key}
                        onClick={() => setSource(s.key)}
                        className={`min-h-12 rounded-xl border px-3 py-2 text-left text-sm font-semibold ${source === s.key ? 'border-brand-ink bg-brand-cream' : 'border-brand-line bg-white'}`}
                    >
                        {s.label}
                    </button>
                ))}
            </div>
            <div className="mt-3 flex flex-wrap gap-2">
                {chosen && (
                    <button
                        type="button"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                        onClick={() => go('import')}
                    >
                        Bring your data
                    </button>
                )}
                {chosen?.api && (
                    <button
                        type="button"
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        onClick={() => go('connect')}
                    >
                        I have an API key for {chosen.label}
                    </button>
                )}
                <button
                    type="button"
                    className="text-brand-muted inline-flex min-h-10 items-center px-2 text-sm underline"
                    onClick={() => go('skip')}
                >
                    Not moving from another system
                </button>
            </div>
        </SectionCard>
    );
}
