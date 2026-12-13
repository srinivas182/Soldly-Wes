import { Check } from 'lucide-react';

import { EnquiryForm } from '@/components/soldly/enquiry-form';
import { PageHero } from '@/components/soldly/page-hero';
import PlatformLayout from '@/layouts/platform-layout';

interface DemoProps {
    intent: 'demo' | 'trial';
    plan: string | null;
}

/**
 * Book a demo or ask for a free trial. Self-serve trial sign-up with checkout arrives in
 * Sprint 2; until then the team sets the trial up after a short call.
 */
export default function Demo({ intent, plan }: DemoProps) {
    const trial = intent === 'trial';
    const title = trial ? 'Start your 14-day free trial' : 'Book a demo';

    return (
        <PlatformLayout audience="agents" title={title} description="See how SoldSolo helps your agency run a branded private-sale service.">
            <PageHero
                eyebrow={trial ? 'Free trial' : 'Book a demo'}
                title={title}
                intro={
                    trial
                        ? 'Tell us about your agency and we will set up your trial with your branding, usually the same business day.'
                        : 'A 20-minute call with a walk-through of your storefront, seller journey and portal publishing.'
                }
            />
            <section className="mx-auto grid max-w-6xl gap-12 px-4 py-14 sm:px-6 lg:grid-cols-[.9fr_1.1fr]">
                <div>
                    <h2 className="text-2xl font-bold">What you get</h2>
                    <ul className="mt-6 space-y-3">
                        {['No setup fee and no lock-in', 'Unlimited sellers on every plan', 'Help moving from your current software'].map((point) => (
                            <li key={point} className="flex gap-2">
                                <Check className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                {point}
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="border-brand-line rounded-3xl border bg-white p-6 shadow-sm sm:p-8">
                    <EnquiryForm
                        type="partner"
                        submitLabel={trial ? 'Request my free trial' : 'Book my demo'}
                        initialMessage={plan ? `Interested in the ${plan} plan (${trial ? 'free trial' : 'demo'}).` : ''}
                    />
                </div>
            </section>
        </PlatformLayout>
    );
}
