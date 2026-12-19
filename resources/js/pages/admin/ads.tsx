import { router } from '@inertiajs/react';
import { useState } from 'react';

import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AdminAdsProps {
    margin: number;
    ready: { meta: boolean; google: boolean };
    ads: {
        id: number;
        agency: string;
        headline: string;
        status: string;
        test_mode: boolean;
        account: string;
        budget: number;
        spend: number;
        margin: number;
        enquiries: number;
        error: string | null;
    }[];
    billed: { spend: number; margin: number };
}

/** HQ: every ad, spend and margin, and the margin itself (Sprint 33.8). */
export default function AdminAds({ margin, ready, ads, billed }: AdminAdsProps) {
    const [value, setValue] = useState(String(margin));

    return (
        <BackOfficeShell area="admin" title="Ads">
            <PageHeader
                title="Ads"
                description="Every agency’s ads through Soldly’s Meta and Google accounts, what they spent and Soldly’s margin."
            />
            <AdminMoneyTabs current="Ads and margin" />
            <FlashStatus />
            <div className="grid gap-5 xl:grid-cols-[1fr_2fr]">
                <SectionCard title="Margin and accounts">
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.put('/admin/ads/margin', { margin: value }, { preserveScroll: true });
                        }}
                    >
                        <label className="text-sm font-medium">
                            Margin on spend (%)
                            <input
                                type="number"
                                min={0}
                                max={60}
                                step="0.5"
                                className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-2 text-sm"
                                value={value}
                                onChange={(e) => setValue(e.target.value)}
                            />
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Save
                        </button>
                    </form>
                    <p className="mt-3 text-sm">
                        Meta: {ready.meta ? 'connected' : 'test mode (not set up)'} · Google: {ready.google ? 'connected' : 'test mode (not set up)'}
                    </p>
                    <p className="mt-2 text-sm">
                        Billed so far: ${billed.spend.toLocaleString('en-AU')} spend, ${billed.margin.toLocaleString('en-AU')} margin.
                    </p>
                </SectionCard>
                <SectionCard title="Ads">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-2 pr-3">Agency</th>
                                    <th className="py-2 pr-3">Ad</th>
                                    <th className="py-2 pr-3">Status</th>
                                    <th className="py-2 pr-3">Budget</th>
                                    <th className="py-2 pr-3">Spent</th>
                                    <th className="py-2 pr-3">Margin</th>
                                    <th className="py-2">Enquiries</th>
                                </tr>
                            </thead>
                            <tbody>
                                {ads.map((a) => (
                                    <tr key={a.id} className="border-brand-line border-t">
                                        <td className="py-2 pr-3">{a.agency}</td>
                                        <td className="py-2 pr-3">
                                            {a.headline}
                                            {a.error && <span className="block text-xs text-red-700">{a.error}</span>}
                                        </td>
                                        <td className="py-2 pr-3">
                                            {a.status}
                                            {a.test_mode ? ' (test)' : ''}
                                            {a.account === 'own' ? ' · own account' : ''}
                                        </td>
                                        <td className="py-2 pr-3">${a.budget}</td>
                                        <td className="py-2 pr-3">${a.spend}</td>
                                        <td className="py-2 pr-3">${a.margin}</td>
                                        <td className="py-2">{a.enquiries}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
