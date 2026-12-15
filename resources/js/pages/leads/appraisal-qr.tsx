/** Appraisal QR codes (Sprint 45.1): one per place, with scans, appraisal requests and listings won. */
import { router, useForm, usePage } from '@inertiajs/react';
import { Download, QrCode } from 'lucide-react';

import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { SectionCard } from '@/components/soldly/section-card';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Code {
    id: number;
    label: string;
    url: string;
    scans: number;
    requests: number;
    won: number;
}

export default function AppraisalQrPage({ area, owner, codes }: { area: 'agent' | 'agency'; owner: string; codes: Code[] }) {
    const flash = (usePage<SharedData>().props as { flash?: { status?: string } }).flash;
    const form = useForm({ label: '' });

    return (
        <BackOfficeShell area={area} title="Appraisal QR">
            {area === 'agency' && <MarketingTabs current="Appraisal QR" />}
            <div className="max-w-4xl space-y-6">
                <header>
                    <h1 className="flex items-center gap-2 text-2xl font-semibold">
                        <QrCode className="size-6" aria-hidden="true" /> Appraisal QR
                    </h1>
                    <p className="text-muted-foreground mt-1">
                        Put it on signboards, letterbox flyers and business cards. Owners scan it, get a free price estimate and ask {owner} for an
                        appraisal. Make one for each place to see which works best.
                    </p>
                </header>
                {flash?.status && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl p-3 text-sm">
                        {flash.status}
                    </p>
                )}

                <ul className="grid gap-4 sm:grid-cols-2">
                    {codes.map((c) => (
                        <li key={c.id} className="border-brand-line rounded-2xl border bg-white p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="font-semibold">{c.label}</p>
                                    <p className="text-muted-foreground truncate text-xs">{c.url}</p>
                                </div>
                                <img src={`/${area}/appraisal-qr/${c.id}/download/svg`} alt={`QR code for ${c.label}`} className="size-20 shrink-0" />
                            </div>
                            <dl className="mt-3 grid grid-cols-3 gap-2 text-center">
                                {[
                                    ['Scans', c.scans],
                                    ['Appraisal requests', c.requests],
                                    ['Listings won', c.won],
                                ].map(([label, value]) => (
                                    <div key={label as string} className="bg-muted/50 rounded-lg p-2">
                                        <dt className="text-muted-foreground text-xs">{label}</dt>
                                        <dd className="text-lg font-semibold">{value}</dd>
                                    </div>
                                ))}
                            </dl>
                            <div className="mt-3 flex flex-wrap gap-2 text-sm">
                                {(['pdf', 'png', 'svg'] as const).map((f) => (
                                    <a
                                        key={f}
                                        href={`/${area}/appraisal-qr/${c.id}/download/${f}`}
                                        className="border-brand-line inline-flex min-h-9 items-center gap-1 rounded-full border px-3"
                                    >
                                        <Download className="size-3.5" aria-hidden="true" /> {f === 'pdf' ? 'Print card (PDF)' : f.toUpperCase()}
                                    </a>
                                ))}
                                {codes.length > 1 && (
                                    <button
                                        type="button"
                                        className="text-muted-foreground underline"
                                        onClick={() => {
                                            if (window.confirm(`Remove "${c.label}"? Printed copies will stop working.`)) {
                                                router.delete(`/${area}/appraisal-qr/${c.id}`, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Remove
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>

                <SectionCard title="Make a QR for another place">
                    <form
                        className="flex flex-wrap items-end gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/${area}/appraisal-qr`, { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <label className="block min-w-64 flex-1 text-sm">
                            <span className="mb-1 block font-medium">Where you’ll use it</span>
                            <input
                                className="border-brand-line w-full rounded-lg border px-3 py-2"
                                placeholder="Sold sign 12 Ocean Pde"
                                maxLength={80}
                                value={form.data.label}
                                onChange={(e) => form.setData('label', e.target.value)}
                            />
                        </label>
                        <Button type="submit" disabled={form.processing || form.data.label.trim() === ''}>
                            Make QR
                        </Button>
                        {form.errors.label && <p className="w-full text-sm text-red-700">{form.errors.label}</p>}
                    </form>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
