<?php

/*
| Public content that appears both on pages and in structured data (FAQPage, Article), kept
| in one place so the two always match. Answers open with a direct answer (SEO and AEO
| standard, rule 3).
|
| State guides are general information, not legal advice. They stay as drafts (not indexed,
| marked "draft") until Wes has had them reviewed; publish one by adding its state to
| SOLDLY_GUIDES_PUBLISHED (for example "NSW,VIC").
*/

return [

    'faqs' => [

        'agency' => [
            ['question' => 'What is a private-sale service for an agency?', 'answer' => "It lets owners who don't want to pay full commission sell with your brand and support. They pay a fixed package fee to your agency, and you can sell them extra help such as hosting open homes or negotiating offers."],
            ['question' => ('Do sellers pay '.env('SOLDLY_BRAND_NAME', 'Soldly').' or my agency?'), 'answer' => ('Your agency. You set the packages and prices, and sellers pay by card straight into your own Stripe account. '.env('SOLDLY_BRAND_NAME', 'Soldly').' only charges your monthly plan, with no fee per seller.')],
            ['question' => 'How do I connect realestate.com.au and Domain?', 'answer' => ('After you subscribe, open Portals in your back office, enter your realestate.com.au agency ID and approve '.env('SOLDLY_BRAND_NAME', 'Soldly').' in Domain. It takes about five minutes, and you can publish straight away.')],
            ['question' => 'Is there a contract or setup fee?', 'answer' => 'No. Every plan starts with a 14-day free trial, has no setup fee and no lock-in contract. You can change plans or cancel at any time. Paying yearly costs the same as 10 months.'],
            ['question' => 'Can I move from my current private-sale software?', 'answer' => ('Yes. The Switch to '.env('SOLDLY_BRAND_NAME', 'Soldly').' tool imports your sellers, listings and photos, usually within a day, and keeps your listings live on the portals while you move.')],
            ['question' => 'Can other websites and portals get our listings?', 'answer' => ('Yes. Your listings can go to any portal that accepts the REAXML format, and partners you approve can pull them through the '.env('SOLDLY_BRAND_NAME', 'Soldly').' API or receive every change instantly. You choose who gets what and can switch any partner off.')],
        ],

        'account' => [
            ['question' => 'How do I sign in?', 'answer' => 'Choose Sign in at the top of any page. Use your email and password, ask for a sign-in link by email, or continue with Google if you signed up that way. You can also turn on two-step login in Settings.'],
            ['question' => 'I forgot my password. What do I do?', 'answer' => 'Choose Sign in, then "Forgot password", or ask for a sign-in link instead. Password reset links work for 60 minutes and sign-in links for 15 minutes. If the email does not arrive, check your junk folder or contact us.'],
            ['question' => 'Where is my data stored?', 'answer' => ('In Australia. '.env('SOLDLY_BRAND_NAME', 'Soldly').' stores account, listing and enquiry data in Sydney data centres, and only shares it as our privacy policy explains.')],
            ['question' => 'How do I spot and report a scam?', 'answer' => ('Never pay a deposit to bank details sent in a message: call your conveyancer on a number you already know first. '.env('SOLDLY_BRAND_NAME', 'Soldly').' warns you when a message contains bank details or something about a buyer looks unusual. Use "Report" on any listing, message, agent or agency, and our trust team will look at it. See "Staying safe from scams" at the foot of any property page.')],
            ['question' => 'How do I close my account?', 'answer' => 'Open Settings, then Profile, and choose Delete account. Agencies with an active plan should cancel the plan first. Some records, such as invoices, are kept as the law requires.'],
        ],

        'seller' => [
            ['question' => 'Can I sell my home without a real estate agent in Australia?', 'answer' => "Yes. Owners can sell their own home in every state and territory. You still need a contract of sale prepared by a conveyancer or solicitor, and you must follow your state's disclosure rules. We guide you through each step."],
            ['question' => 'Will my home appear on realestate.com.au and Domain?', 'answer' => 'Yes, with any paid package. These portals only accept listings from licensed agencies, so your listing is published through a licensed partner agency, and enquiries come straight back to you.'],
            ['question' => 'What does it cost?', 'answer' => 'You pay a fixed package price once, with no commission. Your price estimate, the number of buyers looking and a draft listing are free, and you only pay when you are ready to publish.'],
            ['question' => 'What if I want help from an agent?', 'answer' => 'You can book a local agent for one task, such as a price review, an open home or negotiating offers, at a fixed price shown upfront, or upgrade to full help at any time.'],
            ['question' => 'How accurate is the free price estimate?', 'answer' => 'It is an automated estimate based on recent sales and property details, shown as a range with a confidence level. It is a guide, not a valuation. When confidence is low we say so and suggest a price review.'],
        ],
    ],

    'guides_published' => array_values(array_filter(explode(',', strtoupper((string) env('SOLDLY_GUIDES_PUBLISHED', ''))))),

    'guides_reviewed' => '9 December 2026',

    'guides' => [
        'NSW' => [
            'name' => 'New South Wales',
            'answer' => 'Yes, you can sell your home privately in New South Wales. Before you advertise, a conveyancer or solicitor must prepare the contract of sale with its prescribed documents. Buyers of residential property usually get a 5 business day cooling-off period, which does not apply at auction.',
            'sections' => [
                ['heading' => 'Before you list', 'body' => 'Have the contract of sale ready before you start marketing. It must include prescribed documents such as a title search and a planning certificate from your council. A conveyancer or solicitor prepares it, usually within a week.'],
                ['heading' => 'Cooling-off period', 'body' => 'For private sales of residential property, the buyer has 5 business days after exchange to change their mind. If they do, they forfeit 0.25% of the price. There is no cooling-off period at auction, and buyers can waive it with a solicitor\'s certificate.'],
                ['heading' => 'Who handles settlement', 'body' => 'A licensed conveyancer or a solicitor can act for you from contract to settlement.'],
            ],
        ],
        'VIC' => [
            'name' => 'Victoria',
            'answer' => 'Yes, you can sell your home privately in Victoria. You must give buyers a vendor statement (Section 32) before they sign the contract. Buyers of residential property usually have 3 clear business days to cool off, which does not apply at auction.',
            'sections' => [
                ['heading' => 'Before you list', 'body' => 'Have a conveyancer or solicitor prepare the contract of sale and the Section 32 vendor statement, which sets out the title, planning, outgoings and other prescribed details. Buyers must receive it before they sign.'],
                ['heading' => 'Cooling-off period', 'body' => 'Buyers of residential property generally have 3 clear business days after signing. If they withdraw, the seller can keep the greater of $100 or 0.2% of the price. There is no cooling-off period at auction.'],
                ['heading' => 'Price guides', 'body' => 'Advertise a price you would genuinely accept. Setting your asking price well below what you would take can mislead buyers.'],
            ],
        ],
        'QLD' => [
            'name' => 'Queensland',
            'answer' => 'Yes, you can sell your home privately in Queensland. Since 1 August 2025 sellers must give buyers a signed seller disclosure statement (Form 2) with the required certificates before the buyer signs. Buyers of residential property usually get a 5 business day cooling-off period, which does not apply at auction.',
            'sections' => [
                ['heading' => 'Before you list', 'body' => 'Prepare the Form 2 seller disclosure statement and its attached searches and certificates, usually with a property solicitor. It must be given to the buyer before they sign the contract.'],
                ['heading' => 'Cooling-off period', 'body' => 'The cooling-off period is 5 business days, starting when the buyer receives the contract signed by both parties. A buyer who withdraws can forfeit up to 0.25% of the price. There is no cooling-off period at auction.'],
                ['heading' => 'Who handles settlement', 'body' => 'In Queensland, conveyancing is usually done by a solicitor. Engage one before you accept an offer.'],
            ],
        ],
        'WA' => [
            'name' => 'Western Australia',
            'answer' => 'Yes, you can sell your home privately in Western Australia. There is no automatic cooling-off period: once the buyer\'s offer and your acceptance are signed, both sides are bound, unless the contract says otherwise. A settlement agent or solicitor usually handles settlement.',
            'sections' => [
                ['heading' => 'The offer and acceptance', 'body' => 'Sales usually start with a signed offer and acceptance form. Any conditions, such as finance or a building inspection, need to be written into it.'],
                ['heading' => 'Cooling-off period', 'body' => 'Western Australia has no statutory cooling-off period. A cooling-off clause only applies if it is written into the contract.'],
                ['heading' => 'Who handles settlement', 'body' => 'A licensed settlement agent or a solicitor can act for you.'],
            ],
        ],
        'SA' => [
            'name' => 'South Australia',
            'answer' => 'Yes, you can sell your home privately in South Australia. You must give the buyer a Form 1 vendor statement. The buyer\'s cooling-off period is 2 clear business days, counted from the later of signing the contract and receiving the Form 1, and it does not apply at auction.',
            'sections' => [
                ['heading' => 'Before you list', 'body' => 'Prepare the Form 1 vendor statement, which discloses matters such as easements, encumbrances and other prescribed details, usually with a conveyancer.'],
                ['heading' => 'Cooling-off period', 'body' => 'The buyer has 2 clear business days. If they withdraw, the seller can keep a small amount of the deposit (up to $100).'],
                ['heading' => 'Who handles settlement', 'body' => 'A registered conveyancer or a solicitor can act for you.'],
            ],
        ],
        'TAS' => [
            'name' => 'Tasmania',
            'answer' => 'Yes, you can sell your home privately in Tasmania. There is no automatic cooling-off period: once the contract is signed, the buyer is bound unless the contract includes one. A conveyancer or solicitor prepares the contract and handles settlement for you.',
            'sections' => [
                ['heading' => 'The contract', 'body' => 'Have a conveyancer or solicitor prepare the contract of sale before you accept an offer, including any conditions such as finance or inspections.'],
                ['heading' => 'Cooling-off period', 'body' => 'Tasmania has no statutory cooling-off period. One only applies if it is written into the contract.'],
            ],
        ],
        'ACT' => [
            'name' => 'Australian Capital Territory',
            'answer' => 'Yes, you can sell your home privately in the ACT. The required documents, including building and pest reports, must be available with the contract before you advertise. Buyers of residential property usually get a 5 business day cooling-off period, which does not apply at auction.',
            'sections' => [
                ['heading' => 'Before you list', 'body' => 'Have a solicitor prepare the contract with the required documents, such as the building and pest inspection reports, before marketing starts. Buyers must be able to see them.'],
                ['heading' => 'Cooling-off period', 'body' => 'Buyers have 5 business days after exchange. A buyer who withdraws forfeits 0.25% of the price. There is no cooling-off period at auction.'],
            ],
        ],
        'NT' => [
            'name' => 'Northern Territory',
            'answer' => 'Yes, you can sell your home privately in the Northern Territory. Buyers of residential property usually have a 4 business day cooling-off period, and a buyer who withdraws generally gets their deposit back in full. It does not apply at auction.',
            'sections' => [
                ['heading' => 'The contract', 'body' => 'Have a conveyancer or solicitor prepare the contract of sale before you accept an offer.'],
                ['heading' => 'Cooling-off period', 'body' => 'Buyers generally have 4 business days after receiving the signed contract, with no penalty if they withdraw. There is no cooling-off period at auction.'],
            ],
        ],
    ],

];
