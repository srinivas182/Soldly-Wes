import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useMemo } from 'react';

import InputError from '@/components/input-error';
import { type BrandData } from '@/components/soldly/brand-fonts';
import { Signature } from '@/components/soldly/email-signature';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Props = {
    profile: { title: string | null; phone: string | null; tagline: string | null; photo_url: string | null; pending_photo_url: string | null };
    approveHeadshots: boolean;
    brand: BrandData;
    signature: string;
};

type BrandForm = { title: string; phone: string; tagline: string; photo: File | null };

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';

/** "My brand" (Sprint 12.1): an agent's own details inside the agency's brand kit. */
export default function AgentBrand({ profile, approveHeadshots, brand, signature }: Props) {
    const form = useForm<BrandForm>({ title: profile.title ?? '', phone: profile.phone ?? '', tagline: profile.tagline ?? '', photo: null });
    const chosen = useMemo(() => (form.data.photo ? URL.createObjectURL(form.data.photo) : null), [form.data.photo]);
    useEffect(() => () => (chosen ? URL.revokeObjectURL(chosen) : undefined), [chosen]);

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/agent/brand', { preserveScroll: true, forceFormData: true, onSuccess: () => form.setData('photo', null) });
    };

    return (
        <BackOfficeShell area="agent" title="My brand">
            <PageHeader title="My brand" description={`Your details on ${brand.name}'s brochures, signboards, proposals, emails and storefront.`} />
            <FlashStatus />
            <div className="grid gap-6 lg:grid-cols-2">
                <form onSubmit={save} noValidate>
                    <SectionCard title="Your details">
                        <div className="flex items-center gap-4">
                            {chosen || profile.photo_url ? (
                                <img src={chosen ?? profile.photo_url ?? ''} alt="Your headshot" className="size-20 rounded-full object-cover" />
                            ) : (
                                <span className="bg-brand-cream text-brand-muted inline-flex size-20 items-center justify-center rounded-full text-xs">
                                    No photo
                                </span>
                            )}
                            <label className="text-sm font-medium">
                                Headshot <span className="text-brand-muted font-normal">(at least 300 × 300)</span>
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="mt-1.5 block w-full text-sm"
                                    onChange={(e) => form.setData('photo', e.target.files?.[0] ?? null)}
                                />
                                <InputError message={form.errors.photo} />
                            </label>
                        </div>
                        {profile.pending_photo_url && (
                            <p className="bg-tone-blue-bg text-tone-blue-fg mt-3 rounded-xl p-3 text-sm">
                                Your new headshot is waiting for a principal's approval.
                            </p>
                        )}
                        {approveHeadshots && !profile.pending_photo_url && (
                            <p className="text-brand-muted mt-2 text-xs">New headshots are approved by a principal before they're used.</p>
                        )}
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Title
                                <input
                                    className={field}
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    maxLength={80}
                                    placeholder="Sales agent"
                                />
                                <InputError message={form.errors.title} />
                            </label>
                            <label className="block text-sm font-medium">
                                Mobile
                                <input
                                    className={field}
                                    type="tel"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                    maxLength={32}
                                />
                                <InputError message={form.errors.phone} />
                            </label>
                        </div>
                        <label className="mt-4 block text-sm font-medium">
                            Your line <span className="text-brand-muted font-normal">(optional)</span>
                            <input
                                className={field}
                                value={form.data.tagline}
                                onChange={(e) => form.setData('tagline', e.target.value)}
                                maxLength={80}
                                placeholder="Your Seaview specialist"
                            />
                            <InputError message={form.errors.tagline} />
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink mt-5 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                            disabled={form.processing}
                        >
                            {form.processing ? 'Saving…' : 'Save'}
                        </button>
                    </SectionCard>
                </form>
                <SectionCard title="Email signature">
                    <Signature name="Your signature" html={signature} />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
