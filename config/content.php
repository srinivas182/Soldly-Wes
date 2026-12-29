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

        // Sprint 65.1 (owner wording, 28 Dec 2026). Prices, the trial and the referral rate are filled in from Admin by
        // App\Domain\Marketing\Showcase\AgencyFaqs, so they always match the price list.
        'agency' => [
            // Sprint 69.4 (owner, 29 Dec 2026): private selling is run by the platform, so agencies never compete with it.
            ['question' => ('Does my agency sell private-sale packages?'), 'answer' => ('No. Private selling is run by '.env('SOLDLY_BRAND_NAME', 'Soldly').' directly, so we never compete with you. Home owners who sell privately and want an expert are matched with verified agencies nearby, and the first agency to accept and pay a small lead fee gets the seller to itself. If the seller can’t be reached, the fee is credited.')],
            ['question' => ('How do seller leads work?'), 'answer' => ('When a home owner near your offices asks for an agent\'s help, you see the suburb, the type of home and the timing. Accept the request and you\'re connected, with their details in your pipeline. Only verified agencies are offered requests.')],
            ['question' => ('Can I use '.env('SOLDLY_BRAND_NAME', 'Soldly').' to start my own agency?'), 'answer' => ('Yes. You get a website, CRM, listing tools and portal publishing in one place. You\'ll need the right real estate licence for your state or territory, and your own portal accounts.')],
            ['question' => ('I work on my own. Is there a plan for me?'), 'answer' => ('Yes. If your licence lets you trade in your own name, a solo plan gives you your own website, contacts and listings for one person, from :solo_from a month before GST. Move up to an agency plan any time and keep everything.')],
            ['question' => ('How soon can my website be live?'), 'answer' => ('Within 3 days of us receiving your details. Choose from 10 designs, and your agent sites and listing pages will follow the same look.')],
            ['question' => ('Can I use my own domain name?'), 'answer' => ('Yes, on the Pro and Network plans, and on Solo Pro and Solo Max. Other plans use a '.env('SOLDLY_BRAND_NAME', 'Soldly').' web address.')],
            ['question' => ('Can I move from my current software?'), 'answer' => ('Yes, and it\'s free. We\'ll bring your data across from Mantis, Rex, VaultRE, AgentBox, MRI Eagle or a spreadsheet, usually within a day. We\'ll help you plan the change so your portal listings stay live.')],
            ['question' => ('How do I connect realestate.com.au and Domain?'), 'answer' => ('Open Portals in your back office, enter your realestate.com.au agency ID and approve '.env('SOLDLY_BRAND_NAME', 'Soldly').' in Domain. The steps take about five minutes. Your usual portal fees still apply.')],
            ['question' => ('Can I send listings to other websites and portals?'), 'answer' => ('Yes. '.env('SOLDLY_BRAND_NAME', 'Soldly').' works with any portal that accepts REAXML, a common Australian listing format. You choose which partners receive your listings and can switch them off at any time.')],
            ['question' => ('Will Ask '.env('SOLDLY_BRAND_NAME', 'Soldly').' do anything without my approval?'), 'answer' => ('In your back office, no. It shows you every change first, so you have the final say. On your website, it can answer buyers\' questions and book appraisals for you, and every chat and booking lands in your inbox.')],
            ['question' => ('Who owns my data?'), 'answer' => ('You do. Your contacts, listings and sales records belong to your agency. '.env('SOLDLY_BRAND_NAME', 'Soldly').' stores and uses them only to run the service for you, and sends your listings only to the portals and partners you choose.')],
            ['question' => ('How much does '.env('SOLDLY_BRAND_NAME', 'Soldly').' cost?'), 'answer' => ('Plans start at :agent_from per agent a month, plus a :agency_fee monthly agency fee. Agents working on their own can choose a solo plan from :solo_from a month. Prices exclude GST.')],
            ['question' => ('Is there a contract or setup fee?'), 'answer' => ('No. There\'s no setup fee or lock-in contract, and every plan starts with a :trial_days-day free trial. Pay monthly, or pay yearly and get 12 months for the price of 10.')],
            ['question' => ('Can I publish to the portals during my free trial?'), 'answer' => ('Yes. Connect your own realestate.com.au and Domain accounts and publish as you would on a paid plan. Your usual portal fees apply.')],
            ['question' => ('What happens if I cancel?'), 'answer' => ('Your plan stays active until the end of the month or year you have paid for, and you are not charged again. Time already paid for is not refunded, apart from your rights under the Australian Consumer Law.')],
            ['question' => ('Can I earn by referring other agencies?'), 'answer' => ('Yes. You\'ll earn :referral_rate% of every monthly fee for as long as the agency you refer remains a paying customer. Your link is on your Refer and earn page.')],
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
