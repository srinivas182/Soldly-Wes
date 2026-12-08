import { type FaqItem } from '@/components/soldly/faq';

/** Questions private sellers ask, answer first (SEO and AEO standard, rule 3). */
export const sellerFaqs: FaqItem[] = [
    {
        question: 'Can I sell my home without a real estate agent in Australia?',
        answer: 'Yes. Owners can sell their own home in every state and territory. You still need a contract of sale prepared by a conveyancer or solicitor, and you must follow your state’s disclosure and advertising rules. We guide you through each step.',
    },
    {
        question: 'Will my home appear on realestate.com.au and Domain?',
        answer: 'Yes, with any paid package. Portals only accept listings from licensed agencies, so your listing is published through a licensed partner agency, and enquiries come straight back to you.',
    },
    {
        question: 'What does it cost?',
        answer: 'You pay a fixed package price once, with no commission. You can see your price estimate, how many buyers are looking and start a draft listing for free, and only pay when you are ready to publish.',
    },
    {
        question: 'What if I want help from an agent?',
        answer: 'You can book a local agent for one task, such as a price review, an open home or negotiating offers, at a fixed price shown upfront, or upgrade to full help at any time.',
    },
    {
        question: 'How accurate is the free price estimate?',
        answer: 'It is an automated estimate based on recent sales and property details, shown as a range with a confidence level. It is a guide, not a valuation; when confidence is low we say so and suggest a price review.',
    },
];
