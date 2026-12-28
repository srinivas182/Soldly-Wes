import { type LegalInfo, LegalPage } from '@/components/soldly/legal-page';

interface Props {
    legal: LegalInfo;
    contact: { support_email: string };
}

export default function Terms({ legal, contact }: Props) {
    return (
        <LegalPage title="Terms of use" description="The terms that apply when you use SoldSolo." legal={legal}>
            <p>These terms apply when you use SoldSolo. By creating an account or using SoldSolo you agree to them.</p>

            <h2>What SoldSolo is</h2>
            <p>
                SoldSolo is software for selling property. SoldSolo itself is not a real estate agent and does not act for buyers or sellers. Where a
                storefront is run by an agency, that agency is responsible for the services it offers. Portal listings are published through licensed
                agencies.
            </p>

            <h2>Your account</h2>
            <ul>
                <li>Give accurate details and keep your sign-in details private.</li>
                <li>You are responsible for what happens in your account. Tell us straight away if you think someone else has used it.</li>
                <li>Agencies are responsible for their staff accounts and for approving the listings and partners they publish to.</li>
            </ul>

            <h2>Listings and content</h2>
            <ul>
                <li>You must have the right to sell or advertise the property and to use the photos and documents you upload.</li>
                <li>Listings must be accurate and follow the law in your state, including disclosure and underquoting rules.</li>
                <li>
                    Agencies own the contacts, listings and sale records they add to SoldSolo. We store and use them only to run the service for you,
                    as our privacy policy explains.
                </li>
                <li>You give SoldSolo permission to display and send your listing to the portals and partners you or your agency choose.</li>
                <li>We may remove content that is unlawful, misleading or breaks these terms.</li>
            </ul>

            <h2>Price estimates and buyer numbers</h2>
            <p>
                Price estimates are automated and indicative only. They are not a valuation and should not be relied on as one. Buyer numbers show
                active alerts on SoldSolo at that time and do not guarantee interest or a sale.
            </p>

            <h2>Payments</h2>
            <p>
                Prices include GST. Package and plan details, including what happens if you cancel, are shown before you pay. Nothing in these terms
                limits your rights under the Australian Consumer Law.
            </p>

            <h2>Fair use</h2>
            <p>
                Do not misuse SoldSolo: no spam, scraping, attempts to break security, or contacting people for anything other than the property they
                listed or asked about.
            </p>

            <h2>Liability</h2>
            <p>
                SoldSolo is provided with the care and skill the law requires. To the extent the law allows, we are not liable for indirect loss, or
                for the acts of buyers, sellers, agencies or portals.
            </p>

            <h2>Changes and contact</h2>
            <p>
                We may update these terms and will tell account holders about important changes before they apply. Questions:{' '}
                <a className="text-brand-green underline" href={`mailto:${contact.support_email}`}>
                    {contact.support_email}
                </a>
                .
            </p>
        </LegalPage>
    );
}
