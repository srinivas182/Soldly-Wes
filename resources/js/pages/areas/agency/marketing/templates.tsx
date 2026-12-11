import { router } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export type TemplateSummary = {
    id: number;
    kind: string;
    name: string;
    owner: string;
    style: string | null;
    description: string | null;
    built_in: boolean;
    locked: boolean;
    preset: string;
};

type Props = {
    kinds: { key: string; label: string; by_moment: boolean }[];
    moments: { key: string; label: string }[];
    templates: TemplateSummary[];
    choices: { kind: string; moment: string; template_id: number; locked: boolean }[];
    office: { id: number; name: string } | null;
    offices: { id: number; name: string }[];
    perListing: boolean;
    editor: boolean;
};

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const small = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';

/** "Brand and marketing" → Templates (Sprint 12.2). */
export default function TemplatesPage({ kinds, moments, templates, choices, office, offices, perListing, editor }: Props) {
    const query = office ? `?office=${office.id}` : '';
    const choose = (kind: string, moment: string, templateId: number, locked: boolean) =>
        router.post(`/agency/marketing/templates/choices${query}`, { kind, moment, template_id: templateId, locked }, { preserveScroll: true });

    return (
        <BackOfficeShell area="agency" title="Templates">
            <PageHeader
                title="Brand and marketing"
                description="Choose the template for each piece. Every listing's brochures, cards, signboards and social images are made from it, in your brand."
            />
            <MarketingTabs current="Templates" />
            <FlashStatus />
            {offices.length > 0 && (
                <label className="mb-5 block max-w-sm text-sm font-medium">
                    Templates for
                    <select
                        className={field}
                        value={office?.id ?? ''}
                        onChange={(e) => router.get('/agency/marketing/templates', e.target.value ? { office: e.target.value } : {})}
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
            {!office && (
                <label className="mb-5 flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={perListing}
                        onChange={(e) =>
                            router.put('/agency/marketing/templates/settings', { templates_per_listing: e.target.checked }, { preserveScroll: true })
                        }
                    />
                    Agents can choose different templates for a listing
                </label>
            )}
            {!editor && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-xl p-3 text-sm">
                    You can choose from SoldSolo's templates. Changing a template in the editor is part of the Pro and Network plans.
                </p>
            )}
            <div className="space-y-6">
                {kinds.map((kind) => {
                    const own = templates.filter((t) => t.kind === kind.key);
                    const rows = choices.filter((c) => c.kind === kind.key);
                    return (
                        <SectionCard key={kind.key} title={kind.label}>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {rows.map((c) => (
                                    <label key={c.moment} className="block text-sm font-medium">
                                        {kind.by_moment ? (moments.find((m) => m.key === c.moment)?.label ?? c.moment) : 'Template'}
                                        <select
                                            className={field}
                                            value={c.template_id}
                                            onChange={(e) => choose(kind.key, c.moment, Number(e.target.value), c.locked)}
                                            disabled={office !== null && c.locked}
                                        >
                                            {own.map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.name}
                                                    {t.owner === 'agency' ? ' (yours)' : ''}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                ))}
                            </div>
                            {offices.length > 0 && !office && (
                                <label className="mt-3 flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={rows.some((r) => r.locked)}
                                        onChange={(e) => choose(kind.key, rows[0].moment, rows[0].template_id, e.target.checked)}
                                    />
                                    Every office uses the agency's choice
                                </label>
                            )}
                            {office && rows.some((r) => r.locked) && (
                                <p className="text-brand-muted mt-2 text-xs">Head office has set this for every office.</p>
                            )}
                            <ul className="mt-4 divide-y">
                                {own.map((t) => (
                                    <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                                        <span>
                                            <span className="font-medium">{t.name}</span>
                                            <span className="text-brand-muted">
                                                {' '}
                                                · {t.owner === 'agency' ? 'your template' : (t.style ?? 'SoldSolo')} · {t.preset}
                                            </span>
                                        </span>
                                        {editor &&
                                            (t.owner === 'agency' ? (
                                                <a href={`/agency/marketing/templates/${t.id}`} className={small}>
                                                    Edit <span className="sr-only">{t.name}</span>
                                                </a>
                                            ) : (
                                                <button
                                                    type="button"
                                                    className={small}
                                                    onClick={() => router.post(`/agency/marketing/templates/${t.id}/copy`)}
                                                >
                                                    Customise <span className="sr-only">{t.name}</span>
                                                </button>
                                            ))}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    );
                })}
            </div>
        </BackOfficeShell>
    );
}
