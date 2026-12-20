import { Link } from '@inertiajs/react';

import { type LegalInfo, LegalPage } from '@/components/soldly/legal-page';
import { type WhereProcessed } from '@/lib/where-processed';

interface Props {
    legal: LegalInfo;
    contact: { privacy_email: string };
    processing?: WhereProcessed;
}

/** Collection notice under Australian Privacy Principle 5, linked from every form. */
export default function CollectionNotice({ legal, contact, processing }: Props) {
    const countries = processing?.countries ?? [];
    return (
        <LegalPage title="Collection notice" description="What we do with the details you give us in SoldSolo forms." legal={legal}>
            <p>
                When you fill in a form on SoldSolo, {legal.entity_name} collects the details you enter so we can do what you asked: reply to your
                enquiry, give you a price estimate, create your account or listing, or send the alerts you asked for.
            </p>
            <ul>
                <li>If you don't give us the details marked as required, we may not be able to help.</li>
                <li>We may share your details with the agency that runs the storefront you used, and with service providers who help us.</li>
                <li>
                    Listing details and agents' public profiles may be sent to socialrealestate.ai, our marketing and listing partner, when a package
                    includes it.
                </li>
                <li>
                    Your details are stored in Australia.{' '}
                    {countries.length > 0
                        ? `Some service providers, including our AI providers, process them overseas, mainly in ${countries.join(', ')}.`
                        : 'Some service providers may process limited details overseas.'}{' '}
                    The privacy policy says which.
                </li>
                <li>We only send marketing if you tick the box to agree, and you can unsubscribe at any time.</li>
            </ul>
            <p>
                Our{' '}
                <Link href="/privacy" className="text-brand-green underline">
                    privacy policy
                </Link>{' '}
                explains how to see or correct your information and how to complain. Contact{' '}
                <a className="text-brand-green underline" href={`mailto:${contact.privacy_email}`}>
                    {contact.privacy_email}
                </a>
                .
            </p>
        </LegalPage>
    );
}
