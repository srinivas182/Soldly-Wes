import { type FaqItem } from '@/components/soldly/faq';

/** Questions agencies ask, answer first (SEO and AEO standard, rule 3). Shown on the home and help pages. */
export const agencyFaqs: FaqItem[] = [
    {
        question: 'What is a private-sale service for an agency?',
        answer: "It lets owners who don't want to pay full commission sell with your brand and support. They pay a fixed package fee to your agency, and you can sell them extra help such as hosting open homes or negotiating offers.",
    },
    {
        question: 'Do sellers pay Soldly or my agency?',
        answer: 'Your agency. You set the packages and prices, and sellers pay by card straight into your own Stripe account. Soldly only charges your monthly plan, with no fee per seller.',
    },
    {
        question: 'How do I connect realestate.com.au and Domain?',
        answer: 'After you subscribe, open Portals in your back office, enter your realestate.com.au agency ID and approve Soldly in Domain. It takes about five minutes, and you can publish straight away.',
    },
    {
        question: 'Is there a contract or setup fee?',
        answer: 'No. Every plan starts with a 14-day free trial, has no setup fee and no lock-in contract. You can change plans or cancel at any time. Paying yearly costs the same as 10 months.',
    },
    {
        question: 'Can I move from my current private-sale software?',
        answer: 'Yes. The Switch to Soldly tool imports your sellers, listings and photos, usually within a day, and keeps your listings live on the portals while you move.',
    },
    {
        question: 'Can other websites and portals get our listings?',
        answer: 'Yes. Your listings can go to any portal that accepts the REAXML format, and partners you approve can pull them through the Soldly API or receive every change instantly. You choose who gets what and can switch any partner off.',
    },
];
