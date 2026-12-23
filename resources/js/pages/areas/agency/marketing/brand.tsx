import { router, useForm } from '@inertiajs/react';
import { Monitor, Smartphone } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { type BrandData, BrandFontFaces } from '@/components/soldly/brand-fonts';
import { BrandPreview } from '@/components/soldly/brand-preview';
import { Signature } from '@/components/soldly/email-signature';
import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import BackOfficeShell from '@/layouts/back-office-shell';
import { accessibleShade, contrastRatio } from '@/lib/brand';

type Kit = {
    id: number;
    office_id: number | null;
    logo_url: string | null;
    logo_reversed_url: string | null;
    icon_url: string | null;
    hero_url: string | null;
    colours: { primary: string | null; secondary: string | null; accent: string | null };
    heading_font: string | null;
    body_font: string | null;
    licensee_name: string | null;
    licence_number: string | null;
    abn: string | null;
    disclaimer: string | null;
    tone: string | null;
    avoid_words: string | null;
    tagline: string | null;
    locked: string[];
    approve_headshots: boolean;
};

type FontOption = { key: string; label: string; kind: string; css: string };

type Props = {
    kit: Kit;
    brand: BrandData;
    office: { id: number; name: string } | null;
    offices: { id: number; name: string }[];
    officesAllowed: boolean;
    lockable: string[];
    fonts: FontOption[];
    agency: { name: string; phone: string | null; email: string | null };
    pendingPhotos: { id: number; name: string; url: string }[];
    signatures: { user_id: number; name: string; html: string }[];
};

type KitForm = {
    logo: File | null;
    logo_reversed: File | null;
    icon: File | null;
    hero: File | null;
    remove: string[];
    colours: { primary: string; secondary: string; accent: string };
    heading_font: string;
    body_font: string;
    licensee_name: string;
    licence_number: string;
    abn: string;
    disclaimer: string;
    tone: string;
    avoid_words: string;
    tagline: string;
    locked: string[];
    approve_headshots: boolean;
};

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2 disabled:bg-brand-cream disabled:text-brand-muted';
const button = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const lockLabels: Record<string, string> = { logos: 'Logos', colours: 'Colours', fonts: 'Fonts', legal: 'Legal details', voice: 'Tone of voice' };
const hex = /^#[0-9a-f]{6}$/i;

function useObjectUrl(file: File | null, fallback: string | null): string | null {
    const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
    useEffect(() => () => (url ? URL.revokeObjectURL(url) : undefined), [url]);
    return url ?? fallback;
}

function ColourField({
    label,
    value,
    onChange,
    error,
    disabled,
    optional,
}: {
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    disabled: boolean;
    optional?: boolean;
}) {
    const valid = hex.test(value);
    const shade = valid ? accessibleShade(value) : null;
    return (
        <div className="text-sm">
            <label className="block font-medium">
                {label} {optional && <span className="text-brand-muted font-normal">(optional)</span>}
                <span className="mt-1.5 flex items-center gap-2">
                    <input
                        type="color"
                        aria-label={`Pick the ${label.toLowerCase()}`}
                        className="h-11 w-14 rounded-lg border"
                        value={valid ? value : '#1F5C4A'}
                        onChange={(e) => onChange(e.target.value.toUpperCase())}
                        disabled={disabled}
                    />
                    <input className={`${field} mt-0`} value={value} onChange={(e) => onChange(e.target.value)} maxLength={7} disabled={disabled} />
                </span>
            </label>
            {valid && shade !== value.toUpperCase() && (
                <p className="text-brand-muted mt-1 text-xs">
                    Light colour: text in it uses <span className="font-mono">{shade}</span> so it stays readable.
                </p>
            )}
            {valid && contrastRatio(value, '#ffffff') < 3 && contrastRatio(value, '#10241f') < 3 && (
                <p className="text-tone-amber-fg mt-1 text-xs">This colour is hard to see against white or black. Use it for accents only.</p>
            )}
            <InputError message={error} />
        </div>
    );
}

function FileField({
    label,
    hint,
    current,
    onFile,
    onRemove,
    removing,
    error,
    disabled,
}: {
    label: string;
    hint: string;
    current: string | null;
    onFile: (f: File | null) => void;
    onRemove: (remove: boolean) => void;
    removing: boolean;
    error?: string;
    disabled: boolean;
}) {
    return (
        <div className="text-sm">
            <label className="font-medium">
                {label} <span className="text-brand-muted font-normal">({hint})</span>
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className="mt-1.5 block w-full text-sm"
                    onChange={(e) => onFile(e.target.files?.[0] ?? null)}
                    disabled={disabled}
                />
            </label>
            {current && (
                <div className="mt-2 flex items-center gap-3">
                    <img
                        src={current}
                        alt={`Current ${label.toLowerCase()}`}
                        className="bg-brand-cream h-10 max-w-[160px] rounded object-contain p-1"
                    />
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={removing}
                            onChange={(e) => onRemove(e.target.checked)}
                            disabled={disabled}
                        />{' '}
                        Remove
                    </label>
                </div>
            )}
            <InputError message={error} />
        </div>
    );
}

/** "Brand and marketing" → Brand kit (Sprint 12.1). */
export default function BrandKitPage({ kit, brand, office, offices, officesAllowed, lockable, fonts, agency, pendingPhotos, signatures }: Props) {
    const [device, setDevice] = useState<'phone' | 'desktop'>('phone');
    const isOffice = office !== null;
    const locked = (group: string) => isOffice && kit.locked.includes(group);
    const form = useForm<KitForm>({
        logo: null,
        logo_reversed: null,
        icon: null,
        hero: null,
        remove: [],
        colours: { primary: kit.colours.primary ?? '', secondary: kit.colours.secondary ?? '', accent: kit.colours.accent ?? '' },
        heading_font: kit.heading_font ?? '',
        body_font: kit.body_font ?? '',
        licensee_name: kit.licensee_name ?? '',
        licence_number: kit.licence_number ?? '',
        abn: kit.abn ?? '',
        disclaimer: kit.disclaimer ?? '',
        tone: kit.tone ?? '',
        avoid_words: kit.avoid_words ?? '',
        tagline: kit.tagline ?? '',
        locked: kit.locked,
        approve_headshots: kit.approve_headshots,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const removing = (key: string) => form.data.remove.includes(key);
    const toggleRemove = (key: string, on: boolean) =>
        form.setData('remove', on ? [...form.data.remove, key] : form.data.remove.filter((k) => k !== key));
    const logo = useObjectUrl(form.data.logo, removing('logo') ? null : (kit.logo_url ?? (isOffice ? brand.logo_url : null)));
    const reversed = useObjectUrl(
        form.data.logo_reversed,
        removing('logo_reversed') ? null : (kit.logo_reversed_url ?? (isOffice ? brand.logo_reversed_url : null)),
    );
    const icon = useObjectUrl(form.data.icon, removing('icon') ? null : kit.icon_url);
    const hero = useObjectUrl(form.data.hero, removing('hero') ? null : kit.hero_url);
    const fontCss = (key: string, fallback: string) => fonts.find((f) => f.key === key)?.css ?? fallback;
    const primary = hex.test(form.data.colours.primary) ? form.data.colours.primary : brand.primary;
    const headingKey = form.data.heading_font || brand.heading_font;
    const bodyKey = form.data.body_font || brand.body_font;
    const licensee = form.data.licensee_name || (isOffice ? brand.legal[0] : agency.name);
    const legalSecond = [form.data.licence_number ? `Licence ${form.data.licence_number}` : null, form.data.abn ? `ABN ${form.data.abn}` : null]
        .filter(Boolean)
        .join(' · ');

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/agency/marketing/brand${isOffice ? `?office=${office.id}` : ''}`, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.setData((d) => ({ ...d, logo: null, logo_reversed: null, icon: null, hero: null, remove: [] })),
        });
    };

    return (
        <BackOfficeShell area="agency" title="Brand kit">
            <PageHeader
                title="Brand and marketing"
                description="Set your brand once. Your storefront, brochures, signboards, social posts, proposals, vendor reports and emails all use it."
            />
            <MarketingTabs current="Brand kit" />
            <FlashStatus />
            {officesAllowed && offices.length > 0 && (
                <label className="mb-5 block max-w-sm text-sm font-medium">
                    Brand kit for
                    <select
                        className={field}
                        value={office?.id ?? ''}
                        onChange={(e) => router.get('/agency/marketing/brand', e.target.value ? { office: e.target.value } : {})}
                    >
                        <option value="">The whole agency</option>
                        {offices.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name} office
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {isOffice && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-xl p-3 text-sm">
                    {office.name}'s listings use these changes. Anything left empty uses the agency's kit.
                    {kit.locked.length > 0 &&
                        ` Locked by head office: ${kit.locked
                            .map((l) => lockLabels[l] ?? l)
                            .join(', ')
                            .toLowerCase()}.`}
                </p>
            )}
            <BrandFontFaces fonts={fonts.map((f) => ({ key: f.key, css: f.css }))} />
            <div className="grid gap-6 xl:grid-cols-[1fr_400px]">
                <form onSubmit={save} noValidate className="space-y-6">
                    <SectionCard title="Logos">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FileField
                                label="Main logo"
                                hint="for light backgrounds"
                                current={kit.logo_url}
                                onFile={(f) => form.setData('logo', f)}
                                onRemove={(r) => toggleRemove('logo', r)}
                                removing={removing('logo')}
                                error={errors.logo}
                                disabled={locked('logos')}
                            />
                            <FileField
                                label="Reversed logo"
                                hint="white, for your colour"
                                current={kit.logo_reversed_url}
                                onFile={(f) => form.setData('logo_reversed', f)}
                                onRemove={(r) => toggleRemove('logo_reversed', r)}
                                removing={removing('logo_reversed')}
                                error={errors.logo_reversed}
                                disabled={locked('logos')}
                            />
                            <FileField
                                label="Icon"
                                hint="square"
                                current={kit.icon_url}
                                onFile={(f) => form.setData('icon', f)}
                                onRemove={(r) => toggleRemove('icon', r)}
                                removing={removing('icon')}
                                error={errors.icon}
                                disabled={locked('logos')}
                            />
                        </div>
                        <div className="bg-brand-cream mt-3 rounded-xl px-3 py-2.5 text-xs">
                            <p className="font-semibold">For the sharpest result</p>
                            <ul className="text-brand-muted mt-1 list-disc space-y-0.5 pl-4">
                                <li>
                                    Main logo: a wide logo (about three times as wide as it is tall), at least 600 pixels wide, as a PNG with a clear
                                    (transparent) background.
                                </li>
                                <li>Reversed logo: the same logo in white, for your colour. Without one, the main logo sits on a white panel.</li>
                                <li>Icon: a square version, at least 512 × 512 pixels, for small places like browser tabs and app icons.</li>
                                <li>PNG, JPEG or WebP, up to 2 MB each. Ask your designer for these three files; they usually have them.</li>
                            </ul>
                        </div>
                        {icon && <img src={icon} alt="Icon preview" className="mt-2 size-10 rounded" />}
                    </SectionCard>

                    <SectionCard title="Colours">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <ColourField
                                label="Main colour"
                                value={form.data.colours.primary}
                                onChange={(v) => form.setData('colours', { ...form.data.colours, primary: v })}
                                error={errors['colours.primary']}
                                disabled={locked('colours')}
                                optional={isOffice}
                            />
                            <ColourField
                                label="Second colour"
                                value={form.data.colours.secondary}
                                onChange={(v) => form.setData('colours', { ...form.data.colours, secondary: v })}
                                error={errors['colours.secondary']}
                                disabled={locked('colours')}
                                optional
                            />
                            <ColourField
                                label="Accent"
                                value={form.data.colours.accent}
                                onChange={(v) => form.setData('colours', { ...form.data.colours, accent: v })}
                                error={errors['colours.accent']}
                                disabled={locked('colours')}
                                optional
                            />
                        </div>
                    </SectionCard>

                    <SectionCard title="Fonts">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {(['heading_font', 'body_font'] as const).map((key) => (
                                <div key={key} className="text-sm">
                                    <label className="block font-medium">
                                        {key === 'heading_font' ? 'Headings' : 'Body text'}
                                        <select
                                            className={field}
                                            value={form.data[key]}
                                            onChange={(e) => form.setData(key, e.target.value)}
                                            disabled={locked('fonts')}
                                        >
                                            <option value="">{isOffice ? "Agency's choice" : 'Inter (default)'}</option>
                                            {fonts.map((f) => (
                                                <option key={f.key} value={f.key}>
                                                    {f.label}: {f.kind.toLowerCase()}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <span
                                        className="mt-2 block text-lg"
                                        style={{
                                            fontFamily: fontCss(form.data[key] || 'inter', 'Inter'),
                                            fontWeight: key === 'heading_font' ? 700 : 400,
                                        }}
                                    >
                                        Light-filled family home near the beach
                                    </span>
                                    <InputError message={errors[key]} />
                                </div>
                            ))}
                        </div>
                        <p className="text-brand-muted mt-3 text-xs">
                            These fonts are free to use in print and online, and are built into your PDFs. If you have a licensed brand font, ask us
                            to add it.
                        </p>
                    </SectionCard>

                    <SectionCard title="Legal details on every piece">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Licensee name
                                <input
                                    className={field}
                                    value={form.data.licensee_name}
                                    onChange={(e) => form.setData('licensee_name', e.target.value)}
                                    maxLength={160}
                                    placeholder={isOffice ? undefined : agency.name}
                                    disabled={locked('legal')}
                                />
                                <InputError message={errors.licensee_name} />
                            </label>
                            <label className="block text-sm font-medium">
                                Licence number
                                <input
                                    className={field}
                                    value={form.data.licence_number}
                                    onChange={(e) => form.setData('licence_number', e.target.value)}
                                    maxLength={64}
                                    disabled={locked('legal')}
                                />
                                <InputError message={errors.licence_number} />
                            </label>
                            <label className="block text-sm font-medium">
                                ABN
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={form.data.abn}
                                    onChange={(e) => form.setData('abn', e.target.value)}
                                    maxLength={14}
                                    disabled={locked('legal')}
                                />
                                <InputError message={errors.abn} />
                                <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                            </label>
                        </div>
                        <label className="mt-4 block text-sm font-medium">
                            Disclaimer <span className="text-brand-muted font-normal">(optional, printed small)</span>
                            <textarea
                                className={field}
                                rows={2}
                                value={form.data.disclaimer}
                                onChange={(e) => form.setData('disclaimer', e.target.value)}
                                maxLength={400}
                                disabled={locked('legal')}
                            />
                            <InputError message={errors.disclaimer} />
                        </label>
                    </SectionCard>

                    <SectionCard title="Tone of voice">
                        <p className="text-brand-muted mb-3 text-sm">
                            AI drafts of listings, captions and vendor-report notes follow this. You always check them before they go out.
                        </p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                How you sound
                                <input
                                    className={field}
                                    value={form.data.tone}
                                    onChange={(e) => form.setData('tone', e.target.value)}
                                    maxLength={160}
                                    placeholder="Warm, plain, local"
                                    disabled={locked('voice')}
                                />
                                <InputError message={errors.tone} />
                            </label>
                            <label className="block text-sm font-medium">
                                Words to avoid
                                <input
                                    className={field}
                                    value={form.data.avoid_words}
                                    onChange={(e) => form.setData('avoid_words', e.target.value)}
                                    maxLength={300}
                                    placeholder="Stunning, nestled, boasts"
                                    disabled={locked('voice')}
                                />
                                <InputError message={errors.avoid_words} />
                            </label>
                        </div>
                    </SectionCard>

                    {isOffice ? (
                        <SectionCard title="This office">
                            <label className="block text-sm font-medium">
                                Local tagline
                                <input
                                    className={field}
                                    value={form.data.tagline}
                                    onChange={(e) => form.setData('tagline', e.target.value)}
                                    maxLength={140}
                                />
                                <InputError message={errors.tagline} />
                            </label>
                            <div className="mt-4">
                                <FileField
                                    label="Office hero photo"
                                    hint="at least 1200 × 600"
                                    current={hero}
                                    onFile={(f) => form.setData('hero', f)}
                                    onRemove={(r) => toggleRemove('hero', r)}
                                    removing={removing('hero')}
                                    error={errors.hero}
                                    disabled={false}
                                />
                            </div>
                        </SectionCard>
                    ) : (
                        <SectionCard title="Team">
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.approve_headshots}
                                    onChange={(e) => form.setData('approve_headshots', e.target.checked)}
                                />
                                A principal approves new headshots before they're used
                            </label>
                            {officesAllowed && (
                                <fieldset className="mt-4">
                                    <legend className="text-sm font-medium">Offices can't change</legend>
                                    <div className="mt-2 flex flex-wrap gap-4">
                                        {lockable.map((l) => (
                                            <label key={l} className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="size-4"
                                                    checked={form.data.locked.includes(l)}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'locked',
                                                            e.target.checked ? [...form.data.locked, l] : form.data.locked.filter((x) => x !== l),
                                                        )
                                                    }
                                                />
                                                {lockLabels[l] ?? l}
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            )}
                        </SectionCard>
                    )}

                    <div className="flex items-center gap-3">
                        <button type="submit" className={button} disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save brand kit'}
                        </button>
                        <p className="text-brand-muted text-sm">Saving remakes the pieces for your live listings.</p>
                    </div>
                </form>

                <aside aria-label="Preview" className="space-y-3 xl:sticky xl:top-4 xl:self-start">
                    <div className="flex items-center justify-between">
                        <h2 className="text-base font-semibold">Preview</h2>
                        <div className="flex gap-1" role="group" aria-label="Preview size">
                            {(['phone', 'desktop'] as const).map((d) => (
                                <button
                                    key={d}
                                    type="button"
                                    aria-pressed={device === d}
                                    onClick={() => setDevice(d)}
                                    className={`inline-flex min-h-11 items-center gap-1 rounded-full px-3 text-sm ${device === d ? 'bg-brand-ink text-white' : 'border-brand-line border'}`}
                                >
                                    {d === 'phone' ? (
                                        <Smartphone className="size-4" aria-hidden="true" />
                                    ) : (
                                        <Monitor className="size-4" aria-hidden="true" />
                                    )}
                                    {d === 'phone' ? 'Phone' : 'Desktop'}
                                </button>
                            ))}
                        </div>
                    </div>
                    <BrandPreview
                        device={device}
                        brand={{
                            name: brand.name,
                            colour: accessibleShade(primary),
                            secondary: hex.test(form.data.colours.secondary) ? form.data.colours.secondary : brand.secondary,
                            accent: hex.test(form.data.colours.accent) ? form.data.colours.accent : brand.accent,
                            logo,
                            logoReversed: reversed,
                            headingKey,
                            headingCss: fontCss(headingKey, brand.heading_css),
                            bodyKey,
                            bodyCss: fontCss(bodyKey, brand.body_css),
                            legal: [licensee ?? brand.name, legalSecond].filter((l): l is string => Boolean(l)),
                            disclaimer: form.data.disclaimer || null,
                            tagline: form.data.tagline || brand.tagline,
                        }}
                    />
                </aside>
            </div>

            {!isOffice && pendingPhotos.length > 0 && (
                <SectionCard title="Headshots waiting for approval" className="mt-6">
                    <ul className="grid gap-4 sm:grid-cols-3">
                        {pendingPhotos.map((p) => (
                            <li key={p.id} className="border-brand-line rounded-xl border p-3 text-sm">
                                <img src={p.url} alt={`New headshot for ${p.name}`} className="aspect-square w-full rounded-lg object-cover" />
                                <p className="mt-2 font-medium">{p.name}</p>
                                <div className="mt-2 flex gap-2">
                                    <button
                                        type="button"
                                        className={button}
                                        onClick={() =>
                                            router.post(`/agency/marketing/brand/photos/${p.id}`, { approve: true }, { preserveScroll: true })
                                        }
                                    >
                                        Approve
                                    </button>
                                    <button
                                        type="button"
                                        className="border-brand-line min-h-11 rounded-full border px-4"
                                        onClick={() =>
                                            router.post(`/agency/marketing/brand/photos/${p.id}`, { approve: false }, { preserveScroll: true })
                                        }
                                    >
                                        Decline
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}

            {!isOffice && (
                <SectionCard title="Email signatures" className="mt-6">
                    <p className="text-brand-muted mb-4 text-sm">
                        Made from your brand kit and each person's details in My brand. Copy one and paste it into Outlook or Gmail.
                    </p>
                    <div className="grid gap-4 lg:grid-cols-2">
                        {signatures.map((s) => (
                            <Signature key={s.user_id} name={s.name} html={s.html} />
                        ))}
                    </div>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
