import { router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Translation = { locale: string; headline: string | null; description: string | null; status: string; updated_at: string | null };
type Props = {
    listing: { id: string; address: string; headline: string | null; description: string | null };
    locales: Record<string, { name: string; native: string }>;
    translations: Translation[];
    available: boolean;
    base: string;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';

function Check({ t, base, label }: { t: Translation; base: string; label: string }) {
    const form = useForm<{ headline: string; description: string; checked: boolean }>({
        headline: t.headline ?? '',
        description: t.description ?? '',
        checked: false,
    });

    return (
        <div className="grid gap-2 text-sm" lang={t.locale}>
            <p>
                <span
                    className={`rounded-full px-3 py-1 text-xs font-semibold ${t.status === 'approved' ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-tone-amber-bg'}`}
                >
                    {t.status === 'approved' ? 'Approved: buyers and portals see this' : 'Draft: not shown until approved'}
                </span>
            </p>
            <label className="font-medium">
                Headline ({label})
                <input className={field} value={form.data.headline} onChange={(e) => form.setData('headline', e.target.value)} />
            </label>
            <label className="font-medium">
                Description ({label})
                <textarea rows={8} className={field} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                <InputError message={form.errors.description} />
            </label>
            <label className="flex items-start gap-2" lang="en">
                <input type="checkbox" className="mt-1" checked={form.data.checked} onChange={(e) => form.setData('checked', e.target.checked)} />
                <span>Someone who reads {label} has checked it says the same as the English.</span>
            </label>
            <InputError message={form.errors.checked} />
            <span className="flex flex-wrap gap-2" lang="en">
                <button
                    type="button"
                    className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white"
                    disabled={form.processing}
                    onClick={() => form.put(`${base}/languages/${t.locale}`, { preserveScroll: true })}
                >
                    Approve
                </button>
                <button
                    type="button"
                    className="border-brand-ink min-h-11 rounded-full border px-4 font-semibold"
                    onClick={() => router.delete(`${base}/languages/${t.locale}`, { preserveScroll: true })}
                >
                    Remove
                </button>
            </span>
        </div>
    );
}

/** The listing in other languages (Sprint 18.5). */
export default function Languages({ listing, locales, translations, available, base }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState(false);
    const area = base.startsWith('/agency') ? 'agency' : base.startsWith('/agent/') ? 'agent' : 'seller';

    return (
        <BackOfficeShell area={area} title="Other languages">
            <PageHeader
                title="Other languages"
                description={`${listing.address}. Overseas buyers read the listing in their language on the property page and on overseas portals.`}
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title="Translate">
                    {!available ? (
                        <p className="text-sm">Translation isn’t switched on yet.</p>
                    ) : (
                        <div className="flex flex-wrap items-end gap-2 text-sm">
                            {Object.entries(locales).map(([code, l]) => (
                                <button
                                    key={code}
                                    type="button"
                                    className="border-brand-ink min-h-11 rounded-full border px-4 font-semibold"
                                    disabled={busy}
                                    onClick={() =>
                                        router.post(
                                            `${base}/languages`,
                                            { locale: code },
                                            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                                        )
                                    }
                                >
                                    {translations.some((t) => t.locale === code) ? `Translate again: ${l.name}` : `Translate into ${l.name}`}{' '}
                                    <span lang={code}>({l.native})</span>
                                </button>
                            ))}
                        </div>
                    )}
                    <InputError message={errors.locale} />
                    <p className="text-brand-muted mt-2 text-sm">
                        AI drafts the translation in Australia from your English headline and description. A person checks it before it’s shown.
                        Translate again after you change the English.
                    </p>
                </SectionCard>
                {translations.map((t) => (
                    <SectionCard key={t.locale} title={`${locales[t.locale]?.name ?? t.locale}`}>
                        <Check t={t} base={base} label={locales[t.locale]?.name ?? t.locale} />
                    </SectionCard>
                ))}
            </div>
        </BackOfficeShell>
    );
}
