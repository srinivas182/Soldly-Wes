import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import BackOfficeShell from '@/layouts/back-office-shell';

type ApplyForm = { business_name: string; abn: string; website: string; about: string; agree: boolean };

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

/** Apply to sell templates in SoldSolo's library (Sprint 12.3). */
export default function DesignerApply({ declined }: { declined: string | null }) {
    const form = useForm<ApplyForm>({ business_name: '', abn: '', website: '', about: '', agree: false });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/designer/apply');
    };

    return (
        <BackOfficeShell area="buyer" title="Sell templates on SoldSolo">
            <PageHeader
                title="Sell templates on SoldSolo"
                description="Design brochures, window cards, signboards, social images and letterbox pieces that agencies use for every listing. You keep 70% of each sale."
            />
            {declined && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mb-4 rounded-xl p-3 text-sm">Your last application wasn't approved: {declined}</p>
            )}
            <form onSubmit={submit} noValidate className="max-w-2xl">
                <SectionCard title="About you">
                    <label className="block text-sm font-medium">
                        Business or trading name
                        <input
                            className={field}
                            value={form.data.business_name}
                            onChange={(e) => form.setData('business_name', e.target.value)}
                            maxLength={120}
                        />
                        <InputError message={form.errors.business_name} />
                    </label>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <label className="block text-sm font-medium">
                            ABN <span className="text-brand-muted font-normal">(if you have one)</span>
                            <input
                                className={field}
                                inputMode="numeric"
                                value={form.data.abn}
                                onChange={(e) => form.setData('abn', e.target.value)}
                                maxLength={14}
                            />
                            <InputError message={form.errors.abn} />
                            <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                        </label>
                        <label className="block text-sm font-medium">
                            Portfolio link
                            <input
                                className={field}
                                type="url"
                                value={form.data.website}
                                onChange={(e) => form.setData('website', e.target.value)}
                                placeholder="https://"
                            />
                            <InputError message={form.errors.website} />
                        </label>
                    </div>
                    <label className="mt-4 block text-sm font-medium">
                        Your design experience
                        <textarea
                            className={field}
                            rows={5}
                            value={form.data.about}
                            onChange={(e) => form.setData('about', e.target.value)}
                            maxLength={2000}
                        />
                        <InputError message={form.errors.about} />
                    </label>
                    <label className="mt-4 flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={form.data.agree}
                            onChange={(e) => form.setData('agree', e.target.checked)}
                        />
                        <span>
                            My templates will be my own work. I won't copy another company's name, logo or design. SoldSolo reviews every template and
                            can take one down.
                        </span>
                    </label>
                    <InputError message={form.errors.agree} />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink mt-5 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        Apply
                    </button>
                </SectionCard>
            </form>
        </BackOfficeShell>
    );
}
