<?php

namespace App\Domain\Academy;

/**
 * Medium (2) and hard (3) questions for the starter library (Sprint 42.2). Each lesson's original questions are
 * easy (1). Keyed by course key, then lesson position. Each row: question, options, right answer index,
 * explanation, level.
 */
final class StarterQuestions
{
    /** @return array<string, array<int, list<array{0: string, 1: list<string>, 2: int, 3: string, 4: int}>>> */
    public static function all(): array
    {
        return [
            'listing-appointment' => [
                0 => [
                    ['A vendor says they\'re "just testing the market". What\'s the best next question?', ['What would make now the right time to sell?', 'Can you sign today?', 'Do you know your neighbours?', 'What\'s your commission budget?'], 0, 'It uncovers motivation without pressure.', 2],
                    ['Which comparable sale is most useful?', ['A similar home sold nearby in the last few months', 'The highest sale in the state', 'A sale from five years ago', 'A home listed but not sold'], 0, 'Recent, nearby and similar is what buyers and regulators expect.', 2],
                    ['The vendor mentions two other agents are coming. You should…', ['Criticise them', 'Ask what they\'ll be comparing agents on', 'Cut your fee immediately', 'Leave'], 1, 'Knowing their criteria lets you show value on what matters to them.', 3],
                    ['Your research shows the vendor\'s expected price is well above the evidence. Before the visit you…', ['Prepare clear evidence and a range you can support', 'Plan to agree with them to win the listing', 'Avoid the topic', 'Cancel the appointment'], 0, 'Agreeing to an unsupported price risks underquoting problems and a failed campaign.', 3],
                ],
                1 => [
                    ['In Victoria, the indicative selling price on the Statement of Information can be…', ['Any range you like', 'A single price or a range of no more than 10%', 'Left blank', 'Only a minimum'], 1, 'Victorian rules limit the range to 10%.', 2],
                    ['In NSW, what must sit behind your estimated selling price?', ['A gut feeling', 'Reasonable evidence such as comparable sales', 'The vendor\'s wish', 'Last year\'s median'], 1, 'NSW requires a reasonable estimate backed by evidence.', 2],
                    ['A Queensland vendor wants to auction and asks you to advertise "offers over $800k". You…', ['Do it', 'Explain auction listings can\'t show a price guide in Queensland', 'Put it on social media only', 'Say "$800k+" instead'], 1, 'Queensland doesn\'t allow price guides on properties going to auction.', 3],
                    ['Halfway through a NSW campaign the evidence points higher than your estimate. You…', ['Keep advertising the old range', 'Update the estimate in writing before changing advertising', 'Tell buyers privately', 'Do nothing'], 1, 'Advertising must match a current written estimate.', 3],
                ],
                2 => [
                    ['The vendor asks "What\'s it worth?" in the first minute. You…', ['Name a big number', 'Say you\'ll give an evidence-based range after seeing the home and hearing their plans', 'Refuse to answer', 'Ask what they want'], 1, 'It sets expectations and keeps the price conversation on evidence.', 2],
                    ['When is auction usually a good fit?', ['When strong competing buyers are likely', 'When the vendor wants no buyers', 'Always', 'Never in Australia'], 0, 'Auctions work best with competition.', 2],
                    ['The vendor wants the highest price and also needs certainty by a date. Which method might suit?', ['Open listing with no end date', 'Expressions of interest or auction with a clear closing date', 'No marketing', 'A private sale with no deadline'], 1, 'A clear deadline gives certainty while creating competition.', 3],
                    ['The vendor wants to list well above your range. The most professional response is…', ['Agree to keep them happy', 'Show the evidence, explain the risks, and agree a review point', 'Walk out', 'Tell them they\'re wrong'], 1, 'Honest evidence plus a review point protects them and you.', 3],
                ],
                3 => [
                    ['What usually ends an exclusive agency agreement early?', ['It can\'t end', 'Its terms and your state\'s rules decide', 'The buyer', 'A portal'], 1, 'Termination depends on the agreement and state law.', 2],
                    ['Why explain when your fee is earned?', ['It isn\'t important', 'So the vendor knows exactly when they owe it', 'To raise the fee', 'Only if asked twice'], 1, 'Clarity avoids disputes later.', 2],
                    ['A vendor wants to sign two exclusive agreements with different agencies. You explain…', ['It\'s fine', 'They could owe two fees; read both agreements carefully', 'Only one counts', 'It\'s required'], 1, 'Overlapping exclusive agreements can expose the vendor to two commissions.', 3],
                    ['Marketing costs should be…', ['Hidden until settlement', 'Itemised with GST shown, and agreed in writing', 'Paid by the buyer', 'Estimated verbally'], 1, 'Written, itemised costs meet the rules and build trust.', 3],
                ],
                4 => [
                    ['The best time to follow up after an appraisal is…', ['Within a day, at the time you promised', 'Next month', 'Only if they call', 'Never'], 0, 'Doing what you said, when you said it, builds trust.', 2],
                    ['A strong follow-up proposal includes…', ['Only your fee', 'Their goals, price evidence, method and full cost', 'A generic brochure', 'Other agents\' fees'], 1, 'It shows you listened and makes deciding easy.', 2],
                    ['The vendor goes quiet after your proposal. A good next step is…', ['Several calls a day', 'One helpful contact with something new, like a fresh comparable sale', 'Give up', 'Lower your fee in an email'], 1, 'Useful contact keeps you front of mind without pressure.', 3],
                    ['You lost the listing. What helps most for next time?', ['Asking why and noting it', 'Blaming price', 'Removing them from your database', 'Complaining to the agency'], 0, 'Real reasons improve your next presentation.', 3],
                ],
            ],
            'vendor-care' => [
                0 => [
                    ['Which reporting plan is clearest?', ['"I\'ll call when there\'s news"', 'A call every Monday plus a summary after each open home', 'Monthly email', 'No plan'], 1, 'A fixed rhythm gives vendors certainty.', 2],
                    ['Why write the low-interest plan down?', ['To blame the vendor later', 'So both of you remember what you agreed', 'It\'s decoration', 'Portals require it'], 1, 'A shared written plan makes later conversations easier.', 2],
                    ['A vendor wants daily updates. You…', ['Refuse', 'Agree a short daily message and a weekly full report', 'Ignore it', 'Charge extra immediately'], 1, 'Meeting the need simply keeps trust.', 3],
                ],
                1 => [
                    ['Buyer feedback should be reported…', ['In buyers\' own words, including negatives', 'Only the positives', 'Summarised as "good"', 'Never'], 0, 'Honest feedback helps the vendor decide.', 2],
                    ['Portal views are high but enquiries are low. That often suggests…', ['Price or presentation is off', 'Everything is fine', 'The portal is broken', 'Buyers are on holiday'], 0, 'People look but don\'t act, often because of price or presentation.', 3],
                    ['Which comparison is most useful in a report?', ['Similar homes currently for sale nearby', 'National averages', 'Last decade\'s sales', 'Other suburbs\' clearance rates'], 0, 'Buyers compare with what\'s for sale now.', 3],
                ],
                2 => [
                    ['Which options can you offer when interest is low?', ['Price guide, presentation or a review date', 'Only a price cut', 'Do nothing', 'Withdraw immediately'], 0, 'Choices let the vendor decide with you.', 2],
                    ['The vendor refuses to change the price. You…', ['Argue', 'Record the decision and agree a review date', 'Stop marketing', 'Tell buyers to wait'], 1, 'Respect the decision and keep a plan.', 3],
                    ['Advertising a lower price guide without updating your written estimate may…', ['Breach underquoting rules', 'Be fine', 'Be required', 'Only matter at auction'], 0, 'Advertising must match your current written estimate where required.', 3],
                ],
                3 => [
                    ['In Victoria, the buyer\'s cooling-off period on a private sale is usually…', ['Three business days', 'Ten days', 'None', 'One month'], 0, 'Victoria generally allows three business days.', 2],
                    ['Who should review the contract for the buyer?', ['Their conveyancer or solicitor', 'You', 'The vendor', 'Nobody'], 0, 'Agents shouldn\'t give legal advice.', 2],
                    ['A buyer wants to waive cooling-off in NSW. What usually applies?', ['They can\'t', 'A certificate from their solicitor or conveyancer is needed', 'A text message', 'The vendor signs for them'], 1, 'Waiving cooling-off usually needs a legal certificate; check the current rules.', 3],
                ],
                4 => [
                    ['What usually happens shortly before settlement?', ['The buyer\'s final inspection', 'A new auction', 'The listing goes live', 'Nothing'], 0, 'The final inspection checks the home\'s condition.', 2],
                    ['The best source of your next listing is often…', ['Past happy vendors and their referrals', 'Random flyers', 'Portals only', 'Luck'], 0, 'Referrals from happy clients convert best.', 2],
                    ['Settlement is delayed by the buyer\'s bank. You…', ['Tell the vendor straight away, with what happens next', 'Wait and hope', 'Blame the vendor', 'Cancel the contract'], 0, 'Early, clear updates protect trust.', 3],
                ],
            ],
            'negotiation' => [
                0 => [
                    ['Which condition usually makes an offer weaker for the vendor?', ['Subject to the buyer selling their home', 'Unconditional', 'Big deposit', 'Flexible settlement'], 0, 'Subject-to-sale adds uncertainty and time.', 2],
                    ['Before negotiating you need the vendor\'s…', ['Ideal price, lowest acceptable and key terms', 'Bank password', 'Favourite colour', 'Tax return'], 0, 'Knowing limits and terms lets you negotiate well.', 2],
                    ['Offer A: $905k subject to finance, 60-day settlement. Offer B: $895k unconditional, 30 days, which the vendor needs. Which is likely better?', ['A, it\'s higher', 'B, certainty and timing fit the vendor', 'Neither', 'Always the first received'], 1, 'Certainty and the right timing can be worth more than $10k.', 3],
                ],
                1 => [
                    ['How should offers be passed to the vendor?', ['Promptly and in writing', 'Only the best one', 'When convenient', 'Verbally only'], 0, 'State rules require prompt, accurate presentation.', 2],
                    ['A buyer asks what the vendor will accept. You…', ['Tell them the lowest figure', 'Say you work for the vendor and ask for their best offer', 'Guess', 'Refuse to talk'], 1, 'You act for the vendor; never disclose their bottom line without instructions.', 3],
                    ['A buyer says "That\'s my final offer". A professional response is…', ['Accept for the vendor', 'Thank them, present it, and explore terms that might add value', 'Laugh', 'Tell them there\'s a higher offer when there isn\'t'], 1, 'Terms can bridge gaps honestly.', 3],
                ],
                2 => [
                    ['If a property is passed in at auction, who usually negotiates first?', ['The highest bidder', 'Anyone', 'The vendor\'s friend', 'The agent'], 0, 'The highest bidder usually gets the first chance.', 2],
                    ['A vendor bid at auction…', ['Is always banned', 'May be allowed in some states but must be announced', 'Can be secret', 'Is made by any bidder'], 1, 'Rules differ by state; vendor bids must be disclosed.', 3],
                    ['Before an auction you must agree with the vendor…', ['The reserve, in writing', 'The buyer\'s name', 'Nothing', 'The weather plan only'], 0, 'The reserve is set in writing before the auction.', 3],
                ],
                3 => [
                    ['An expressions of interest campaign needs…', ['A clear closing date and process', 'No deadline', 'Secret rules for some buyers', 'A price guide only'], 0, 'Clear, equal rules keep it fair.', 2],
                    ['After the closing date, offers should be compared on…', ['Price only', 'Price, conditions and timing', 'Who called first', 'The buyer\'s car'], 1, 'Terms can change which offer is best.', 2],
                    ['One buyer asks to see other buyers\' offers. You…', ['Show them', 'Explain you can\'t share other buyers\' details', 'Read them out', 'Email them all'], 1, 'Other buyers\' details are private.', 3],
                ],
                4 => [
                    ['What is a good closing question?', ['"So, what do you think?"', '"If the vendor accepts settlement on the 14th, will you sign today at this price?"', '"Any thoughts?"', '"Call me next week"'], 1, 'Specific questions get specific decisions.', 2],
                    ['Once agreed, what happens next?', ['Contracts out the same day', 'Wait a week', 'Start a new campaign', 'Nothing'], 0, 'Speed protects the deal.', 2],
                    ['The buyer agrees verbally but delays signing. You…', ['Keep marketing and keep other buyers warm until exchange', 'Stop all marketing', 'Ignore other buyers', 'Accept a lower offer'], 0, 'A verbal agreement isn\'t a contract.', 3],
                ],
            ],
            'buyers' => [
                0 => [
                    ['Why record buyer answers the same day?', ['So you can match them to listings quickly', 'For fun', 'It\'s required by portals', 'To sell their details'], 0, 'Fresh, accurate notes lead to faster matches.', 2],
                    ['A buyer isn\'t pre-approved yet. A helpful step is…', ['Ignore them', 'Suggest they speak to a broker or lender early', 'Tell them to bid anyway', 'Promise finance'], 1, 'Pre-approval makes them a stronger buyer.', 2],
                    ['A buyer must sell first and wants your listing. What\'s the risk for your vendor?', ['None', 'A subject-to-sale offer can delay or fall over', 'They\'ll pay more', 'Settlement is faster'], 1, 'Their sale adds uncertainty.', 3],
                ],
                1 => [
                    ['What matters most to many investors?', ['Rent and yield', 'Paint colour', 'School zones only', 'Furniture'], 0, 'Investors focus on return.', 2],
                    ['A first-home buyer asks if they qualify for a grant. You…', ['Confirm it', 'Point them to their state revenue office', 'Guess', 'Say grants ended'], 1, 'Eligibility depends on current state rules.', 2],
                    ['A downsizer worries about moving twice. A helpful idea is…', ['Push them to buy first', 'Discuss settlement timing that lines up both moves', 'Tell them to rent forever', 'Ignore it'], 1, 'Lining up settlements reduces stress.', 3],
                ],
                2 => [
                    ['Open home check-in should include…', ['Clear consent for follow-up', 'Their bank details', 'Their date of birth', 'Nothing'], 0, 'Consent keeps follow-up lawful.', 2],
                    ['A buyer says "too small". A good follow-up is…', ['Ignore them', 'Ask what size and features they need, then send matches', 'Argue', 'Delete their details'], 1, 'Their feedback is a brief for your next match.', 3],
                    ['Two families arrive at once and one asks detailed questions. You…', ['Ignore the others', 'Answer briefly and offer a call later', 'End the open home', 'Give out the vendor\'s number'], 1, 'Everyone gets attention and a follow-up.', 3],
                ],
                3 => [
                    ['Why should buyers at auction have finance ready?', ['There\'s usually no cooling-off', 'It\'s optional', 'Banks require auctions', 'It lowers the price'], 0, 'An auction contract is usually unconditional.', 2],
                    ['Who should explain contract terms to a buyer?', ['Their conveyancer or solicitor', 'The agent', 'The vendor', 'A friend'], 0, 'It\'s legal advice.', 2],
                    ['A buyer asks you to hold the property without an offer. You…', ['Agree', 'Explain you act for the vendor and need a written offer', 'Remove the listing', 'Tell other buyers it\'s sold'], 1, 'You act for the vendor, not the buyer.', 3],
                ],
                4 => [
                    ['When is a buyer most likely to become your vendor?', ['Years later, if you stayed in touch', 'Never', 'The day they buy', 'Only if they complain'], 0, 'Staying in touch turns buyers into future listings.', 2],
                    ['A thoughtful six-month check-in might include…', ['A local market update', 'A hard sell', 'An invoice', 'Nothing'], 0, 'Useful information keeps the relationship warm.', 2],
                    ['A buyer you helped refers a friend. You…', ['Thank them and look after the friend well', 'Ignore it', 'Ask for money', 'Pass it to another agent'], 0, 'Recognising referrals brings more.', 3],
                ],
            ],
            'upselling' => [
                0 => [
                    ['A vendor wants a quick sale. Which service fits best?', ['Services that shorten the campaign, like strong launch marketing', 'Expensive extras they don\'t need', 'Nothing at all', 'A longer campaign'], 0, 'Match services to the goal.', 2],
                    ['"Listings with a floor plan get more enquiries" is better than "You should get a floor plan" because…', ['It ties the service to a result', 'It\'s longer', 'It sounds technical', 'It\'s cheaper'], 0, 'Results persuade more than instructions.', 2],
                    ['The vendor has a tight budget. You…', ['Push the top package', 'Recommend the one or two services with the biggest effect', 'Recommend nothing', 'Cut your fee'], 1, 'Prioritise what moves the result most.', 3],
                ],
                1 => [
                    ['Prices quoted to vendors should…', ['Show whether GST is included', 'Hide GST', 'Change at settlement', 'Be verbal only'], 0, 'Clear GST avoids surprises.', 2],
                    ['How many packages is usually easiest to choose from?', ['Two or three', 'Ten', 'One', 'None'], 0, 'A few clear options help people decide.', 2],
                    ['A vendor picks the smallest package. You…', ['Respect it and deliver it well', 'Refuse', 'Add extras without asking', 'Complain'], 0, 'Great service on any package builds trust.', 3],
                ],
                2 => [
                    ['Virtually staged photos should be…', ['Clearly labelled', 'Unlabelled', 'Only on Domain', 'Deleted after sale'], 0, 'Labels keep advertising honest.', 2],
                    ['Using editing to hide a crack in the wall is…', ['Fine', 'Misleading and risky', 'Normal', 'Required'], 1, 'Hiding defects misleads buyers.', 2],
                    ['A vendor asks you to remove the neighbour\'s run-down shed from a photo. You…', ['Do it', 'Explain it could mislead buyers about the outlook', 'Add a garden instead', 'Crop the whole photo away silently'], 1, 'Changing surroundings can mislead.', 3],
                ],
                3 => [
                    ['When a vendor says it\'s too expensive, the best first step is…', ['Understand what they\'re comparing with', 'Drop your price', 'Insist', 'End the call'], 0, 'You can\'t answer a concern you don\'t understand.', 2],
                    ['A good way to show value is…', ['Link the cost to a likely result', 'List features only', 'Talk about yourself', 'Compare with other agents\' faults'], 0, 'People pay for results.', 2],
                    ['They still say no. You…', ['Offer a smaller option and keep the relationship', 'Argue', 'Walk away', 'Threaten'], 0, 'Trust brings them back later.', 3],
                ],
                4 => [
                    ['Introductions after the sale are useful when…', ['They genuinely help the client', 'They pay you the most', 'Never', 'Only if hidden'], 0, 'Client benefit comes first.', 2],
                    ['If you receive a referral fee, you must…', ['Disclose it as your state requires', 'Hide it', 'Split it with the buyer', 'Refuse all help'], 0, 'Disclosure rules apply to rebates and referral fees.', 2],
                    ['A provider you referred does poor work. You…', ['Stop referring them and help the client fix it', 'Keep referring them', 'Ignore it', 'Blame the client'], 0, 'Your name is on every referral.', 3],
                ],
            ],
            'market' => [
                0 => [
                    ['Days on market falling while listings fall usually means…', ['A sellers\' market', 'A buyers\' market', 'No change', 'Rates rose'], 0, 'Less supply and faster sales favour sellers.', 2],
                    ['Where can you find suburb data?', ['Cotality, PropTrack and the portals', 'Only newspapers', 'Social media comments', 'Nowhere'], 0, 'These publish local data regularly.', 2],
                    ['The gap between first price guide and sale price is widening. That suggests…', ['Pricing has been too high for the market', 'Buyers are paying more', 'Nothing', 'Fewer listings'], 0, 'Homes are selling below where they started.', 3],
                ],
                1 => [
                    ['Who sets the cash rate in Australia?', ['The Reserve Bank of Australia', 'The portals', 'Each bank alone', 'The ATO'], 0, 'The RBA board sets the cash rate.', 2],
                    ['Rates fall and borrowing power rises. Buyers often…', ['Have more to spend and compete harder', 'Stop buying', 'Need less finance', 'Ignore it'], 0, 'More borrowing power can lift demand.', 2],
                    ['A broker tells you approvals are taking longer. You should…', ['Allow more time for finance in contracts', 'Ignore it', 'Shorten settlements', 'Remove finance clauses'], 0, 'Realistic timelines prevent failed contracts.', 3],
                ],
                2 => [
                    ['A high clearance rate means…', ['A large share of auctions are selling', 'Fewer homes listed', 'Prices fell', 'Rates rose'], 0, 'It measures how many auctions sold.', 2],
                    ['Clearance rates are most reliable in…', ['Big auction markets like Sydney and Melbourne', 'Small towns with two auctions a month', 'Rural acreage', 'All areas equally'], 0, 'More auctions mean steadier numbers.', 2],
                    ['A vendor in a small regional town cites Sydney\'s clearance rate. You…', ['Explain it doesn\'t reflect their local market and show local data', 'Agree', 'Ignore it', 'Recommend auction anyway'], 0, 'Local evidence matters more.', 3],
                ],
                3 => [
                    ['A good market update uses…', ['One or two local numbers in plain words', 'Ten charts', 'Predictions', 'Jargon'], 0, 'Simple, local and clear.', 2],
                    ['A vendor asks "Will prices go up next year?" You…', ['Promise they will', 'Share what the data shows now and what to watch, without promises', 'Say prices will crash', 'Refuse to talk'], 1, 'Predictions you can\'t back up damage trust.', 3],
                    ['Which statement is best for a buyer?', ['"Similar homes here sold in about 30 days lately, so good ones move quickly."', '"The market is crazy."', '"Buy now or never."', '"Prices always rise."'], 0, 'Specific and honest helps them act.', 3],
                ],
                4 => [
                    ['In a fast market you might suggest…', ['Shorter campaigns and clear offer deadlines', 'Longer campaigns', 'No marketing', 'Higher fees'], 0, 'Speed and deadlines suit strong demand.', 2],
                    ['How often should you review your market advice?', ['Monthly, as numbers move', 'Every five years', 'Never', 'Only when asked'], 0, 'Markets change; advice should too.', 2],
                    ['Your view on the market changed since the appraisal. You…', ['Tell the vendor promptly, with the evidence', 'Keep it to yourself', 'Wait until settlement', 'Change the advertising quietly'], 0, 'Honest updates protect the vendor\'s decisions.', 3],
                ],
            ],
            'interviews' => [
                0 => [
                    ['The Certificate IV in Real Estate Practice is…', ['A common starting qualification for agents', 'A building licence', 'A finance degree', 'Not used in Australia'], 0, 'Many states use units from it for entry.', 2],
                    ['In NSW, a new salesperson usually starts as…', ['An assistant agent', 'A licensee in charge', 'A conveyancer', 'A valuer'], 0, 'Assistant agents work under a licensed agent.', 2],
                    ['You move from Queensland to Victoria. You…', ['Check what Victoria requires before selling', 'Keep working on your QLD registration', 'Need nothing', 'Only update your email'], 0, 'Each state sets its own requirements.', 3],
                ],
                1 => [
                    ['"Tell me about a time you were rejected." A strong answer…', ['Uses a real example and what you learned', 'Says it never happened', 'Blames others', 'Is one word'], 0, 'Real stories show resilience.', 2],
                    ['Researching the agency before the interview shows…', ['Genuine interest and preparation', 'Nothing', 'Desperation', 'Overconfidence'], 0, 'Preparation stands out.', 2],
                    ['You\'re asked about a weakness. The best answer…', ['Names a real one and how you\'re improving it', 'Says you have none', 'Lists ten', 'Changes the subject'], 0, 'Honesty plus improvement builds trust.', 3],
                ],
                2 => [
                    ['Which question tells you most about support?', ['What training do new agents get in the first 90 days?', 'Where\'s the car park?', 'How big is the office?', 'Who owns the building?'], 0, 'Support decides how fast you grow.', 2],
                    ['Asking how the top agents work helps you…', ['Understand what success looks like there', 'Copy their clients', 'Get their phone numbers', 'Nothing'], 0, 'It shows the culture and expectations.', 2],
                    ['The principal can\'t explain how commission works. That is…', ['A warning sign to clarify in writing', 'Normal', 'Good', 'Irrelevant'], 0, 'Pay terms must be clear before you start.', 3],
                ],
                3 => [
                    ['A good first-90-days goal is…', ['A set number of calls and appraisals each week', 'Waiting for leads', 'Only social posts', 'No goals'], 0, 'Activity goals build momentum.', 2],
                    ['Why practise conversations before real ones?', ['Mistakes cost nothing in practice', 'It\'s required', 'It replaces real work', 'It doesn\'t help'], 0, 'Practice builds confidence safely.', 2],
                    ['After three months your appraisals are low. You…', ['Review activity with your principal and adjust', 'Quit', 'Hide it', 'Blame the market only'], 0, 'Honest reviews fix the plan.', 3],
                ],
                4 => [
                    ['Before a new agent starts, a principal must confirm…', ['They hold the licence or registration your state requires', 'Their favourite food', 'Their car model', 'Nothing'], 0, 'Unlicensed selling breaches the law.', 2],
                    ['A role-play in an interview shows…', ['How the candidate listens and asks questions', 'Their typing speed', 'Nothing useful', 'Their CV'], 0, 'You see real skills, not claims.', 2],
                    ['A strong candidate has a poor reference about honesty. You…', ['Take it seriously and look into it before hiring', 'Ignore it', 'Hire immediately', 'Ask the candidate to write their own'], 0, 'Honesty is non-negotiable in real estate.', 3],
                ],
            ],
        ];
    }
}
