import { type LegalInfo, LegalPage } from '@/components/soldly/legal-page';

interface Props {
    legal: LegalInfo;
    contact: { support_email: string };
}

/** Terms for developers and partners (Sprint 13.1). Draft until the lawyer approves it. */
export default function PartnerTerms({ legal, contact }: Props) {
    return (
        <LegalPage title="Partner terms" description="The terms for developers and partners who use SoldSolo's API, widgets and feeds." legal={legal}>
            <p>
                These terms apply when you build on SoldSolo: the API, webhooks, feeds, the website widget or the WordPress plugin. They sit alongside
                SoldSolo's terms of use.
            </p>

            <h2>Access</h2>
            <ul>
                <li>
                    You can use the sandbox straight away. You reach a real agency's information only after that agency approves your app, and only
                    for what it approved.
                </li>
                <li>
                    An agency can switch your app off at any time. SoldSolo can suspend an app that breaks these terms or puts people's information at
                    risk.
                </li>
                <li>Apps that ask for buyers' or contacts' details are reviewed by SoldSolo before agencies can approve them.</li>
            </ul>

            <h2>Using an agency's information</h2>
            <ul>
                <li>
                    You act for the agency that approved you. Use its information only to provide your service to that agency, never for your own
                    marketing or to sell.
                </li>
                <li>
                    Show prices and addresses exactly as SoldSolo gives them. Don't show a sold price or a street address SoldSolo hasn't given you.
                </li>
                <li>
                    Don't send marketing to anyone because of information you got through SoldSolo. Record unsubscribes through the API when you learn
                    of them.
                </li>
                <li>
                    Delete an agency's personal information within 30 days of the agency disconnecting your app, unless the law requires you to keep
                    it.
                </li>
            </ul>

            <h2>Security</h2>
            <ul>
                <li>
                    Keep secrets and tokens private and out of web pages and apps that people can download. Make a new secret straight away if one may
                    have leaked.
                </li>
                <li>
                    Check every webhook's signature. Tell us within 72 hours at {contact.support_email} if you think information from SoldSolo was
                    accessed without permission.
                </li>
                <li>Stay within the rate limits and don't try to reach information you weren't given.</li>
            </ul>

            <h2>Overseas partners</h2>
            <p>
                If you are outside Australia, you handle Australians' information under protections at least as strong as the Australian Privacy
                Principles. Agencies are told where you are before they approve your app.
            </p>

            <h2>Changes and ending</h2>
            <p>
                We'll give at least 30 days' notice of changes that affect you, and at least 12 months before switching off an API version. You can
                stop at any time by deleting your apps.
            </p>
        </LegalPage>
    );
}
