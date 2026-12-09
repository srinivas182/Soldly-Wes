import { useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { type MarketingItem, MarketingItems } from '@/components/soldly/marketing-items';
import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface TemplateProps {
    template: {
        intro: string | null;
        about: string | null;
        method_of_sale: string;
        marketing: { item: string; cost_cents: number }[];
        commission_percent: string | null;
        fees_note: string | null;
    };
    methods: Record<string, string>;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

/** Where every proposal starts: the agency's words, method of sale, marketing items and fees. */
export default function ProposalTemplate({ template, methods }: TemplateProps) {
    const form = useForm({
        intro: template.intro ?? '',
        about: template.about ?? '',
        method_of_sale: template.method_of_sale,
        marketing: template.marketing.map((m) => ({ item: m.item, cost: String(m.cost_cents / 100) })) as MarketingItem[],
        commission_percent: template.commission_percent ?? '',
        fees_note: template.fees_note ?? '',
    });

    return (
        <BackOfficeShell area="agency" title="Proposal template">
            <PipelineTabs current="Pipeline" />
            <PageHeader title="Proposal template" description="Every new proposal starts from this. Agents adjust it for each owner." />
            <FlashStatus />
            <SectionCard title="Template">
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, commission_percent: d.commission_percent || null }));
                        form.put('/agency/proposal-template', { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        Introduction
                        <textarea className={input} rows={3} value={form.data.intro} onChange={(e) => form.setData('intro', e.target.value)} />
                    </label>
                    <label className="text-sm font-medium">
                        About the agency
                        <textarea className={input} rows={4} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
                    </label>
                    <label className="text-sm font-medium">
                        Usual method of sale
                        <select className={input} value={form.data.method_of_sale} onChange={(e) => form.setData('method_of_sale', e.target.value)}>
                            {Object.entries(methods).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <MarketingItems items={form.data.marketing} onChange={(v) => form.setData('marketing', v)} />
                    <label className="text-sm font-medium">
                        Usual commission (%, including GST)
                        <input
                            className={input}
                            inputMode="decimal"
                            value={form.data.commission_percent}
                            onChange={(e) => form.setData('commission_percent', e.target.value)}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        A note on fees
                        <textarea
                            className={input}
                            rows={3}
                            value={form.data.fees_note}
                            onChange={(e) => form.setData('fees_note', e.target.value)}
                        />
                    </label>
                    <div>
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                            Save the template
                        </button>
                    </div>
                </form>
            </SectionCard>
        </BackOfficeShell>
    );
}
