import { type LegalInfo, LegalPage } from '@/components/soldly/legal-page';
import { useSrePartner } from '@/lib/sre-partner';
import { describeServices, type WhereProcessed } from '@/lib/where-processed';

interface Props {
    legal: LegalInfo;
    contact: { privacy_email: string };
    processing?: WhereProcessed;
}

export default function Privacy({ legal, contact, processing }: Props) {
    const ai = processing?.ai ?? null;
    const voice = processing?.voice ?? [];
    const countries = processing?.countries ?? [];
    const sre = useSrePartner();

    return (
        <LegalPage title="Privacy policy" description="How SoldSolo collects, uses, stores and shares personal information." legal={legal}>
            <p>
                This policy explains how {legal.entity_name} ("SoldSolo", "we") handles personal information under the Privacy Act 1988 (Cth) and the
                Australian Privacy Principles. It covers the SoldSolo agency site, every SoldSolo storefront and our apps.
            </p>

            <h2>What we collect</h2>
            <ul>
                <li>Contact details: name, email address, phone number.</li>
                <li>Account details: sign-in details, settings and the agency you belong to.</li>
                <li>Property details you enter: address, features, photos, documents and prices.</li>
                <li>Buyer preferences: suburbs, price range and property types you want alerts for.</li>
                <li>Enquiries, messages, inspection bookings and offers made through SoldSolo.</li>
                <li>Payment records. Card details are handled by our payment provider; we never see or store full card numbers.</li>
                <li>Technical details: IP address, device and browser type, and the pages you use, recorded by our own systems.</li>
            </ul>

            <h2>How we collect it</h2>
            <p>
                Mostly from you, when you fill in a form, create an account or use SoldSolo. Some comes from agencies you deal with, from property
                portals (for example enquiries about your listing) and from property data providers (for example price estimates).
            </p>

            <h2>Why we use it</h2>
            <ul>
                <li>To provide SoldSolo: accounts, listings, portal publishing, price estimates, buyer matching, enquiries and payments.</li>
                <li>To keep SoldSolo safe: preventing fraud, spam and misuse, and keeping an audit trail of important changes.</li>
                <li>To contact you about your account, listing or enquiry.</li>
                <li>To send marketing, only if you agreed. Every marketing email has a one-click unsubscribe.</li>
                <li>To improve SoldSolo and meet our legal obligations.</li>
            </ul>

            <h2 id="matching">How matching works</h2>
            <p>
                SoldSolo uses a computer program to match buyers' saved searches with homes for sale. It gives each home a score out of 100 for each
                search, with the reasons ("in your suburb", "within your budget", "has a pool"), and uses it to decide which homes to tell a buyer
                about and in what order, which buyers a seller can send their home to, and the buyer numbers sellers and agencies see.
            </p>
            <ul>
                <li>
                    It uses only what you tell us in your search (suburbs, budget, type of home, rooms, must-haves, words to look for) and what you do
                    on SoldSolo (homes you save, inspect or make offers on).
                </li>
                <li>It never uses your age, gender, background, nationality or any information we buy from others.</li>
                <li>
                    Sellers and agencies only ever see counts, never fewer than three, and never who you are. They can send you a home only if you
                    turn on "Let sellers and agents send me matching homes", and they learn your name and email only if you reply.
                </li>
                <li>
                    Matching decides what we show and send you. It does not decide whether you can buy a home, the price, or anything else about you,
                    and you can change or stop your searches at any time.
                </li>
            </ul>

            <h2 id="automated-decisions">Computer programs that help make decisions</h2>
            <p>
                Since 10 December 2026 the Privacy Act asks us to say when a computer program uses personal information to make, or substantially help
                make, decisions that could significantly affect you. These are the ones SoldSolo uses. None of them decides whether you can buy, sell
                or rent a home, or the price.
            </p>
            <ul>
                <li>
                    <strong>Buyer matching</strong> decides which homes we tell you about and in what order. It's explained above, under "How matching
                    works".
                </li>
                <li>
                    <strong>Lead routing</strong> decides which agent at an agency answers your enquiry first. It uses the listing, the suburb and
                    which agents are working, never anything about you except the home you asked about. The agency can reassign your enquiry at any
                    time.
                </li>
                <li>
                    <strong>Listing checks</strong> use AI to point out missing or risky details in a listing before a person at SoldSolo or the
                    agency approves it. A person always makes the decision.
                </li>
                <li>
                    <strong>The agent copilot</strong> uses AI to draft messages, summaries and suggestions for agents, from the enquiries,
                    inspections and offers you've made with that agency. It never sends anything or decides anything itself: the agent reads it,
                    changes it if needed, and decides.
                </li>
                <li>
                    <strong>Reading an appliance label</strong> on your Property Card: only when you press the button, and only after you have covered
                    the serial number with a black bar on your own device. AI reads the brand and model from that covered picture; the picture is not
                    kept, and AI never sees your serial number.
                </li>
            </ul>
            <p>
                {ai ? `The AI is provided by ${ai.name} and runs ${ai.where}. ` : 'The AI features are switched off at the moment. '}
                Neither SoldSolo nor our AI providers use your information to train AI models. To ask about a decision, or to have a person look at it
                again, contact us at the address below.
            </p>

            <h2>Syncing with your agency's CRM</h2>
            <p>
                If the agency you deal with uses Rex, VaultRE, AgentBox or MRI Eagle, it can have SoldSolo keep your contact details and your
                enquiries, inspections and offers with that agency in step with its CRM. The CRM company acts for the agency, as we do. If you
                unsubscribe in either place, the other is updated within a minute.
            </p>

            <h2 id="private-numbers">Private numbers for private sellers</h2>
            <p>
                If you sell privately, your own mobile number is never shown to buyers. Once you agree to this notice, your listing gets a private
                number. Buyers call and text that number, and we put the calls and texts through to your mobile. To do this we use:
            </p>
            <ul>
                <li>your mobile number, to put calls and texts through to you;</li>
                <li>
                    the buyer’s number, the time and length of each call, and the words of each text, so you can see them in your inbox and reply;
                </li>
                <li>how many minutes and texts your number uses each month, to apply your package’s limit.</li>
            </ul>
            <p>
                Calls are not recorded. When you don’t take a call, our automated assistant answers and writes what the buyer asked in your inbox.
                Buyers don’t see your mobile number, and you see theirs only when they call or text. We stop using the number when your listing closes
                and give it back 30 days later.
            </p>

            <h2>Who we share it with</h2>
            <ul>
                <li>The agency that runs the storefront you use, or that you ask for help.</li>
                <li>Property portals, when a listing is published to them, and partners the agency approves to receive its listings.</li>
                <li>
                    {sre.name}
                    {sre.legalName ? ` (run by ${sre.legalName}${sre.abn ? `, ABN ${sre.abn}` : ''})` : ''}, a separate business; we are its marketing
                    and listing partner. We share the listing details and photos, and the listing agent's public profile, when the agency's or
                    seller's package sends the listing there. Buyers' enquiries made on socialrealestate.ai come back to the agency or seller through
                    SoldSolo. If you press "Keep my card on SRE too" and say yes, your Property Card goes there as well: the home, its rooms and your
                    notes, photos, appliances with prices and serial numbers, and your email, so you can open it with your own sign-in. Receipts and
                    label photos are never sent.
                </li>
                <li>Buyers see listing details sellers choose to publish; sellers never see buyers' details unless the buyer contacts them.</li>
                <li>Service providers who help us run SoldSolo (hosting, email, SMS, payments, bot protection), under contract.</li>
                <li>Authorities, when the law requires it.</li>
            </ul>
            <p>We do not sell personal information.</p>

            <h2>Where it is stored</h2>
            <p>SoldSolo's databases, files and backups are stored in Australia (Sydney).</p>
            <p>To run some parts of SoldSolo, service providers process information on our behalf, and some of them do this overseas:</p>
            <ul>
                {ai && (
                    <li>
                        <strong>AI features</strong> (listing writing, listing checks, translations, the agent copilot, Ask SoldSolo and reading an
                        appliance label): {ai.name}, {ai.where}. Only what the feature needs is sent, such as the listing or the messages it is
                        helping with.
                    </li>
                )}
                {voice.length > 0 && (
                    <li>
                        <strong>Speaking instead of typing</strong> (voice notes and spoken requests by agents and sellers): the short recording is
                        turned into text by {describeServices(voice)}. SoldSolo doesn't keep the recording.
                    </li>
                )}
                <li>
                    <strong>Phone calls and texts</strong> (private numbers, the phone line and text messages) are carried by Twilio, our phone
                    provider, which may process them in the United States.
                </li>
                <li>
                    <strong>Email delivery and bot protection</strong> may process limited information, such as an email address or the device a form
                    is sent from, overseas.
                </li>
            </ul>
            <p>
                {countries.length > 0
                    ? `The overseas providers are most likely to be in ${countries.join(', ')}. `
                    : 'At the moment, the overseas processing above is limited to email delivery, bot protection, and phone calls and texts. '}
                Before we use a provider, we check that it is bound by contract to protect personal information and to use it only to provide its
                service to us. You can ask us for the list of providers at any time.
            </p>

            <h2>Security</h2>
            <p>
                We use encryption in transit and at rest, access controls, two-step login for staff, audit logging and regular security testing. If a
                data breach is likely to cause serious harm, we will tell you and the Office of the Australian Information Commissioner as the law
                requires.
            </p>

            <h2>Your choices and rights</h2>
            <p>
                You can ask to see or correct the personal information we hold about you, or ask us to delete your account. You can stop marketing at
                any time. Contact{' '}
                <a className="text-brand-green underline" href={`mailto:${contact.privacy_email}`}>
                    {contact.privacy_email}
                </a>
                ; we reply within 30 days.
            </p>

            <h2>Complaints</h2>
            <p>
                Contact us first and we will try to resolve it within 30 days. If you are not satisfied, you can complain to the Office of the
                Australian Information Commissioner at oaic.gov.au.
            </p>
        </LegalPage>
    );
}
