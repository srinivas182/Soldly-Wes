import { Building2, LifeBuoy, ShieldCheck } from 'lucide-react';

import { EnquiryForm } from '@/components/soldly/enquiry-form';
import { PageHero } from '@/components/soldly/page-hero';
import PlatformLayout from '@/layouts/platform-layout';

interface ContactProps {
    contact: { support_email: string; privacy_email: string; enquiries_email: string };
}

/** Contact SoldSolo (Sprint 19.6 design). */
export default function Contact({ contact }: ContactProps) {
    const ways = [
        { icon: LifeBuoy, title: 'Help with your account', email: contact.support_email },
        { icon: Building2, title: 'Agencies and partnerships', email: contact.enquiries_email },
        { icon: ShieldCheck, title: 'Privacy', email: contact.privacy_email },
    ];

    return (
        <PlatformLayout title="Contact SoldSolo" description="Questions about SoldSolo for agencies, your account or privacy.">
            <PageHero eyebrow="Contact" title="Talk to the SoldSolo team" intro="We reply within one business day, Australian time." />
            <section className="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[.9fr_1.1fr]">
                <ul className="space-y-4">
                    {ways.map(({ icon: Icon, title, email }) => (
                        <li key={title} className="border-brand-line flex gap-4 rounded-2xl border bg-white p-5">
                            <span className="bg-brand-green/10 text-brand-green inline-flex size-11 shrink-0 items-center justify-center rounded-xl">
                                <Icon className="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p className="font-semibold">{title}</p>
                                <a className="text-brand-green break-all underline" href={`mailto:${email}`}>
                                    {email}
                                </a>
                            </div>
                        </li>
                    ))}
                </ul>
                <div className="border-brand-line rounded-3xl border bg-white p-6 shadow-sm sm:p-8">
                    <h2 className="mb-5 text-xl font-semibold">Send us a question</h2>
                    <EnquiryForm type="general" submitLabel="Send question" />
                </div>
            </section>
        </PlatformLayout>
    );
}
