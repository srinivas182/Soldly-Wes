import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ExternalLink, Eye, FilePlus2, Globe, Lock, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StorefrontTabs } from '@/components/soldly/storefront-tabs';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';
import { type SharedData } from '@/types';

type MenuLink = {
    label: string;
    href: string;
};

type FooterColumn = {
    title: string;
    links: MenuLink[];
};

interface Theme {
    logo_path: string | null;
    favicon_path: string | null;
    primary: string;
    accent: string;
    heading_font: string;
    body_font: string;
}

interface PageRow {
    id: number;
    title: string;
    path: string;
    home: boolean;
    in_menu: boolean;
    status: 'draft' | 'changes' | 'live';
    published_at: string | null;
    updated_at: string | null;
}

interface WebsiteIndexProps {
    base: string;
    shell: AreaKey;
    sites: Record<string, string>;
    site: { key: string; label: string; url: string };
    related?: { label: string; href: string }[];
    themeEditable?: boolean;
    pages: PageRow[];
    settings: {
        draft: { theme?: Partial<Theme>; menus?: { header?: MenuLink[]; footer?: FooterColumn[] } };
        live: boolean;
        published_at: string | null;
        preview: { logo_url: string | null; favicon_url: string | null } | null;
    };
    fonts: Record<string, string>;
    pageLimit?: number | null;
    pagesUsed?: number;
    templates?: TemplateRow[];
    manageTemplates?: { key: string; name: string; active: boolean; builtin: boolean }[] | null;
    /** Sprint 33.2: an agent's own website. */
    agentSite?: AgentSiteInfo;
}

export interface AgentSiteInfo {
    published: boolean;
    lock: 'content' | 'layout' | 'full';
    lock_label: string;
    approval: boolean;
    completeness: { percent: number; items: { key: string; label: string; done: boolean; why: string }[] };
}

/** A ready-made website (Sprint 30.7). */
interface TemplateRow {
    key: string;
    name: string;
    description: string;
    pages: string[];
    allowed: boolean;
}

const input =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 outline-none focus-visible:ring-2';

export const statusBadge: Record<PageRow['status'], { label: string; className: string }> = {
    live: { label: 'Live', className: 'bg-emerald-50 text-emerald-800' },
    changes: { label: 'Unpublished changes', className: 'bg-amber-50 text-amber-900' },
    draft: { label: 'Draft, not live', className: 'bg-slate-100 text-slate-700' },
};

const statusText: Record<string, string> = {
    'settings-saved': 'Theme and menus saved as a draft. Publish them to show visitors.',
    'settings-published': 'Theme and menus are live.',
    'page-deleted': 'Page deleted.',
    'template-applied': 'Template added as drafts. Check each page, then publish it. Visitors still see your current pages.',
    'template-saved': 'Saved as a template. Agencies can now use it.',
    'template-offered': 'Template offered to agencies again.',
    'template-retired': 'Template retired. Agencies already using it keep their pages.',
    'review-requested': 'Sent to your principal to approve. You’ll get an email when it’s live.',
};

/** An agent's site: how complete it is, and what the agency allows (Sprint 33.2). */
function AgentSiteCard({ info }: { info: AgentSiteInfo }) {
    const todo = info.completeness.items.filter((i) => !i.done);

    return (
        <SectionCard title={`Your website is ${info.completeness.percent}% complete`}>
            <div
                className="bg-brand-line h-2 overflow-hidden rounded-full"
                role="progressbar"
                aria-valuenow={info.completeness.percent}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-label="How complete your website is"
            >
                <div className="bg-brand-green h-full" style={{ width: `${info.completeness.percent}%` }} />
            </div>
            {todo.length > 0 && (
                <ul className="mt-3 space-y-1.5 text-sm">
                    {todo.map((i) => (
                        <li key={i.key}>
                            <span className="font-medium">{i.label}.</span> <span className="text-brand-muted">{i.why}</span>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-brand-muted mt-3 text-sm">
                {info.lock_label}. {info.approval ? 'Your principal approves changes before they go live.' : 'Your changes go live when you publish.'}
                {!info.published && ' Your website isn’t live yet.'}
            </p>
        </SectionCard>
    );
}

/** Website builder home (Sprint 19.4): the site's pages, theme and menus. */
export default function WebsiteIndex({
    base,
    shell,
    sites,
    site,
    related = [],
    themeEditable = true,
    pages,
    settings,
    fonts,
    pageLimit = null,
    pagesUsed,
    templates = [],
    manageTemplates = null,
    agentSite,
}: WebsiteIndexProps) {
    const { flash } = usePage<SharedData>().props;
    const create = useForm({ title: '', slug: '' });
    const createPage: FormEventHandler = (e) => {
        e.preventDefault();
        create.post(`${base}/pages?site=${site.key}`);
    };

    return (
        <BackOfficeShell area={shell} title="Website">
            <PageHeader
                title="Website"
                description="Build your pages from sections, preview them on a phone and desktop, and publish when you are happy."
                actions={
                    <>
                        {related.map((link) => (
                            <Link
                                key={link.href}
                                href={link.href}
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 font-medium"
                            >
                                {link.label}
                            </Link>
                        ))}
                        <a
                            href={site.url}
                            target="_blank"
                            rel="noreferrer"
                            className="border-brand-line inline-flex min-h-10 items-center gap-2 rounded-full border bg-white px-4 font-medium"
                        >
                            <ExternalLink className="size-4" aria-hidden="true" />
                            View site<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                    </>
                }
            />

            {shell === 'agency' && <StorefrontTabs current="Pages and menus" />}

            {flash?.status && statusText[flash.status] && (
                <p role="status" className="mb-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {statusText[flash.status]}
                </p>
            )}

            {agentSite && (
                <div className="mb-6">
                    <AgentSiteCard info={agentSite} />
                </div>
            )}

            {Object.keys(sites).length > 1 && (
                <nav aria-label="Choose a site" className="mb-6 flex flex-wrap gap-2">
                    {Object.entries(sites).map(([key, label]) => (
                        <Link
                            key={key}
                            href={`${base}?site=${key}`}
                            aria-current={key === site.key ? 'page' : undefined}
                            className={
                                key === site.key
                                    ? 'bg-brand-ink inline-flex min-h-10 items-center gap-2 rounded-full px-4 text-sm font-medium text-white'
                                    : 'border-brand-line inline-flex min-h-10 items-center gap-2 rounded-full border bg-white px-4 text-sm font-medium'
                            }
                        >
                            <Globe className="size-4" aria-hidden="true" />
                            {label}
                        </Link>
                    ))}
                </nav>
            )}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <SectionCard title="Pages">
                    {pageLimit !== null && (
                        <div className="mb-3">
                            <p className="text-sm">
                                <strong>
                                    {pagesUsed ?? pages.length} of {pageLimit}
                                </strong>{' '}
                                pages used on your plan.
                                {(pagesUsed ?? pages.length) >= pageLimit - 2 && (
                                    <>
                                        {' '}
                                        <Link href="/agency/billing" className="text-brand-green font-medium underline">
                                            More pages
                                        </Link>
                                    </>
                                )}
                            </p>
                            <div
                                className="bg-brand-cream mt-1 h-2 overflow-hidden rounded-full"
                                role="progressbar"
                                aria-label="Pages used"
                                aria-valuemin={0}
                                aria-valuemax={pageLimit}
                                aria-valuenow={pagesUsed ?? pages.length}
                            >
                                <div
                                    className="bg-brand-green h-full"
                                    style={{ width: `${Math.min(100, ((pagesUsed ?? pages.length) / pageLimit) * 100)}%` }}
                                />
                            </div>
                        </div>
                    )}
                    <ul className="divide-brand-line divide-y">
                        {pages.map((page) => (
                            <li key={page.id} className="flex flex-wrap items-center gap-3 py-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">
                                        {page.title}
                                        {page.home && <span className="text-brand-muted ml-2 text-xs font-normal">Home page</span>}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {page.path}
                                        {page.in_menu && ' · in the menu'}
                                    </p>
                                </div>
                                <span className={`rounded-full px-2.5 py-1 text-xs font-medium ${statusBadge[page.status].className}`}>
                                    {statusBadge[page.status].label}
                                </span>
                                <Link
                                    href={`${base}/pages/${page.id}`}
                                    className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-medium text-white"
                                >
                                    Edit<span className="sr-only"> {page.title}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <form
                        onSubmit={createPage}
                        className="border-brand-line mt-5 grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                    >
                        <div>
                            <label htmlFor="new-title" className="text-sm font-medium">
                                New page title
                            </label>
                            <input
                                id="new-title"
                                className={input}
                                value={create.data.title}
                                onChange={(e) => create.setData('title', e.target.value)}
                                required
                            />
                            <InputError message={create.errors.title} />
                        </div>
                        <div>
                            <label htmlFor="new-slug" className="text-sm font-medium">
                                Web address <span className="text-brand-muted font-normal">(optional)</span>
                            </label>
                            <input
                                id="new-slug"
                                className={input}
                                placeholder="our-story"
                                value={create.data.slug}
                                onChange={(e) => create.setData('slug', e.target.value)}
                            />
                            <InputError message={create.errors.slug} />
                        </div>
                        <button
                            type="submit"
                            disabled={create.processing}
                            className="bg-brand-green inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 font-medium text-white"
                        >
                            <FilePlus2 className="size-4" aria-hidden="true" />
                            Add page
                        </button>
                    </form>
                </SectionCard>

                {shell !== 'agent' && <ThemeForm base={base} site={site.key} settings={settings} fonts={fonts} themeEditable={themeEditable} />}
            </div>

            {templates.length > 0 && <Templates base={base} siteKey={site.key} templates={templates} agent={shell === 'agent'} />}
            {manageTemplates && <ManageTemplates base={base} siteKey={site.key} templates={manageTemplates} />}
        </BackOfficeShell>
    );
}

function ThemeForm({
    base,
    site,
    settings,
    fonts,
    themeEditable,
}: {
    base: string;
    site: string;
    settings: WebsiteIndexProps['settings'];
    fonts: Record<string, string>;
    themeEditable: boolean;
}) {
    const theme = settings.draft.theme ?? {};
    const form = useForm<{
        theme: { primary: string; accent: string; heading_font: string; body_font: string; remove_logo: boolean; remove_favicon: boolean };
        menus: { header: MenuLink[]; footer: FooterColumn[] };
        logo: File | null;
        favicon: File | null;
        publish: boolean;
    }>({
        theme: {
            primary: theme.primary ?? '#1F5C4A',
            accent: theme.accent ?? '#C8A24A',
            heading_font: theme.heading_font ?? 'inter',
            body_font: theme.body_font ?? 'inter',
            remove_logo: false,
            remove_favicon: false,
        },
        menus: { header: settings.draft.menus?.header ?? [], footer: settings.draft.menus?.footer ?? [] },
        logo: null,
        favicon: null,
        publish: false,
    });
    const [publishing, setPublishing] = useState(false);

    const save = (publish: boolean) => {
        setPublishing(publish);
        form.transform((d) => ({ ...d, publish }));
        form.post(`${base}/settings?site=${site}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.setData((d) => ({ ...d, logo: null, favicon: null })),
        });
    };
    const setHeader = (header: MenuLink[]) => form.setData('menus', { ...form.data.menus, header });
    const setFooter = (footer: FooterColumn[]) => form.setData('menus', { ...form.data.menus, footer });
    const t = form.data.theme;

    return (
        <SectionCard title={themeEditable ? 'Theme and menus' : 'Menus'}>
            <p className="text-brand-muted -mt-2 mb-4 text-sm">
                {settings.live
                    ? 'Live.'
                    : settings.published_at
                      ? 'You have changes that are not published yet.'
                      : 'Not published yet: visitors see the standard look.'}
            </p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    save(false);
                }}
                className="space-y-5"
            >
                {themeEditable ? (
                    <>
                        <fieldset className="grid gap-4 sm:grid-cols-2">
                            <legend className="mb-2 text-sm font-semibold">Logo and icon</legend>
                            <div>
                                <label htmlFor="theme-logo" className="text-sm font-medium">
                                    Logo (PNG, JPG or WebP, up to 2 MB)
                                </label>
                                {settings.preview?.logo_url && !t.remove_logo && (
                                    <img src={settings.preview.logo_url} alt="Current logo" className="mt-2 h-10 w-auto" />
                                )}
                                <input
                                    id="theme-logo"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="mt-1 block w-full text-sm"
                                    onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)}
                                />
                                {settings.preview?.logo_url && (
                                    <label className="mt-1 flex items-center gap-2 text-xs">
                                        <input
                                            type="checkbox"
                                            checked={t.remove_logo}
                                            onChange={(e) => form.setData('theme', { ...t, remove_logo: e.target.checked })}
                                        />{' '}
                                        Use the standard logo
                                    </label>
                                )}
                                <InputError message={form.errors.logo} />
                            </div>
                            <div>
                                <label htmlFor="theme-favicon" className="text-sm font-medium">
                                    Browser icon (PNG or ICO, square)
                                </label>
                                {settings.preview?.favicon_url && !t.remove_favicon && (
                                    <img src={settings.preview.favicon_url} alt="Current icon" className="mt-2 size-8" />
                                )}
                                <input
                                    id="theme-favicon"
                                    type="file"
                                    accept="image/png,image/x-icon"
                                    className="mt-1 block w-full text-sm"
                                    onChange={(e) => form.setData('favicon', e.target.files?.[0] ?? null)}
                                />
                                {settings.preview?.favicon_url && (
                                    <label className="mt-1 flex items-center gap-2 text-xs">
                                        <input
                                            type="checkbox"
                                            checked={t.remove_favicon}
                                            onChange={(e) => form.setData('theme', { ...t, remove_favicon: e.target.checked })}
                                        />{' '}
                                        Use the standard icon
                                    </label>
                                )}
                                <InputError message={form.errors.favicon} />
                            </div>
                        </fieldset>

                        <fieldset className="grid gap-4 sm:grid-cols-2">
                            <legend className="mb-2 text-sm font-semibold">Colours and fonts</legend>
                            {(['primary', 'accent'] as const).map((key) => (
                                <div key={key}>
                                    <label htmlFor={`theme-${key}`} className="text-sm font-medium">
                                        {key === 'primary' ? 'Main colour' : 'Accent colour'}
                                    </label>
                                    <div className="mt-1 flex items-center gap-2">
                                        <input
                                            id={`theme-${key}`}
                                            type="color"
                                            value={t[key]}
                                            onChange={(e) => form.setData('theme', { ...t, [key]: e.target.value })}
                                            className="h-10 w-14 rounded border"
                                        />
                                        <span className="text-brand-muted font-mono text-sm">{t[key].toUpperCase()}</span>
                                    </div>
                                </div>
                            ))}
                            {(['heading_font', 'body_font'] as const).map((key) => (
                                <div key={key}>
                                    <label htmlFor={`theme-${key}`} className="text-sm font-medium">
                                        {key === 'heading_font' ? 'Heading font' : 'Text font'}
                                    </label>
                                    <select
                                        id={`theme-${key}`}
                                        className={input}
                                        value={t[key]}
                                        onChange={(e) => form.setData('theme', { ...t, [key]: e.target.value })}
                                    >
                                        {Object.entries(fonts).map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            ))}
                            <p className="text-brand-muted text-xs sm:col-span-2">
                                Colours too pale for white text are darkened automatically so pages stay readable.
                            </p>
                        </fieldset>
                    </>
                ) : (
                    <p className="bg-brand-cream rounded-lg px-3 py-2 text-sm">
                        Your logo, colours and fonts come from your brand settings, so every page, brochure and email matches.
                    </p>
                )}

                <fieldset>
                    <legend className="text-sm font-semibold">Header menu</legend>
                    <p className="text-brand-muted text-xs">
                        Leave empty to keep the standard menu. Published pages marked "show in the menu" are added at the end.
                    </p>
                    <LinkRows rows={form.data.menus.header} onChange={setHeader} max={8} idPrefix="header" />
                </fieldset>

                <fieldset>
                    <legend className="text-sm font-semibold">Footer columns</legend>
                    <p className="text-brand-muted text-xs">Up to three of your own columns. The legal links always stay.</p>
                    <div className="mt-2 space-y-4">
                        {form.data.menus.footer.map((column, i) => (
                            <div key={i} className="border-brand-line rounded-xl border p-3">
                                <div className="flex items-end gap-2">
                                    <div className="flex-1">
                                        <label htmlFor={`footer-${i}-title`} className="text-xs font-medium">
                                            Column heading
                                        </label>
                                        <input
                                            id={`footer-${i}-title`}
                                            className={input}
                                            value={column.title}
                                            onChange={(e) =>
                                                setFooter(form.data.menus.footer.map((c, j) => (j === i ? { ...c, title: e.target.value } : c)))
                                            }
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setFooter(form.data.menus.footer.filter((_, j) => j !== i))}
                                        className="inline-flex size-10 items-center justify-center rounded-lg hover:bg-red-50"
                                        aria-label={`Remove column ${column.title || i + 1}`}
                                    >
                                        <Trash2 className="size-4 text-red-700" aria-hidden="true" />
                                    </button>
                                </div>
                                <LinkRows
                                    rows={column.links}
                                    onChange={(links) => setFooter(form.data.menus.footer.map((c, j) => (j === i ? { ...c, links } : c)))}
                                    max={10}
                                    idPrefix={`footer-${i}`}
                                />
                            </div>
                        ))}
                        {form.data.menus.footer.length < 3 && (
                            <button
                                type="button"
                                onClick={() => setFooter([...form.data.menus.footer, { title: '', links: [] }])}
                                className="text-brand-green inline-flex items-center gap-1.5 text-sm font-medium"
                            >
                                <Plus className="size-4" aria-hidden="true" /> Add a footer column
                            </button>
                        )}
                    </div>
                </fieldset>

                <div className="flex flex-wrap gap-2 pt-2">
                    <button type="submit" disabled={form.processing} className="border-brand-ink min-h-11 rounded-full border px-5 font-medium">
                        {form.processing && !publishing ? 'Saving…' : 'Save draft'}
                    </button>
                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => save(true)}
                        className="bg-brand-green min-h-11 rounded-full px-5 font-medium text-white"
                    >
                        {form.processing && publishing ? 'Publishing…' : 'Save and publish'}
                    </button>
                </div>
            </form>
        </SectionCard>
    );
}

/** Rows of menu links, each with a label and where it goes, reorderable. */
export function LinkRows({
    rows,
    onChange,
    max,
    idPrefix,
}: {
    rows: MenuLink[];
    onChange: (rows: MenuLink[]) => void;
    max: number;
    idPrefix: string;
}) {
    const move = (i: number, by: number) => {
        const next = [...rows];
        const [row] = next.splice(i, 1);
        next.splice(i + by, 0, row);
        onChange(next);
    };
    return (
        <div className="mt-2 space-y-2">
            {rows.map((row, i) => (
                <div key={i} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
                    <div>
                        <label htmlFor={`${idPrefix}-${i}-label`} className="text-xs font-medium">
                            Label
                        </label>
                        <input
                            id={`${idPrefix}-${i}-label`}
                            className={input}
                            value={row.label}
                            onChange={(e) => onChange(rows.map((r, j) => (j === i ? { ...r, label: e.target.value } : r)))}
                        />
                    </div>
                    <div>
                        <label htmlFor={`${idPrefix}-${i}-href`} className="text-xs font-medium">
                            Goes to
                        </label>
                        <input
                            id={`${idPrefix}-${i}-href`}
                            className={input}
                            placeholder="/pricing or https://…"
                            value={row.href}
                            onChange={(e) => onChange(rows.map((r, j) => (j === i ? { ...r, href: e.target.value } : r)))}
                        />
                    </div>
                    <div className="flex">
                        <button
                            type="button"
                            disabled={i === 0}
                            onClick={() => move(i, -1)}
                            className="inline-flex size-10 items-center justify-center rounded-lg disabled:opacity-30"
                            aria-label={`Move ${row.label || 'link'} up`}
                        >
                            <ArrowUp className="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            disabled={i === rows.length - 1}
                            onClick={() => move(i, 1)}
                            className="inline-flex size-10 items-center justify-center rounded-lg disabled:opacity-30"
                            aria-label={`Move ${row.label || 'link'} down`}
                        >
                            <ArrowDown className="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            onClick={() => onChange(rows.filter((_, j) => j !== i))}
                            className="inline-flex size-10 items-center justify-center rounded-lg hover:bg-red-50"
                            aria-label={`Remove ${row.label || 'link'}`}
                        >
                            <Trash2 className="size-4 text-red-700" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            ))}
            {rows.length < max && (
                <button
                    type="button"
                    onClick={() => onChange([...rows, { label: '', href: '' }])}
                    className="text-brand-green inline-flex items-center gap-1.5 text-sm font-medium"
                >
                    <Plus className="size-4" aria-hidden="true" /> Add a link
                </button>
            )}
        </div>
    );
}

/** Ready-made websites (Sprint 30.7): preview first, then add them as drafts. */
function Templates({ base, siteKey, templates, agent = false }: { base: string; siteKey: string; templates: TemplateRow[]; agent?: boolean }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const apply = (t: TemplateRow) => {
        const question = agent
            ? `Use the ${t.name} design for your home page? It goes in as a draft; your live page stays as it is until you publish.`
            : `Add the ${t.name} pages as drafts? Your live pages stay as they are until you publish.`;
        if (!window.confirm(question)) return;
        router.post(`${base}/templates/${t.key}/apply?site=${siteKey}`, {}, { preserveScroll: true });
    };
    return (
        <SectionCard title={agent ? 'Choose your design' : 'Ready-made websites'} className="mt-6">
            <p className="text-brand-muted mb-4 text-sm">
                {agent
                    ? 'Six designs for your own website, each already written for you: your photo, star rating and numbers at the top, then your homes for sale, recent sales, reviews, suburbs and a contact form. Your details fill in automatically. It arrives as a draft for you to edit and publish.'
                    : 'Each one is a full website already written for an agency: home, our story, selling, renting and contact pages, with your name, phone and email filled in and your own listings, team and reviews shown live. Pages arrive as drafts for you to check and publish.'}
            </p>
            {errors.template && <InputError message={errors.template} className="mb-3" />}
            <ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                {templates.map((t) => (
                    <li key={t.key} className="border-brand-line flex flex-col overflow-hidden rounded-2xl border bg-white">
                        <img
                            src={agent ? `/images/agent-templates/${t.key}.jpg` : `/images/site-templates/previews/${t.key}.jpg`}
                            alt={`Preview of the ${t.name} template's home page`}
                            className="bg-brand-cream aspect-[4/3] w-full object-cover object-top"
                            loading="lazy"
                            onError={(e) => {
                                e.currentTarget.style.visibility = 'hidden';
                            }}
                        />
                        <div className="flex flex-1 flex-col p-4">
                            <h3 className="font-semibold">
                                {t.name}
                                {!t.allowed && <Lock className="text-brand-muted ml-1.5 inline size-4" aria-label="Not on your plan" />}
                            </h3>
                            <p className="text-brand-muted mt-1 flex-1 text-sm">{t.description}</p>
                            <p className="text-brand-muted mt-2 text-xs">Pages: {t.pages.join(', ')}</p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <a
                                    href={`${base}/templates/${t.key}/preview?site=${siteKey}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-medium"
                                >
                                    <Eye className="size-4" aria-hidden="true" /> Preview<span className="sr-only"> {t.name}</span>
                                </a>
                                {t.allowed ? (
                                    <button
                                        type="button"
                                        onClick={() => apply(t)}
                                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-medium text-white"
                                    >
                                        Use {t.name}
                                    </button>
                                ) : (
                                    <Link
                                        href="/agency/billing"
                                        className="text-brand-green inline-flex min-h-10 items-center text-sm font-medium underline"
                                    >
                                        Available on a bigger plan
                                    </Link>
                                )}
                            </div>
                        </div>
                    </li>
                ))}
            </ul>
        </SectionCard>
    );
}

/** HQ: offer or retire templates, and keep this site's pages as a new one (Sprint 30.7). */
function ManageTemplates({
    base,
    siteKey,
    templates,
}: {
    base: string;
    siteKey: string;
    templates: { key: string; name: string; active: boolean; builtin: boolean }[];
}) {
    const form = useForm({ name: '', description: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/templates?site=${siteKey}`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <SectionCard title="Templates for agencies" className="mt-6">
            <ul className="divide-brand-line divide-y">
                {templates.map((t) => (
                    <li key={t.key} className="flex flex-wrap items-center justify-between gap-3 py-2">
                        <span>
                            {t.name}
                            <span className="text-brand-muted text-sm">
                                {t.builtin ? ' · built in' : ' · made by HQ'}
                                {t.active ? '' : ' · retired'}
                            </span>
                        </span>
                        <button
                            type="button"
                            className="border-brand-line min-h-10 rounded-full border px-4 text-sm font-medium"
                            onClick={() => router.post(`${base}/templates/${t.key}/toggle?site=${siteKey}`, {}, { preserveScroll: true })}
                        >
                            {t.active ? 'Retire' : 'Offer again'}
                            <span className="sr-only"> {t.name}</span>
                        </button>
                    </li>
                ))}
            </ul>
            <form
                onSubmit={submit}
                className="border-brand-line mt-4 grid gap-3 rounded-xl border border-dashed p-4 sm:grid-cols-[1fr_2fr_auto] sm:items-end"
            >
                <label className="text-sm font-medium">
                    New template name
                    <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={form.errors.name} />
                </label>
                <label className="text-sm font-medium">
                    What it's for
                    <input className={input} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    <InputError message={form.errors.description} />
                </label>
                <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-medium text-white">
                    Save these pages as a template
                </button>
            </form>
        </SectionCard>
    );
}
