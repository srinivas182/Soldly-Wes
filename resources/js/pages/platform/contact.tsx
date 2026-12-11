import { EnquiryForm } from '@/components/soldly/enquiry-form';
import PlatformLayout from '@/layouts/platform-layout';

interface ContactProps {
    contact: { support_email: string; privacy_email: string; enquiries_email: string };
}

export default function Contact({ contact }: ContactProps) {
    return (
        <PlatformLayout title="Contact SoldSolo" description="Questions about SoldSolo for agencies, your account or privacy.">
            <section className="mx-auto grid max-w-6xl gap-12 px-4 py-12 sm:px-6 lg:grid-cols-[.9fr_1.1fr]">
                <div>
                    <h1 className="text-4xl font-bold tracking-tight">Contact us</h1>
                    <p className="text-brand-muted mt-4 text-lg">We reply within one business day, Australian time.</p>
                    <dl className="mt-8 space-y-5">
                        <div>
                            <dt className="font-semibold">Help with your account</dt>
                            <dd>
                                <a className="text-brand-green underline" href={`mailto:${contact.support_email}`}>
                                    {contact.support_email}
                                </a>
                            </dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Agencies and partnerships</dt>
                            <dd>
                                <a className="text-brand-green underline" href={`mailto:${contact.enquiries_email}`}>
                                    {contact.enquiries_email}
                                </a>
                            </dd>
                        </div>
                        <div>
                            <dt className="font-semibold">Privacy</dt>
                            <dd>
                                <a className="text-brand-green underline" href={`mailto:${contact.privacy_email}`}>
                                    {contact.privacy_email}
                                </a>
                            </dd>
                        </div>
                    </dl>
                </div>
                <div className="border-brand-line rounded-3xl border bg-white p-6 sm:p-8">
                    <h2 className="mb-5 text-xl font-semibold">Send us a question</h2>
                    <EnquiryForm type="general" submitLabel="Send question" />
                </div>
            </section>
        </PlatformLayout>
    );
}
