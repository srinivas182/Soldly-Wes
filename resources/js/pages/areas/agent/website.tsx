import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Site = {
    slug: string;
    published: boolean;
    headline: string | null;
    bio: string | null;
    areas: string[];
    languages: string[];
    accent_color: string | null;
    hero_url: string | null;
    url: string | null;
    domain: string | null;
    pending_domain: string | null;
    domain_status: string | null;
    domain_error: string | null;
    domain_checked_at: string | null;
    video_url?: string | null;
};

type SiteForm = {
    published: boolean;
    headline: string;
    bio: string;
    areas: string[];
    languages: string[];
    accent_color: string;
    hero: File | null;
    remove_hero: boolean;
    video_url: string;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const primary = 'bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white';
const button = 'border-brand-ink min-h-11 rounded-full border px-4 text-sm font-semibold';

/** An agent's own website details: network agents since Sprint 18.2, every agent since Sprint 33.2. */
export default function AgentWebsite({
    site,
    records,
    languages,
    brand,
    network = true,
    builder_url,
    completeness,
}: {
    site: Site;
    records: { type: string; name: string; value: string; why: string }[];
    languages: string[];
    brand: { primary: string | null; network: string };
    network?: boolean;
    builder_url?: string;
    completeness?: { percent: number; items: { key: string; label: string; done: boolean; why: string }[] };
}) {
    const form = useForm<SiteForm>({
        published: site.published,
        headline: site.headline ?? '',
        bio: site.bio ?? '',
        areas: site.areas,
        languages: site.languages,
        accent_color: site.accent_color ?? '',
        hero: null,
        remove_hero: false,
        video_url: site.video_url ?? '',
    });
    const [areaText, setAreaText] = useState(site.areas.join(', '));
    const domain = useForm({ domain: '' });

    const save = () => {
        form.transform((d) => ({
            ...d,
            areas: areaText
                .split(',')
                .map((a) => a.trim())
                .filter(Boolean),
            accent_color: d.accent_color || null,
            video_url: d.video_url || null,
        }));
        form.post('/agent/website', { preserveScroll: true, forceFormData: true });
    };

    return (
        <BackOfficeShell area="agent" title="My website">
            <PageHeader
                title="My website"
                description={`Your own website under ${brand.network}'s brand: your listings, sales and verified reviews.`}
                actions={
                    <>
                        {/* Sprint 35.6: fees verified sellers see on your profile. */}
                        <a
                            href="/agent/services"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Services and fees
                        </a>
                        {site.url && (
                            <a href={site.url} className={`${button} inline-flex items-center`} target="_blank" rel="noreferrer">
                                View my page
                            </a>
                        )}
                    </>
                }
            />
            <FlashStatus />
            <div className="grid gap-5">
                {completeness && (
                    <SectionCard title={`Your website is ${completeness.percent}% complete`}>
                        <ul className="grid gap-1.5 text-sm">
                            {completeness.items.map((i) => (
                                <li key={i.key}>
                                    <span aria-hidden>{i.done ? '✓' : '○'}</span> <span className="font-medium">{i.label}</span>
                                    <span className="sr-only">{i.done ? ' (done)' : ' (to do)'}</span>
                                    {!i.done && <span className="text-brand-muted"> · {i.why}</span>}
                                </li>
                            ))}
                        </ul>
                        {builder_url && (
                            <a href={builder_url} className={`${primary} mt-3 inline-flex items-center`}>
                                Design my pages
                            </a>
                        )}
                    </SectionCard>
                )}
                <SectionCard title="Your page">
                    <div className="grid gap-3">
                        {network ? (
                            <label className="flex min-h-11 items-center gap-2">
                                <input type="checkbox" checked={form.data.published} onChange={(e) => form.setData('published', e.target.checked)} />{' '}
                                Show my page publicly
                            </label>
                        ) : (
                            <p className="text-sm">
                                {site.published ? 'Your website is live.' : 'Your website isn’t live yet.'} You publish it from{' '}
                                <a href={builder_url} className="underline">
                                    the builder
                                </a>
                                .
                            </p>
                        )}
                        <label className="font-medium">
                            Headline
                            <input
                                className={field}
                                value={form.data.headline}
                                placeholder="Selling homes in Manly and the Northern Beaches"
                                onChange={(e) => form.setData('headline', e.target.value)}
                            />
                            <InputError message={form.errors.headline} />
                        </label>
                        <label className="font-medium">
                            About you
                            <textarea rows={6} className={field} value={form.data.bio} onChange={(e) => form.setData('bio', e.target.value)} />
                            <InputError message={form.errors.bio} />
                        </label>
                        <label className="font-medium">
                            Video (YouTube or Vimeo link)
                            <input
                                type="url"
                                className={field}
                                value={form.data.video_url}
                                placeholder="https://www.youtube.com/watch?v=…"
                                onChange={(e) => form.setData('video_url', e.target.value)}
                            />
                            <InputError message={form.errors.video_url} />
                        </label>
                        <label className="font-medium">
                            Suburbs you work in (separate with commas)
                            <input className={field} value={areaText} onChange={(e) => setAreaText(e.target.value)} />
                        </label>
                        <fieldset>
                            <legend className="font-medium">Languages you speak</legend>
                            <div className="mt-1 flex flex-wrap gap-x-4">
                                {languages.map((l) => (
                                    <label key={l} className="flex min-h-11 items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.languages.includes(l)}
                                            onChange={(e) =>
                                                form.setData(
                                                    'languages',
                                                    e.target.checked ? [...form.data.languages, l] : form.data.languages.filter((x) => x !== l),
                                                )
                                            }
                                        />
                                        {l}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <label className="font-medium">
                            Accent colour (leave empty for {brand.network}’s colour)
                            <span className="mt-1 flex items-center gap-2">
                                <input
                                    type="color"
                                    aria-label="Accent colour"
                                    className="h-11 w-16 rounded"
                                    value={form.data.accent_color || brand.primary || '#1F5C4A'}
                                    onChange={(e) => form.setData('accent_color', e.target.value)}
                                />
                                {form.data.accent_color && (
                                    <button type="button" className="text-sm underline" onClick={() => form.setData('accent_color', '')}>
                                        Use the network’s colour
                                    </button>
                                )}
                            </span>
                            <InputError message={form.errors.accent_color} />
                        </label>
                        <label className="font-medium">
                            Banner photo (at least 1200 × 500 pixels)
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                className="mt-1 block"
                                onChange={(e) => form.setData('hero', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.hero} />
                        </label>
                        {site.hero_url && (
                            <label className="flex min-h-11 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.remove_hero}
                                    onChange={(e) => form.setData('remove_hero', e.target.checked)}
                                />{' '}
                                Remove the banner photo
                            </label>
                        )}
                        <p className="text-brand-muted text-sm">Your photo, phone and title come from My brand.</p>
                        <button type="button" className={`${primary} w-fit`} disabled={form.processing} onClick={save}>
                            Save my website
                        </button>
                    </div>
                </SectionCard>

                <SectionCard title="Your own domain (optional)">
                    {site.domain || site.pending_domain ? (
                        <div className="grid gap-3 text-sm">
                            <p>
                                <span className="font-semibold">{site.domain ?? site.pending_domain}</span>:{' '}
                                {site.domain_status === 'active'
                                    ? 'working'
                                    : site.domain_status === 'failing'
                                      ? 'not working right now'
                                      : 'waiting for the records below'}
                            </p>
                            {site.domain_error && <p className="bg-tone-amber-bg rounded-xl p-3">{site.domain_error}</p>}
                            {site.domain_status !== 'active' && (
                                <table className="w-full text-left">
                                    <thead>
                                        <tr>
                                            <th scope="col">Type</th>
                                            <th scope="col">Name</th>
                                            <th scope="col">Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {records.map((r) => (
                                            <tr key={`${r.type}${r.value}`}>
                                                <td>{r.type}</td>
                                                <td>{r.name}</td>
                                                <td className="font-mono break-all">{r.value}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    className={button}
                                    onClick={() => router.post('/agent/website/domain/check', {}, { preserveScroll: true })}
                                >
                                    Check now
                                </button>
                                <button
                                    type="button"
                                    className={button}
                                    onClick={() => router.delete('/agent/website/domain', { preserveScroll: true })}
                                >
                                    Remove domain
                                </button>
                            </div>
                        </div>
                    ) : (
                        <form
                            className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
                            onSubmit={(e) => {
                                e.preventDefault();
                                domain.post('/agent/website/domain', { preserveScroll: true });
                            }}
                        >
                            <label className="text-sm font-medium">
                                A domain you own, like janesmithrealestate.com.au
                                <input className={field} value={domain.data.domain} onChange={(e) => domain.setData('domain', e.target.value)} />
                                <InputError message={domain.errors.domain} />
                            </label>
                            <button type="submit" className={primary} disabled={domain.processing}>
                                Add domain
                            </button>
                        </form>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
