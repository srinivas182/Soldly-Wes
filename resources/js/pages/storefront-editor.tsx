import { useForm, usePage } from '@inertiajs/react';
import { Home, Monitor, Smartphone } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StorefrontTabs } from '@/components/soldly/storefront-tabs';
import BackOfficeShell from '@/layouts/back-office-shell';
import { accessibleShade, readableTextOn } from '@/lib/brand';
import { type SharedData } from '@/types';

interface EditorStorefront {
    name: string;
    tagline: string | null;
    primary_color: string;
    logo_url: string | null;
    hero_url: string | null;
    about: string | null;
    contact: { address?: string; phone?: string; email?: string; hours?: string };
    social_links: Record<string, string>;
    brochure_layout: string;
    url: string;
    is_house: boolean;
    show_on_main_site: boolean;
}

interface Member {
    user_id: number;
    name: string;
    title: string | null;
    phone: string | null;
    show: boolean;
    role: string | null;
}

interface EditorProps {
    area: 'agency' | 'admin';
    storefront: EditorStorefront;
    accent: string;
    layouts: Record<string, string>;
    social: string[];
    team: Member[];
    mainSiteUrl: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const socialLabels: Record<string, string> = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', youtube: 'YouTube' };

export { accessibleShade };

function useObjectUrl(file: File | null, fallback: string | null): string | null {
    const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
    useEffect(() => () => (url ? URL.revokeObjectURL(url) : undefined), [url]);
    return url ?? fallback;
}

/** A small live copy of the storefront's header and first screen. */
function Preview({
    name,
    tagline,
    colour,
    logo,
    hero,
    device,
}: {
    name: string;
    tagline: string;
    colour: string;
    logo: string | null;
    hero: string | null;
    device: 'phone' | 'desktop';
}) {
    const valid = /^#[0-9a-f]{6}$/i.test(colour);
    const bg = valid ? colour : '#1F5C4A';
    const accent = accessibleShade(bg);
    return (
        <div
            className={`border-brand-line bg-brand-cream mx-auto overflow-hidden rounded-2xl border shadow-sm ${device === 'phone' ? 'w-[300px]' : 'w-full'}`}
            aria-label={`Preview on a ${device}`}
            role="img"
        >
            <div className="flex items-center gap-2 px-4 py-3">
                {logo ? (
                    <img src={logo} alt="" className="h-7 w-auto" />
                ) : (
                    <span className="inline-flex size-7 items-center justify-center rounded-md" style={{ background: bg, color: readableTextOn(bg) }}>
                        <Home className="size-4" />
                    </span>
                )}
                <span className="truncate text-sm font-bold">{name || 'Your storefront'}</span>
                <span className="ml-auto rounded-full px-3 py-1 text-xs font-semibold" style={{ background: bg, color: readableTextOn(bg) }}>
                    Start free
                </span>
            </div>
            <div className={`grid gap-4 px-4 pb-5 ${device === 'desktop' ? 'grid-cols-2 items-center' : ''}`}>
                <div>
                    <p className={`font-bold tracking-tight ${device === 'desktop' ? 'text-2xl' : 'text-xl'}`}>
                        {tagline || 'Sell your home yourself. Never sell it alone.'}
                    </p>
                    <p className="mt-2 text-xs font-semibold underline" style={{ color: accent }}>
                        See all properties
                    </p>
                    <span
                        className="mt-3 inline-block rounded-lg px-3 py-2 text-xs font-semibold"
                        style={{ background: bg, color: readableTextOn(bg) }}
                    >
                        See what it's worth
                    </span>
                </div>
                {hero && <img src={hero} alt="" className="aspect-[4/3] w-full rounded-xl object-cover" />}
            </div>
        </div>
    );
}

/** Branding editor for an agency's storefront (or SoldSolo's own, for the SoldSolo team). */
export default function StorefrontEditor({ area, storefront, layouts, social, team, mainSiteUrl }: EditorProps) {
    const { flash } = usePage<SharedData>().props;
    const [device, setDevice] = useState<'phone' | 'desktop'>('phone');
    const form = useForm({
        name: storefront.name,
        tagline: storefront.tagline ?? '',
        primary_color: storefront.primary_color,
        logo: null as File | null,
        remove_logo: false as boolean,
        hero: null as File | null,
        remove_hero: false as boolean,
        about: storefront.about ?? '',
        contact: {
            address: storefront.contact.address ?? '',
            phone: storefront.contact.phone ?? '',
            email: storefront.contact.email ?? '',
            hours: storefront.contact.hours ?? '',
        },
        social_links: Object.fromEntries(social.map((key) => [key, storefront.social_links[key] ?? ''])) as Record<string, string>,
        brochure_layout: storefront.brochure_layout,
        show_on_main_site: storefront.show_on_main_site as boolean,
    });
    const members = useForm({ members: team.map((m) => ({ user_id: m.user_id, show: m.show, title: m.title ?? '', phone: m.phone ?? '' })) });
    const logo = useObjectUrl(form.data.logo, form.data.remove_logo ? null : storefront.logo_url);
    const hero = useObjectUrl(form.data.hero, form.data.remove_hero ? null : storefront.hero_url);
    const validColour = /^#[0-9a-f]{6}$/i.test(form.data.primary_color);
    const shade = validColour ? accessibleShade(form.data.primary_color) : null;
    const errors = form.errors as Record<string, string | undefined>;

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/${area}/storefront`, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.setData((d) => ({ ...d, logo: null, hero: null })),
        });
    };

    return (
        <BackOfficeShell area={area} title="Storefront">
            <PageHeader
                title={storefront.is_house ? 'SoldSolo storefront' : 'Your storefront'}
                description="Your brand on your storefront, listing pages, brochures, signboards and social images."
                actions={
                    <a href={storefront.url} target="_blank" rel="noreferrer" className="text-brand-green font-medium underline">
                        View storefront<span className="sr-only"> (opens in a new tab)</span>
                    </a>
                }
            />
            {area === 'agency' && <StorefrontTabs current="Storefront" />}
            {flash.status === 'storefront-saved' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    Saved. Brochures and social images for your live listings are being updated.
                </p>
            )}
            {area === 'agency' && (
                <p className="mb-4 text-sm">
                    <a href="/agency/setup" className="text-brand-green font-medium underline">
                        Business details and licence
                    </a>
                </p>
            )}
            <div className="grid gap-6 xl:grid-cols-[1fr_380px]">
                <form onSubmit={save} noValidate className="space-y-6">
                    <SectionCard title="Brand">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Storefront name
                                <input
                                    className={field}
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    maxLength={80}
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="block text-sm font-medium">
                                Brand colour
                                <span className="mt-1.5 flex items-center gap-2">
                                    <input
                                        type="color"
                                        aria-label="Pick a brand colour"
                                        className="h-11 w-14 rounded-lg border"
                                        value={validColour ? form.data.primary_color : '#1F5C4A'}
                                        onChange={(e) => form.setData('primary_color', e.target.value.toUpperCase())}
                                    />
                                    <input
                                        className={`${field} mt-0`}
                                        value={form.data.primary_color}
                                        onChange={(e) => form.setData('primary_color', e.target.value)}
                                        maxLength={7}
                                    />
                                </span>
                                <InputError message={form.errors.primary_color} />
                            </label>
                        </div>
                        {shade && shade !== form.data.primary_color.toUpperCase() && (
                            <p className="bg-tone-blue-bg text-tone-blue-fg mt-3 rounded-xl p-3 text-sm">
                                This colour is light, so white text on it would be hard to read. Buttons use dark text, and links and prices use a
                                darker shade (<span className="font-mono">{shade}</span>) so everything stays readable.
                            </p>
                        )}
                        <label className="mt-4 block text-sm font-medium">
                            Tagline <span className="text-brand-muted font-normal">(the big line on your home page)</span>
                            <input
                                className={field}
                                value={form.data.tagline}
                                onChange={(e) => form.setData('tagline', e.target.value)}
                                maxLength={140}
                            />
                            <InputError message={form.errors.tagline} />
                        </label>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            <div className="text-sm">
                                <label className="font-medium">
                                    Logo{' '}
                                    <span className="text-brand-muted font-normal">
                                        (a wide PNG with a clear background, at least 600 pixels wide; JPEG or WebP also work)
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        className="mt-1.5 block w-full text-sm"
                                        onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)}
                                    />
                                </label>
                                {storefront.logo_url && (
                                    <label className="mt-2 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={form.data.remove_logo}
                                            onChange={(e) => form.setData('remove_logo', e.target.checked)}
                                        />{' '}
                                        Remove the logo
                                    </label>
                                )}
                                <InputError message={form.errors.logo} />
                            </div>
                            <div className="text-sm">
                                <label className="font-medium">
                                    Home page photo <span className="text-brand-muted font-normal">(landscape, at least 1200 × 600)</span>
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        className="mt-1.5 block w-full text-sm"
                                        onChange={(e) => form.setData('hero', e.target.files?.[0] ?? null)}
                                    />
                                </label>
                                {storefront.hero_url && (
                                    <label className="mt-2 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={form.data.remove_hero}
                                            onChange={(e) => form.setData('remove_hero', e.target.checked)}
                                        />{' '}
                                        Remove the photo
                                    </label>
                                )}
                                <InputError message={form.errors.hero} />
                            </div>
                        </div>
                    </SectionCard>

                    <SectionCard title="About and contact">
                        <label className="block text-sm font-medium">
                            About you <span className="text-brand-muted font-normal">(shown on your About page; leave empty to hide it)</span>
                            <textarea
                                className={field}
                                rows={5}
                                value={form.data.about}
                                onChange={(e) => form.setData('about', e.target.value)}
                                maxLength={3000}
                            />
                            <InputError message={form.errors.about} />
                        </label>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            {(
                                [
                                    ['address', 'Office address'],
                                    ['phone', 'Phone'],
                                    ['email', 'Email'],
                                    ['hours', 'Opening hours'],
                                ] as const
                            ).map(([key, label]) => (
                                <label key={key} className="block text-sm font-medium">
                                    {label}
                                    <input
                                        className={field}
                                        type={key === 'email' ? 'email' : key === 'phone' ? 'tel' : 'text'}
                                        value={form.data.contact[key]}
                                        onChange={(e) => form.setData('contact', { ...form.data.contact, [key]: e.target.value })}
                                    />
                                    <InputError message={errors[`contact.${key}`]} />
                                </label>
                            ))}
                        </div>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            {social.map((key) => (
                                <label key={key} className="block text-sm font-medium">
                                    {socialLabels[key] ?? key} page
                                    <input
                                        className={field}
                                        type="url"
                                        placeholder="https://"
                                        value={form.data.social_links[key]}
                                        onChange={(e) => form.setData('social_links', { ...form.data.social_links, [key]: e.target.value })}
                                    />
                                    <InputError message={errors[`social_links.${key}`]} />
                                </label>
                            ))}
                        </div>
                    </SectionCard>

                    {!storefront.is_house && (
                        <SectionCard title="Main site search">
                            <label className="flex items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 size-4"
                                    checked={form.data.show_on_main_site}
                                    onChange={(e) => form.setData('show_on_main_site', e.target.checked)}
                                />
                                <span>
                                    <span className="font-medium">Show our listings in the main site's search</span>
                                    <span className="text-brand-muted block">
                                        Buyers searching on{' '}
                                        <a href={mainSiteUrl} className="underline" target="_blank" rel="noreferrer">
                                            the main site
                                        </a>{' '}
                                        see your homes. Each one opens on your storefront, and enquiries come to your inbox.
                                    </span>
                                </span>
                            </label>
                        </SectionCard>
                    )}

                    <SectionCard title="Brochures">
                        <fieldset>
                            <legend className="text-sm font-medium">Usual brochure layout (sellers can download all three)</legend>
                            <div className="mt-2 flex flex-wrap gap-4">
                                {Object.entries(layouts).map(([key, label]) => (
                                    <label key={key} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="radio"
                                            name="brochure_layout"
                                            className="size-4"
                                            checked={form.data.brochure_layout === key}
                                            onChange={() => form.setData('brochure_layout', key)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    </SectionCard>

                    <button type="submit" disabled={form.processing} className={button}>
                        Save storefront
                    </button>
                </form>

                <aside className="space-y-3 xl:sticky xl:top-6 xl:self-start" aria-labelledby="preview-title">
                    <div className="flex items-center justify-between">
                        <h2 id="preview-title" className="font-semibold">
                            Live preview
                        </h2>
                        <div className="flex gap-1" role="group" aria-label="Preview size">
                            <button
                                type="button"
                                aria-pressed={device === 'phone'}
                                onClick={() => setDevice('phone')}
                                className="border-brand-line inline-flex size-10 items-center justify-center rounded-lg border bg-white aria-pressed:bg-gray-100"
                                aria-label="Phone"
                            >
                                <Smartphone className="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                aria-pressed={device === 'desktop'}
                                onClick={() => setDevice('desktop')}
                                className="border-brand-line inline-flex size-10 items-center justify-center rounded-lg border bg-white aria-pressed:bg-gray-100"
                                aria-label="Desktop"
                            >
                                <Monitor className="size-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                    <Preview
                        name={form.data.name}
                        tagline={form.data.tagline}
                        colour={form.data.primary_color}
                        logo={logo}
                        hero={hero}
                        device={device}
                    />
                </aside>
            </div>

            {area === 'agency' && team.length > 0 && (
                <SectionCard title="Team on your storefront" className="mt-6">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            members.put('/agency/storefront/team', { preserveScroll: true });
                        }}
                    >
                        <ul className="divide-brand-line divide-y">
                            {members.data.members.map((m, i) => (
                                <li key={m.user_id} className="grid items-end gap-3 py-3 sm:grid-cols-[1.2fr_1fr_1fr]">
                                    <label className="flex items-center gap-2 text-sm font-medium">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={m.show}
                                            onChange={(e) =>
                                                members.setData(
                                                    'members',
                                                    members.data.members.map((x, j) => (j === i ? { ...x, show: e.target.checked } : x)),
                                                )
                                            }
                                        />
                                        Show {team[i].name}
                                    </label>
                                    <label className="text-sm">
                                        Title
                                        <input
                                            className={field}
                                            value={m.title}
                                            onChange={(e) =>
                                                members.setData(
                                                    'members',
                                                    members.data.members.map((x, j) => (j === i ? { ...x, title: e.target.value } : x)),
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="text-sm">
                                        Public phone
                                        <input
                                            className={field}
                                            type="tel"
                                            value={m.phone}
                                            onChange={(e) =>
                                                members.setData(
                                                    'members',
                                                    members.data.members.map((x, j) => (j === i ? { ...x, phone: e.target.value } : x)),
                                                )
                                            }
                                        />
                                    </label>
                                </li>
                            ))}
                        </ul>
                        {flash.status === 'team-saved' && (
                            <p role="status" className="text-tone-green-fg mt-2 text-sm">
                                Team saved.
                            </p>
                        )}
                        <button type="submit" disabled={members.processing} className={`${button} mt-3`}>
                            Save team
                        </button>
                    </form>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
