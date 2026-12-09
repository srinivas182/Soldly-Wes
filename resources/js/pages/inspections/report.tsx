import { useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { type InspectionReportData, InspectionReportView } from '@/components/soldly/inspection-report';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface ReportProps {
    area: 'agency' | 'agent' | 'seller';
    listing: string;
    report: InspectionReportData;
    canShare: boolean;
}

/** The vendor report in the back office, with sharing for agencies. */
export default function Report({ area, listing, report, canShare }: ReportProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ email: '' });

    return (
        <BackOfficeShell area={area} title="Buyer interest">
            <PageHeader title={`Buyer interest: ${report.address}`} description="Enquiries, inspections and what buyers said, week by week." />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {canShare && (
                <SectionCard title="Send to the vendor" className="mb-5">
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/${area}/listings/${listing}/inspection-report/share`, {
                                preserveScroll: true,
                                onSuccess: () => form.reset(),
                            });
                        }}
                    >
                        <label className="min-w-60 flex-1 text-sm font-medium">
                            Vendor's email
                            <input
                                type="email"
                                className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                            <InputError message={form.errors.email} />
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                            disabled={form.processing}
                        >
                            Send a link
                        </button>
                    </form>
                </SectionCard>
            )}
            <InspectionReportView report={report} />
        </BackOfficeShell>
    );
}
