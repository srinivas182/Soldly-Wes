<?php

namespace App\Domain\Academy;

/**
 * The practice scenarios (Sprints 41.3 and 42.3): three per starter course, each with who the AI plays and the
 * situation. Keys of the first six never change (sessions refer to them).
 */
final class SimScenarios
{
    /** @var array<string, array{course: string, label: string, role: string, blurb: string, brief: string}> */
    public const ALL = [
        // Winning the listing appointment
        'appraisal' => ['course' => 'listing-appointment', 'role' => 'vendor', 'label' => 'Listing appraisal', 'blurb' => 'A homeowner is thinking of selling. Find out what they need and win the listing.',
            'brief' => 'You are a homeowner thinking of selling this property. You are meeting the agent for an appraisal. You have not chosen an agent yet. You care about the price, the timing of your next move and whether you can trust the agent.'],
        'commission' => ['course' => 'listing-appointment', 'role' => 'vendor', 'label' => 'Fee objection', 'blurb' => 'The vendor says another agent will do it for less. Show your value.',
            'brief' => 'You are selling this property and like this agent, but another agent has quoted a lower commission. You want to know why you should pay more.'],
        'competing_agents' => ['course' => 'listing-appointment', 'role' => 'vendor', 'label' => 'Three agents, one listing', 'blurb' => 'The vendor is interviewing three agents and one quoted a much higher price.',
            'brief' => 'You are interviewing three agents to sell this property. Another agent told you it would sell for well above the price guide shown here. You are tempted by the higher number and want to know why you should trust this agent\'s lower range.'],
        // Vendor care
        'campaign_update' => ['course' => 'vendor-care', 'role' => 'vendor', 'label' => 'Campaign update call', 'blurb' => 'Week two and the vendor is anxious about feedback. Report honestly and keep their trust.',
            'brief' => 'Your property has had two weekends of open homes. You are anxious, you have heard little from the agent this week, and you want to know what buyers really think.'],
        'price_review' => ['course' => 'vendor-care', 'role' => 'vendor', 'label' => 'Price conversation', 'blurb' => 'Three weeks in, few enquiries. Talk the vendor through the price guide.',
            'brief' => 'Your property has been on the market for three weeks with fewer enquiries than you hoped. You believe it is worth more than buyers are saying and you are reluctant to change the price guide.'],
        'settlement_delay' => ['course' => 'vendor-care', 'role' => 'vendor', 'label' => 'Settlement delay', 'blurb' => 'The buyer\'s bank has delayed settlement and the vendor has a purchase of their own riding on it.',
            'brief' => 'You sold this property and have bought another home settling the same day. You have just heard the buyer\'s bank may delay settlement. You are worried and frustrated and want to know what happens now.'],
        // Negotiation
        'buyer_offer' => ['course' => 'negotiation', 'role' => 'buyer', 'label' => 'Buyer negotiation', 'blurb' => 'A buyer opens low. Negotiate honestly for your vendor.',
            'brief' => 'You are a buyer who likes this property. You want to pay as little as possible and open with an offer about 8% under the price guide. You have finance pre-approval. You will move up if the agent gives good reasons, but not past the top of the guide.'],
        'passed_in' => ['course' => 'negotiation', 'role' => 'buyer', 'label' => 'Passed in at auction', 'blurb' => 'The home passed in and you\'re negotiating with the highest bidder.',
            'brief' => 'You were the highest bidder at the auction of this property, but it passed in below the reserve. You want it, but you think your last bid was already fair. You are negotiating with the agent straight after the auction.'],
        'multiple_offers' => ['course' => 'negotiation', 'role' => 'buyer', 'label' => 'Several offers', 'blurb' => 'A buyer hears there are other offers and pushes for details. Stay fair and honest.',
            'brief' => 'You have made an offer on this property and heard there are other offers. You want the agent to tell you what the other offers are and to accept yours now. You may improve your offer if the process is clear and fair.'],
        // Working with buyers
        'buyer_qualify' => ['course' => 'buyers', 'role' => 'buyer', 'label' => 'Open home follow-up', 'blurb' => 'Call a buyer who came to the open home. Qualify them and find out what they need.',
            'brief' => 'You came to the open home for this property yesterday. You liked parts of it but are not sure. You have not told the agent whether you have finance approval or need to sell first. Share details only if asked well.'],
        'first_home_buyer' => ['course' => 'buyers', 'role' => 'buyer', 'label' => 'Nervous first-home buyer', 'blurb' => 'A first-home buyer is excited but anxious about the process. Guide them without giving legal advice.',
            'brief' => 'You are buying your first home and this property is at the top of your budget. You are nervous about deposits, contracts, cooling-off and whether to bid at auction. You ask lots of questions.'],
        'investor_buyer' => ['course' => 'buyers', 'role' => 'buyer', 'label' => 'Investor buyer', 'blurb' => 'An investor cares about the numbers. Answer well and keep them engaged.',
            'brief' => 'You are an investor considering this property. You care about likely rent, yield, the tenancy situation, upkeep and how long similar homes take to rent. You are unemotional and want specific answers.'],
        // Upselling
        'upsell' => ['course' => 'upselling', 'role' => 'vendor', 'label' => 'Marketing and styling', 'blurb' => 'The vendor isn\'t sure about paying for marketing or styling. Explain the value.',
            'brief' => 'You have listed this property with the agent. You are unsure about paying extra for a marketing package and styling, and you want to keep costs down.'],
        'styling_objection' => ['course' => 'upselling', 'role' => 'vendor', 'label' => 'Styling objection', 'blurb' => 'The vendor thinks their furniture is fine. Recommend styling without offending them.',
            'brief' => 'You are selling this property and you are proud of how you have furnished it. The agent may suggest styling, and you think it is a waste of money. You can be persuaded by good reasons, but you are easily offended.'],
        'premium_listing' => ['course' => 'upselling', 'role' => 'vendor', 'label' => 'Premium portal listing', 'blurb' => 'Should the vendor pay for a premium portal listing? Help them decide on evidence.',
            'brief' => 'You are about to list this property and the agent may recommend paying for a premium listing on the portals. You want to know if it is worth it compared with the standard listing.'],
        // Market conditions
        'market_update' => ['course' => 'market', 'role' => 'vendor', 'label' => '"Should I wait?"', 'blurb' => 'The vendor asks whether to sell now or wait for prices to rise.',
            'brief' => 'You own this property and are thinking about selling in the next year. You have read mixed news about prices and interest rates and want to know if you should wait.'],
        'rate_worried_buyer' => ['course' => 'market', 'role' => 'buyer', 'label' => 'Buyer worried about rates', 'blurb' => 'A buyer is worried interest rates will change. Help them think it through without advising on finance.',
            'brief' => 'You like this property but you are worried about interest rates and whether prices will fall after you buy. You want reassurance and want the agent to tell you what will happen.'],
        'clearance_vendor' => ['course' => 'market', 'role' => 'vendor', 'label' => 'City numbers, local home', 'blurb' => 'The vendor quotes big-city clearance rates. Bring the conversation back to local evidence.',
            'brief' => 'You own this property and have read that auction clearance rates in Sydney and Melbourne are strong, so you want an auction and a high price. You are not sure local numbers matter.'],
        // Interviews and career
        'interview' => ['course' => 'interviews', 'role' => 'principal', 'label' => 'Job interview', 'blurb' => 'A principal interviews you for a sales role. Answer clearly and ask good questions.',
            'brief' => 'You are the principal of a real estate agency interviewing the user for a sales agent role. Ask about how they win listings, handle rejection, work with buyers and what they want from the job. One question at a time. Recent listings like this one are typical of your agency.'],
        'ninety_day_review' => ['course' => 'interviews', 'role' => 'principal', 'label' => '90-day review', 'blurb' => 'Your principal reviews your first 90 days. Talk about results honestly and agree a plan.',
            'brief' => 'You are the user\'s principal doing their 90-day review. Their appraisal numbers are below target. Ask what is working, what is not and what they will change, and push for specific commitments.'],
        'recruit_candidate' => ['course' => 'interviews', 'role' => 'candidate', 'label' => 'Interview a candidate', 'blurb' => 'You\'re the principal. Interview a candidate and find out if they\'d be good with vendors.',
            'brief' => 'You are a candidate applying for a sales agent role at the user\'s agency. You are confident and talk well, but you are vague about results and have not finished your licence or registration yet. Answer the user\'s questions as a real candidate would.'],
    ];

    /** Kinds of people the AI can be, so no two conversations feel the same. */
    public const PEOPLE = [
        'vendor' => ['a downsizing retired couple', 'a separating couple who disagree on price', 'the executor of a parent\'s estate', 'a busy professional who wants it done quickly', 'an owner living interstate', 'a sceptical engineer who wants data', 'a young family upsizing', 'an investor selling a rental'],
        'buyer' => ['a first-home buyer couple', 'an investor', 'a downsizer', 'a busy professional', 'a young family', 'a sceptical engineer who wants data', 'a buyer relocating from interstate', 'a buyer who missed out twice before'],
        'principal' => ['a warm but demanding principal', 'a numbers-focused principal', 'a principal who values culture and teamwork'],
        'candidate' => ['a confident career-changer', 'a nervous graduate', 'an experienced agent from another agency'],
    ];

    public const NAMES = ['Sue', 'Mark', 'Priya', 'Tom', 'Mei', 'Jack', 'Olivia', 'Raj', 'Grace', 'Liam', 'Aisha', 'Ben', 'Chloe', 'Dan', 'Hannah', 'Kai', 'Lucy', 'Nathan', 'Sofia', 'Will'];

    /** @return array{course: string, label: string, role: string, blurb: string, brief: string}|null */
    public static function get(string $key): ?array
    {
        return self::ALL[$key] ?? null;
    }
}
