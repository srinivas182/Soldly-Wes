import { type FaqItem } from '@/components/soldly/faq';

/** General questions for the help centre, answer first (SEO and AEO standard, rule 3). */
export const accountFaqs: FaqItem[] = [
    {
        question: 'How do I sign in?',
        answer: 'Choose Sign in at the top of any page and use the email address you registered with. You can also turn on two-step login in Settings, so each sign-in needs a code from an authenticator app.',
    },
    {
        question: 'I forgot my password. What do I do?',
        answer: 'Choose Sign in, then "Forgot password". We email you a link that works for 60 minutes. If the email does not arrive, check your junk folder or contact us.',
    },
    {
        question: 'Where is my data stored?',
        answer: 'In Australia. Soldly stores account, listing and enquiry data in Sydney data centres, and only shares it as our privacy policy explains.',
    },
    {
        question: 'How do I close my account?',
        answer: 'Open Settings, then Profile, and choose Delete account. Agencies with an active plan should cancel the plan first. Some records, such as invoices, are kept as the law requires.',
    },
];
