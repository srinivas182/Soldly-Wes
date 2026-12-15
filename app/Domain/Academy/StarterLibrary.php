<?php

namespace App\Domain\Academy;

/**
 * HQ's Australian starter library (Sprint 42.1, version 2): seven courses of five lessons for Australian agents.
 * Law points stay general and send people to their state's regulator; CHECKED_ON shows when the facts were last
 * checked, so a licensed trainer can review them. Lesson order matters: lessons are upgraded by position so
 * agents keep their progress.
 */
final class StarterLibrary
{
    public const VERSION = 3; // 3: medium and hard questions (Sprint 42.2)

    public const CHECKED_ON = '2026-12-15';

    /** The "First 30 days" learning path, in order. */
    public const FIRST_30_DAYS = ['listing-appointment', 'buyers', 'vendor-care', 'negotiation', 'market', 'upselling', 'interviews'];

    /**
     * @return list<array{key: string, title: string, summary: string, topic: string, level: string, outcomes: list<string>, lessons: list<array{title: string, minutes: int, body: string, quiz: list<array{question: string, options: list<string>, answer: int, explanation: string}>}>}>
     */
    public static function courses(): array
    {
        return [
            [
                'key' => 'listing-appointment',
                'title' => 'Winning the listing appointment',
                'summary' => 'Prepare, run and follow up an Australian appraisal so the vendor chooses you on value, not the lowest fee.',
                'topic' => 'prospecting',
                'level' => 'starter',
                'outcomes' => ['Prepare comparable sales the way your state requires', 'Run the appointment as a conversation', 'Give a price range you can defend', 'Follow up so the vendor decides'],
                'lessons' => [
                    [
                        'title' => 'Prepare before you arrive',
                        'minutes' => 6,
                        'body' => "Most listings are won before you knock. Pull the property's sales history and the last six months of comparable sales nearby from your data provider (Cotality, formerly CoreLogic, or PropTrack), plus what's on realestate.com.au and Domain now at a similar price.\n\nCall ahead with three questions: why they're thinking of selling, when they'd like to be settled, and who else they're talking to.\n\n- Bring a one-page summary of comparable sales, not a thick folder.\n- Know your own recent results in the suburb.\n- Plan two questions about their next move: buying locally, downsizing, or moving interstate.",
                        'quiz' => [
                            ['question' => 'What is the most useful thing to learn on the call before an appraisal?', 'options' => ['Their advertising budget', 'Why they want to sell and by when', 'Which portal they prefer', 'Their mortgage balance'], 'answer' => 1, 'explanation' => 'Their reason and timing shape the whole conversation and your advice.'],
                            ['question' => 'How should you bring comparable sales?', 'options' => ['A thick printed folder', 'Only from memory', 'A short one-page summary', 'Not until they sign'], 'answer' => 2, 'explanation' => 'A short summary is easy to follow and keeps the focus on the vendor.'],
                        ],
                    ],
                    [
                        'title' => 'Your state\'s price rules before you quote',
                        'minutes' => 7,
                        'body' => "Every state expects your price estimate to be honest and backed by evidence, and some set it out in detail.\n\nIn New South Wales, your estimate goes in the agency agreement with evidence, and you can't advertise below it or below the seller's asking price. In Victoria, you must give a Statement of Information with an indicative selling price, the suburb median and three comparable sales. In Queensland, properties going to auction can't be advertised with a price guide.\n\n- Write down your evidence for every estimate.\n- If the market moves, update your estimate in writing before you advertise.\n- Rules change: check your state's fair trading or consumer affairs office before you rely on this.",
                        'quiz' => [
                            ['question' => 'In Victoria, what must you provide when advertising a home for sale?', 'options' => ['A building report', 'A Statement of Information', 'A strata report', 'Nothing extra'], 'answer' => 1, 'explanation' => 'The Statement of Information shows the indicative selling price, suburb median and comparable sales.'],
                            ['question' => 'In New South Wales, can you advertise below your written estimate?', 'options' => ['Yes, to attract buyers', 'Only online', 'No', 'Only for auctions'], 'answer' => 2, 'explanation' => 'NSW underquoting rules don\'t allow advertising below the estimate or the seller\'s asking price.'],
                        ],
                    ],
                    [
                        'title' => 'Run the appointment as a conversation',
                        'minutes' => 7,
                        'body' => "Let the vendor show you the home and talk. Ask what they love about it and what they think buyers will notice first. Listen more than you speak for the first fifteen minutes.\n\nWhen you talk price, start with the evidence and give a range you can support. Say plainly what would move it up or down: presentation, timing, method of sale.\n\nExplain the methods that suit the property and the market: private treaty, auction or expressions of interest.",
                        'quiz' => [
                            ['question' => 'What should come first when you discuss price?', 'options' => ['Your commission', 'The highest number possible', 'The evidence', 'What the neighbours said'], 'answer' => 2, 'explanation' => 'Evidence first makes your range credible and keeps you within the rules.'],
                            ['question' => 'For the first fifteen minutes you should mostly…', 'options' => ['Talk about your awards', 'Listen', 'Discuss the fee', 'Take photos'], 'answer' => 1, 'explanation' => 'Listening shows you what matters to the vendor.'],
                        ],
                    ],
                    [
                        'title' => 'The agency agreement, explained simply',
                        'minutes' => 6,
                        'body' => "Vendors sign more confidently when they understand what they're signing. Walk them through the agreement: the type of authority (exclusive, sole or open), how long it runs, your fee and when it's earned, and the marketing costs.\n\nEach state has its own form and rules, and some give the vendor a short cooling-off period on the agreement itself. Never rush a signature. Offer to leave a copy, and book a time to go through questions.",
                        'quiz' => [
                            ['question' => 'What is the best way to handle the agency agreement?', 'options' => ['Ask them to sign quickly', 'Explain each part and leave a copy if they want', 'Skip the fee section', 'Send it by text only'], 'answer' => 1, 'explanation' => 'Clear explanations build trust and avoid disputes later.'],
                        ],
                    ],
                    [
                        'title' => 'Follow up that gets a decision',
                        'minutes' => 5,
                        'body' => "Send what you promised, when you promised it. Your proposal repeats the vendor's goals in their words, your price range and evidence, the method of sale and why, and the full cost including GST.\n\nCall the next day. Ask: \"What would you need to see to feel confident choosing us?\" Then answer that, and only that.\n\nIf they choose someone else, thank them and ask why. That feedback is worth more than most training.",
                        'quiz' => [
                            ['question' => 'What should the proposal repeat?', 'options' => ['The vendor\'s goals in their words', 'Your awards only', 'Other agents\' weaknesses', 'Nothing but price'], 'answer' => 0, 'explanation' => 'Showing you listened is the strongest reason to choose you.'],
                            ['question' => 'If they choose another agent you should…', 'options' => ['Stop contacting them', 'Ask politely why', 'Criticise the other agent', 'Halve your fee'], 'answer' => 1, 'explanation' => 'Honest feedback improves your next appointment.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'vendor-care',
                'title' => 'Vendor care from listing to settlement',
                'summary' => 'Keep vendors informed and confident through an Australian campaign, from the first open home to settlement day.',
                'topic' => 'selling',
                'level' => 'core',
                'outcomes' => ['Agree reporting and a low-interest plan at the start', 'Report with facts and buyers\' own words', 'Have the price conversation early and fairly', 'Steer the contract to settlement'],
                'lessons' => [
                    [
                        'title' => 'Set expectations on day one',
                        'minutes' => 5,
                        'body' => "Agree how and when you'll report: for example a call every Monday and a written summary after each open home. Agree what you'll both do if interest is low after two weekends.\n\nWrite it down. When the campaign gets hard, a plan you agreed at the start makes the conversation much easier.",
                        'quiz' => [
                            ['question' => 'Why agree a low-interest plan at the start?', 'options' => ['To scare the vendor', 'So later price talks follow an agreed plan', 'It is always legally required', 'To avoid reporting'], 'answer' => 1, 'explanation' => 'An agreed plan turns a hard conversation into a scheduled check-in.'],
                        ],
                    ],
                    [
                        'title' => 'Report with facts, not feelings',
                        'minutes' => 6,
                        'body' => "Every report should include the numbers (portal views, enquiries, inspections, contracts requested, offers) and buyer feedback in buyers' own words, including the hard parts.\n\nCompare this week with last week and with similar homes on realestate.com.au and Domain. Vendors trust agents who tell them what buyers really say.",
                        'quiz' => [
                            ['question' => 'What makes a campaign report trustworthy?', 'options' => ['Only good news', 'Numbers plus buyers\' own words', 'Long descriptions of the open home', 'Your opinion of the market'], 'answer' => 1, 'explanation' => 'Facts and real feedback let the vendor make good decisions.'],
                        ],
                    ],
                    [
                        'title' => 'The price conversation',
                        'minutes' => 7,
                        'body' => "When the market is telling you something, say it early. Lay out the evidence: enquiry levels, feedback on price, and any offers. Offer options: adjust the price guide, improve presentation, or hold and review on a set date.\n\nIf you change the price guide, update your written estimate first where your state requires it, and make sure every advertisement matches. Respect the vendor's decision and record it.",
                        'quiz' => [
                            ['question' => 'When should you raise a price concern?', 'options' => ['After the campaign', 'Early, with evidence', 'Never', 'Only when an offer arrives'], 'answer' => 1, 'explanation' => 'Early, evidence-based conversations give the vendor time and options.'],
                            ['question' => 'Before advertising a new price guide you should…', 'options' => ['Update your written estimate where required', 'Tell buyers only', 'Change nothing', 'Remove the listing'], 'answer' => 0, 'explanation' => 'Advertising has to match your written estimate under underquoting rules.'],
                        ],
                    ],
                    [
                        'title' => 'From offer to exchange',
                        'minutes' => 6,
                        'body' => "Once terms are agreed, move quickly: contracts out the same day, the buyer's conveyancer or solicitor in touch, and the deposit arrangements clear.\n\nExplain the buyer's cooling-off period to the vendor in plain words. It differs by state: for example around five business days in NSW and Queensland and three in Victoria, and none for auction purchases. Check the current rules for your state.",
                        'quiz' => [
                            ['question' => 'Is there usually a cooling-off period when buying at auction?', 'options' => ['Yes, always five days', 'No', 'Only in Victoria', 'Only for investors'], 'answer' => 1, 'explanation' => 'Auction purchases generally have no cooling-off period.'],
                        ],
                    ],
                    [
                        'title' => 'Settlement day and after',
                        'minutes' => 5,
                        'body' => "Keep the vendor updated through finance approval, building and pest, and the final inspection. On settlement day, confirm the keys handover and call to congratulate them.\n\nAfter settlement, ask for a review and stay in touch. Your vendors are your best source of referrals and their next sale.",
                        'quiz' => [
                            ['question' => 'After settlement you should…', 'options' => ['Move on', 'Ask for a review and stay in touch', 'Send invoices only', 'Delete their details'], 'answer' => 1, 'explanation' => 'Happy vendors become referrals and repeat clients.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'negotiation',
                'title' => 'Negotiation fundamentals',
                'summary' => 'Prepare, anchor and trade honestly so you get the best result for your vendor in private sales, auctions and expressions of interest.',
                'topic' => 'negotiation',
                'level' => 'core',
                'outcomes' => ['Know the vendor\'s walk-away points and terms', 'Handle offers and counter-offers honestly', 'Run auction day with confidence', 'Close and move to contracts'],
                'lessons' => [
                    [
                        'title' => 'Know your walk-away points',
                        'minutes' => 6,
                        'body' => "Before any offer, agree with the vendor their ideal price, the lowest they'd accept, and the terms that matter: settlement date, deposit and conditions such as finance or building and pest.\n\nTerms are worth money. A slightly lower, unconditional offer with the vendor's preferred settlement can be the better deal.",
                        'quiz' => [
                            ['question' => 'Why discuss terms as well as price?', 'options' => ['Terms have no value', 'Settlement and conditions can be worth money', 'To delay the sale', 'Buyers prefer it'], 'answer' => 1, 'explanation' => 'A clean contract on the right timing can beat a higher conditional offer.'],
                        ],
                    ],
                    [
                        'title' => 'Handling offers and counter-offers',
                        'minutes' => 7,
                        'body' => "Pass every offer to the vendor promptly and in writing, as your state's rules require. Ask the buyer for their best, and explain why.\n\nWhen you counter, move in smaller and smaller steps. Big jumps tell the other side there's plenty of room left.\n\nNever invent other offers or interest. It breaches consumer law and agent conduct rules, and your reputation is your next listing.",
                        'quiz' => [
                            ['question' => 'Counter-offers should usually move in…', 'options' => ['Bigger steps', 'Smaller steps', 'One big step', 'Random steps'], 'answer' => 1, 'explanation' => 'Smaller steps signal you\'re near the limit.'],
                            ['question' => 'May you invent another offer to push a buyer?', 'options' => ['Yes, it\'s common', 'Only at auctions', 'No, it\'s misleading and can break the law', 'If the vendor agrees'], 'answer' => 2, 'explanation' => 'Misleading buyers breaches Australian Consumer Law and agent conduct rules.'],
                        ],
                    ],
                    [
                        'title' => 'Auction day',
                        'minutes' => 7,
                        'body' => "Agree the reserve with the vendor in writing before the auction, and talk through what happens if it isn't met. Register bidders as your state requires and explain the rules at the start.\n\nIf bidding stalls below reserve, a vendor bid may be allowed in some states but must be announced, and the rules differ. If the property is passed in, the highest bidder usually gets the first chance to negotiate.\n\nCheck your state's auction rules before every auction.",
                        'quiz' => [
                            ['question' => 'When is the reserve agreed?', 'options' => ['After bidding starts', 'Before the auction, in writing', 'Never', 'By the buyer'], 'answer' => 1, 'explanation' => 'The vendor sets the reserve with you in writing before the auction.'],
                        ],
                    ],
                    [
                        'title' => 'Expressions of interest and multiple offers',
                        'minutes' => 6,
                        'body' => "With several interested buyers, set a clear process: a closing date, what a complete offer includes, and how you'll respond. Treat every buyer the same way and keep notes of each conversation.\n\nAfter the closing date, present all offers to the vendor together and compare price, conditions and timing, not price alone.",
                        'quiz' => [
                            ['question' => 'With several buyers, the fairest approach is…', 'options' => ['Tell each a different story', 'A clear process applied the same to all', 'Accept the first offer', 'Ignore conditions'], 'answer' => 1, 'explanation' => 'A clear, equal process protects the vendor and your reputation.'],
                        ],
                    ],
                    [
                        'title' => 'Closing the deal',
                        'minutes' => 5,
                        'body' => "When you're close, summarise what's agreed and what's left. Then ask the question that settles it: \"If the vendor accepts settlement on the 14th, will you sign today at this price?\"\n\nOnce agreed, get contracts out the same day and keep both sides updated until exchange.",
                        'quiz' => [
                            ['question' => 'Near agreement you should…', 'options' => ['Start again', 'Summarise and ask a clear closing question', 'Wait a week', 'Raise the price'], 'answer' => 1, 'explanation' => 'A summary and a clear question move both sides to a decision.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'buyers',
                'title' => 'Working with buyers',
                'summary' => 'Qualify Australian buyers, run better open homes and turn today\'s buyer into tomorrow\'s vendor.',
                'topic' => 'buyers',
                'level' => 'starter',
                'outcomes' => ['Qualify every enquiry in minutes', 'Understand first-home buyers, investors and downsizers', 'Run open homes that convert', 'Keep buyers for life'],
                'lessons' => [
                    [
                        'title' => 'Qualify every enquiry',
                        'minutes' => 5,
                        'body' => "Ask every buyer: are you pre-approved, do you need to sell first, and what must the home have? Record the answers in your CRM the same day.\n\nA qualified buyer list sells homes quickly, and shows vendors you have real buyers, not just names.",
                        'quiz' => [
                            ['question' => 'Which question helps qualify a buyer?', 'options' => ['What\'s your star sign?', 'Do you need to sell first?', 'Do you like the paint?', 'Which agent do you prefer?'], 'answer' => 1, 'explanation' => 'Needing to sell first affects timing and ability to buy.'],
                        ],
                    ],
                    [
                        'title' => 'Australian buyer types',
                        'minutes' => 7,
                        'body' => "First-home buyers often rely on state grants or stamp duty concessions, which differ by state and change often, so point them to their state revenue office. Investors care about rent, yield, the tenancy and depreciation. Downsizers want low maintenance and a simple move.\n\nOverseas buyers usually need Foreign Investment Review Board (FIRB) approval, and there are current limits on foreign persons buying established homes. Always refer them to FIRB or a lawyer rather than advising yourself.",
                        'quiz' => [
                            ['question' => 'Where should first-home buyers check grants and concessions?', 'options' => ['A friend', 'Their state revenue office', 'The portal\'s comments', 'You decide for them'], 'answer' => 1, 'explanation' => 'Grants and concessions differ by state and change; the revenue office is the source.'],
                            ['question' => 'An overseas buyer asks if they can buy. You…', 'options' => ['Say yes', 'Refer them to FIRB or a lawyer', 'Say no', 'Ignore them'], 'answer' => 1, 'explanation' => 'Foreign investment rules are specialist advice; refer them.'],
                        ],
                    ],
                    [
                        'title' => 'Open homes that convert',
                        'minutes' => 5,
                        'body' => "Greet everyone and collect details by QR check-in or kiosk, with clear consent for follow-up. Let people look without hovering. Ask afterwards what they liked and what would stop them buying.\n\nFollow up everyone within 24 hours, and pass honest feedback to the vendor.",
                        'quiz' => [
                            ['question' => 'When should you follow up open home visitors?', 'options' => ['Within 24 hours', 'After a month', 'Only if they call', 'Never'], 'answer' => 0, 'explanation' => 'Quick follow-up catches interest while it\'s fresh.'],
                        ],
                    ],
                    [
                        'title' => 'Contracts, deposits and cooling-off',
                        'minutes' => 6,
                        'body' => "Explain the process early: contract, deposit, finance, building and pest, cooling-off and settlement. Recommend buyers get their conveyancer or solicitor to review the contract before signing.\n\nCooling-off periods differ by state and don't apply at auction, so buyers bidding at auction need finance and inspections done beforehand.",
                        'quiz' => [
                            ['question' => 'Before an auction, a buyer should…', 'options' => ['Wait until after to arrange finance', 'Have finance and inspections done', 'Rely on cooling-off', 'Do nothing'], 'answer' => 1, 'explanation' => 'There\'s generally no cooling-off at auction.'],
                        ],
                    ],
                    [
                        'title' => 'Buyers are future vendors',
                        'minutes' => 4,
                        'body' => "Many buyers own a home they'll sell. Ask about it. Keep in touch after they buy: a settlement gift, a check-in at six months and a yearly market update. These are your future listings.",
                        'quiz' => [
                            ['question' => 'Why keep in touch after they buy?', 'options' => ['It isn\'t useful', 'They\'re future vendors and referrers', 'To sell them insurance', 'Portals require it'], 'answer' => 1, 'explanation' => 'Buyers you look after become sellers and referrers.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'upselling',
                'title' => 'Upselling your services with integrity',
                'summary' => 'Recommend marketing, styling and other services that genuinely help Australian vendors, with clear prices including GST.',
                'topic' => 'upselling',
                'level' => 'core',
                'outcomes' => ['Start every recommendation from the vendor\'s goal', 'Offer clear packages with GST shown', 'Use photos, video and styling honestly', 'Handle "it\'s too expensive"'],
                'lessons' => [
                    [
                        'title' => 'Start with the vendor\'s goal',
                        'minutes' => 5,
                        'body' => "Only recommend what helps the vendor reach their goal. If they want the best price, show how professional photos, a floor plan or styling bring more buyers. If they want a quick sale, show what shortens the campaign.\n\nTie each service to a result: \"Listings with a floor plan get more enquiries\" is clearer than \"You should get a floor plan.\"",
                        'quiz' => [
                            ['question' => 'How should you recommend a service?', 'options' => ['List everything you sell', 'Tie it to the vendor\'s goal and a result', 'Only the cheapest', 'Don\'t mention services'], 'answer' => 1, 'explanation' => 'Linking a service to their goal shows value, not a sales pitch.'],
                        ],
                    ],
                    [
                        'title' => 'Packages and clear pricing',
                        'minutes' => 5,
                        'body' => "Offer two or three packages with a clear price for each, and show whether GST is included. Explain what each one adds, such as premium portal placement, signboard, video or social ads. Let the vendor choose.\n\nNever hide costs. Vendors remember surprises.",
                        'quiz' => [
                            ['question' => 'A good way to offer services is…', 'options' => ['One expensive package', 'Two or three clearly priced packages', 'Costs added later', 'No prices until settlement'], 'answer' => 1, 'explanation' => 'Clear choices let vendors decide with confidence.'],
                        ],
                    ],
                    [
                        'title' => 'Photos, video and styling, honestly',
                        'minutes' => 6,
                        'body' => "Good photos are the first open home. Professional photography, video and styling help buyers picture themselves in the home.\n\nIf images are digitally altered or virtually staged, say so clearly on the image and in the listing. Never hide defects. Regulators and the portals treat misleading images seriously, and some states now require disclosure.",
                        'quiz' => [
                            ['question' => 'If photos are virtually staged you should…', 'options' => ['Keep it quiet', 'Label them clearly', 'Only tell the vendor', 'Remove the floor plan'], 'answer' => 1, 'explanation' => 'Clear labels keep the listing honest and within the rules.'],
                        ],
                    ],
                    [
                        'title' => 'Handling "it\'s too expensive"',
                        'minutes' => 6,
                        'body' => "Ask what they're comparing it with. Then go back to the result: what does one extra buyer at the open home mean for the sale price?\n\nIf it still doesn't fit, offer the smaller package. A vendor who trusts you will come back for more.",
                        'quiz' => [
                            ['question' => 'When a vendor says it\'s too expensive, first…', 'options' => ['Drop the price', 'Ask what they\'re comparing it with', 'Insist', 'Walk away'], 'answer' => 1, 'explanation' => 'Understanding the comparison lets you answer the real concern.'],
                        ],
                    ],
                    [
                        'title' => 'Services after the sale',
                        'minutes' => 4,
                        'body' => "Help doesn't stop at the sale. Introduce trusted conveyancers, removalists, cleaners and finance brokers, and be open about any referral fees as your state's rules require.\n\nUseful introductions bring vendors back to you.",
                        'quiz' => [
                            ['question' => 'If you receive a referral fee for an introduction…', 'options' => ['Hide it', 'Disclose it as your state requires', 'Only tell the provider', 'It doesn\'t matter'], 'answer' => 1, 'explanation' => 'Agents must disclose rebates and referral fees under state rules.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'market',
                'title' => 'Reading market conditions',
                'summary' => 'Use Australian property data to explain the market simply, and adjust your advice as conditions change.',
                'topic' => 'market',
                'level' => 'core',
                'outcomes' => ['Track the numbers that matter for your suburbs', 'Read rates, listings and clearance rates', 'Explain the market in one or two sentences', 'Adjust advice month by month'],
                'lessons' => [
                    [
                        'title' => 'The numbers that matter',
                        'minutes' => 6,
                        'body' => "Track these for your suburbs each month: days on market, number of listings, clearance or sale rate, and the gap between the first price guide and the sale price. Cotality (formerly CoreLogic), PropTrack and the portals all publish them.\n\nRising listings with longer days on market suggest buyers have more choice. Falling listings with shorter days suggest a seller's market.",
                        'quiz' => [
                            ['question' => 'More listings and longer days on market usually mean…', 'options' => ['Buyers have more choice', 'Sellers have the upper hand', 'Nothing', 'Rates fell'], 'answer' => 0, 'explanation' => 'More supply and slower sales shift negotiating power to buyers.'],
                        ],
                    ],
                    [
                        'title' => 'Interest rates and borrowing',
                        'minutes' => 6,
                        'body' => "The Reserve Bank's cash rate and banks' lending rules shape how much buyers can borrow. When rates rise, borrowing power falls and buyers become more price-sensitive; when rates fall, the reverse.\n\nWatch the RBA's decisions and what local brokers tell you about approvals, and pass the practical meaning on to vendors and buyers.",
                        'quiz' => [
                            ['question' => 'When interest rates rise, buyers usually…', 'options' => ['Borrow more', 'Can borrow less and become more price-sensitive', 'Ignore it', 'Buy faster'], 'answer' => 1, 'explanation' => 'Higher rates reduce borrowing power.'],
                        ],
                    ],
                    [
                        'title' => 'Auction clearance rates',
                        'minutes' => 5,
                        'body' => "Weekend clearance rates in Sydney and Melbourne are a quick read on buyer confidence. Higher rates mean more homes sell under the hammer.\n\nUse them with care in smaller markets and regional areas, where most homes sell by private treaty and weekly numbers are small.",
                        'quiz' => [
                            ['question' => 'Where are clearance rates least useful?', 'options' => ['Sydney', 'Melbourne', 'Regional markets with few auctions', 'Nowhere'], 'answer' => 2, 'explanation' => 'Few auctions make weekly rates unreliable.'],
                        ],
                    ],
                    [
                        'title' => 'Explaining the market simply',
                        'minutes' => 5,
                        'body' => "Use one or two numbers and a plain sentence: \"Homes like yours are taking about 35 days to sell, up from 21 in winter, so let's plan for a longer campaign.\"\n\nAvoid jargon and predictions you can't back up.",
                        'quiz' => [
                            ['question' => 'Good market commentary for vendors is…', 'options' => ['Full of jargon', 'Bold predictions', 'One or two local numbers in plain words', 'Copied from the news'], 'answer' => 2, 'explanation' => 'Simple, local evidence is easy to trust and act on.'],
                        ],
                    ],
                    [
                        'title' => 'Adjusting your advice',
                        'minutes' => 5,
                        'body' => "In a slower market, put more weight on presentation and realistic pricing from day one. In a faster market, consider shorter campaigns and clear deadlines for offers.\n\nReview your advice every month as the numbers move, and tell vendors when your view changes.",
                        'quiz' => [
                            ['question' => 'In a slower market you should emphasise…', 'options' => ['Overquoting', 'Presentation and realistic pricing', 'Shorter campaigns only', 'No change'], 'answer' => 1, 'explanation' => 'With more choice, buyers reward presentation and fair pricing.'],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'interviews',
                'title' => 'Interviews and your real estate career',
                'summary' => 'Prepare for Australian agency interviews, understand licensing, and interview new team members well.',
                'topic' => 'interviews',
                'level' => 'starter',
                'outcomes' => ['Know the licence or registration your state needs', 'Answer interview questions clearly', 'Ask the questions that matter', 'Interview new team members well'],
                'lessons' => [
                    [
                        'title' => 'Licences and registration',
                        'minutes' => 6,
                        'body' => "Every state licenses or registers people who sell property, and the steps differ. Many start with units from the Certificate IV in Real Estate Practice and work under a licensed agent, as an assistant agent in NSW, an agent's representative in Victoria or a registered salesperson in Queensland.\n\nCheck your state regulator's current requirements, and keep up with continuing professional development where it applies.",
                        'quiz' => [
                            ['question' => 'Where should you confirm licence requirements?', 'options' => ['A friend', 'Your state regulator', 'A portal', 'Social media'], 'answer' => 1, 'explanation' => 'Each state regulator sets and updates its requirements.'],
                        ],
                    ],
                    [
                        'title' => 'Preparing for an agency interview',
                        'minutes' => 6,
                        'body' => "Research the agency: recent sales, suburbs and how it markets. Prepare short stories that show how you win trust, handle rejection and keep going.\n\nUse a simple structure: the situation, what you did, and the result.",
                        'quiz' => [
                            ['question' => 'A simple way to answer behaviour questions is…', 'options' => ['Situation, what you did, the result', 'A long life story', 'One-word answers', 'Salary first'], 'answer' => 0, 'explanation' => 'The structure keeps answers clear and specific.'],
                        ],
                    ],
                    [
                        'title' => 'Questions to ask the principal',
                        'minutes' => 4,
                        'body' => "Ask how new agents get leads, what training and support there is, how commission and retainers work, and what the top agents do differently. Their answers show whether you'll grow there.",
                        'quiz' => [
                            ['question' => 'Which question best helps you judge an agency?', 'options' => ['What colour are the cars?', 'How do new agents get leads?', 'Is there free coffee?', 'When\'s the Christmas party?'], 'answer' => 1, 'explanation' => 'Lead flow and support decide how fast you build a business.'],
                        ],
                    ],
                    [
                        'title' => 'Your first 90 days',
                        'minutes' => 5,
                        'body' => "Agree clear goals with your principal: calls a week, appraisals a month, open homes run. Build your database from day one and follow up every buyer.\n\nPractise conversations every week. The Academy's AI practice is a safe place to make mistakes before the real thing.",
                        'quiz' => [
                            ['question' => 'In your first 90 days you should…', 'options' => ['Wait for leads', 'Agree clear activity goals and build your database', 'Avoid practice', 'Only post on social media'], 'answer' => 1, 'explanation' => 'Activity and a growing database build a career.'],
                        ],
                    ],
                    [
                        'title' => 'Interviewing a new team member',
                        'minutes' => 5,
                        'body' => 'For principals: ask candidates to role-play a short vendor call and watch how they listen and ask questions. Check references, and confirm they hold the licence or registration your state requires before they start.',
                        'quiz' => [
                            ['question' => 'A useful part of interviewing a sales agent is…', 'options' => ['A short role-play call', 'Reading the CV only', 'Hobbies only', 'Skipping references'], 'answer' => 0, 'explanation' => 'Role-play shows real listening and questioning skills.'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
