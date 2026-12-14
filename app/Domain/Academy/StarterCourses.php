<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * HQ's starter syllabus (Sprint 41.1): one short course per topic the owner asked for, so the Academy is
 * useful on day one. HQ edits, adds videos to, or unpublishes them like any other course. Installed once.
 */
class StarterCourses
{
    /** Installs the starter courses when HQ has none yet. Returns how many were added. */
    public function install(): int
    {
        if (Course::query()->whereNull('agency_id')->exists()) {
            return 0;
        }

        return DB::transaction(function (): int {
            foreach (self::courses() as $i => $course) {
                $model = Course::query()->create([
                    'agency_id' => null,
                    'title' => $course['title'],
                    'slug' => Str::slug($course['title']),
                    'summary' => $course['summary'],
                    'topic' => $course['topic'],
                    'level' => $course['level'],
                    'status' => 'published',
                    'position' => $i,
                ]);
                foreach ($course['lessons'] as $l => $lesson) {
                    $row = $model->lessons()->create(['title' => $lesson['title'], 'body' => $lesson['body'], 'minutes' => $lesson['minutes'], 'position' => $l]);
                    foreach ($lesson['quiz'] as $q => $question) {
                        $row->questions()->create([...$question, 'position' => $q]);
                    }
                }
            }

            return count(self::courses());
        });
    }

    /**
     * @return list<array{title: string, summary: string, topic: string, level: string, lessons: list<array{title: string, minutes: int, body: string, quiz: list<array{question: string, options: list<string>, answer: int, explanation: string}>}>}>
     */
    public static function courses(): array
    {
        return [
            [
                'title' => 'Winning the listing appointment',
                'summary' => 'Prepare, run and follow up an appraisal so the vendor chooses you on value, not on the lowest fee.',
                'topic' => 'prospecting',
                'level' => 'starter',
                'lessons' => [
                    [
                        'title' => 'Prepare before you arrive',
                        'minutes' => 6,
                        'body' => "Most listings are won or lost before you knock. Look up the property's sales history, the last six months of comparable sales within a kilometre, and what is on the market now at a similar price.\n\nCall ahead and ask three questions: why they are thinking of selling, when they would like to be settled, and who else they are talking to. Their answers tell you what the appointment is really about.\n\n- Bring a one-page summary of comparable sales, not a thick folder.\n- Know your own recent results in the area.\n- Plan two or three questions you will ask about their next move.",
                        'quiz' => [
                            ['question' => 'What is the most useful thing to learn on the call before an appraisal?', 'options' => ['Their budget for advertising', 'Why they want to sell and by when', 'Which portal they prefer', 'Their mortgage balance'], 'answer' => 1, 'explanation' => 'Their reason and timing shape the whole conversation and your recommendation.'],
                            ['question' => 'How should comparable sales be presented?', 'options' => ['As a thick printed folder', 'Only verbally', 'As a short, clear one-page summary', 'Not at all until they sign'], 'answer' => 2, 'explanation' => 'A short summary is easier to follow and keeps the focus on the vendor.'],
                        ],
                    ],
                    [
                        'title' => 'Run the appointment as a conversation',
                        'minutes' => 7,
                        'body' => "Let the vendor show you the home and talk. Ask what they love about it and what they think a buyer will notice first. Listen more than you speak for the first fifteen minutes.\n\nWhen you discuss price, start with the evidence: the comparable sales and current competition. Give a range you can support, and say plainly what would move it up or down.\n\nClose by agreeing the next step, not by pushing for a signature. A clear next step (a written proposal by tomorrow at 5 pm, for example) builds trust.",
                        'quiz' => [
                            ['question' => 'When discussing price, what should come first?', 'options' => ['Your commission', 'The highest number you can think of', 'The evidence: comparable sales and competition', 'What the neighbours said'], 'answer' => 2, 'explanation' => 'Evidence first makes your range credible and protects you from overquoting.'],
                            ['question' => 'A good way to end the first appointment is to…', 'options' => ['Insist they sign today', 'Agree a clear next step and time', 'Leave without saying anything', 'Discount your fee'], 'answer' => 1, 'explanation' => 'A specific next step keeps momentum without pressure.'],
                        ],
                    ],
                    [
                        'title' => 'Follow up that gets a decision',
                        'minutes' => 5,
                        'body' => "Send what you promised, when you promised it. Your written proposal should repeat the vendor's goals in their words, your price range and the evidence, the method of sale you recommend and why, and the full cost.\n\nCall the next day to walk them through it. Ask: \"What would you need to see to feel confident choosing us?\" Then answer that, and only that.\n\nIf they choose someone else, thank them and ask why. That feedback is worth more than most training.",
                        'quiz' => [
                            ['question' => 'What should a written proposal repeat?', 'options' => ['The vendor\'s goals in their own words', 'Your awards only', 'Other agents\' weaknesses', 'Nothing; keep it to the price'], 'answer' => 0, 'explanation' => 'Showing you listened is the strongest reason to choose you.'],
                            ['question' => 'If the vendor chooses another agent, you should…', 'options' => ['Stop contacting them', 'Ask politely why, and learn from it', 'Criticise the other agent', 'Lower your fee and try again'], 'answer' => 1, 'explanation' => 'Honest feedback improves your next appointment.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Vendor care from listing to settlement',
                'summary' => 'Keep vendors informed and confident through the campaign with clear reporting and honest price conversations.',
                'topic' => 'selling',
                'level' => 'core',
                'lessons' => [
                    [
                        'title' => 'Set expectations on day one',
                        'minutes' => 5,
                        'body' => "Agree how and when you will report: for example, a call every Monday and a written summary after every open home. Agree what you will both do if there is little interest after two weekends.\n\nWrite these down. When the campaign gets hard, a plan you both agreed to at the start makes the conversation much easier.",
                        'quiz' => [
                            ['question' => 'Why agree a plan for low interest at the start?', 'options' => ['To scare the vendor', 'So later price conversations follow an agreed plan', 'It is legally required', 'To avoid reporting'], 'answer' => 1, 'explanation' => 'An agreed plan turns a hard conversation into a scheduled check-in.'],
                        ],
                    ],
                    [
                        'title' => 'Report with facts, not feelings',
                        'minutes' => 6,
                        'body' => "Every report should include the numbers (enquiries, inspections, contracts requested, offers) and buyer feedback in buyers' own words, including the hard parts.\n\nCompare this week with last week and with similar homes on the market. Vendors trust agents who tell them what buyers really say.",
                        'quiz' => [
                            ['question' => 'What makes a campaign report trustworthy?', 'options' => ['Only positive feedback', 'Numbers plus buyer feedback in their words', 'Long descriptions of the open home', 'Your opinion of the market'], 'answer' => 1, 'explanation' => 'Facts and real feedback let the vendor make good decisions.'],
                        ],
                    ],
                    [
                        'title' => 'The price conversation',
                        'minutes' => 7,
                        'body' => "When the market is telling you something, say it early. Lay out the evidence: enquiry levels, feedback on price, and any offers. Offer options rather than one answer: adjust the price guide, improve presentation, or hold and review on a date.\n\nRespect the vendor's decision, and record it. Your job is to give them the clearest picture, not to make the decision for them.",
                        'quiz' => [
                            ['question' => 'The best time to raise a price concern is…', 'options' => ['After the campaign ends', 'Early, with evidence', 'Never; it upsets vendors', 'Only when an offer arrives'], 'answer' => 1, 'explanation' => 'Raising it early, with evidence, gives the vendor time and options.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Negotiation fundamentals',
                'summary' => 'Prepare, anchor and trade so both buyer and vendor feel the deal was fair, while you work for your vendor.',
                'topic' => 'negotiation',
                'level' => 'core',
                'lessons' => [
                    [
                        'title' => 'Know your walk-away points',
                        'minutes' => 6,
                        'body' => "Before any offer, agree with the vendor their ideal price, the lowest they would accept, and the terms that matter (settlement date, deposit, conditions).\n\nTerms are worth money. A buyer offering a slightly lower price with an unconditional contract and the vendor's preferred settlement can be the better deal.",
                        'quiz' => [
                            ['question' => 'Why discuss terms as well as price?', 'options' => ['Terms have no value', 'Terms like settlement and conditions can be worth money', 'To delay the sale', 'Buyers prefer it'], 'answer' => 1, 'explanation' => 'A clean contract on the right timing can beat a higher conditional offer.'],
                        ],
                    ],
                    [
                        'title' => 'Handling offers and counter-offers',
                        'minutes' => 7,
                        'body' => "Present every offer to the vendor promptly and in writing, as the law in your state requires. Ask the buyer to put their best foot forward, and explain why: there is other interest, or the vendor needs to see more.\n\nWhen you counter, move in decreasing steps. Large jumps tell the other side there is a lot more room.\n\nNever mislead a buyer about other offers. Your reputation is your next listing.",
                        'quiz' => [
                            ['question' => 'Counter-offers should usually move in…', 'options' => ['Increasing steps', 'Decreasing steps', 'One big step', 'Random steps'], 'answer' => 1, 'explanation' => 'Smaller steps signal you are reaching the limit.'],
                            ['question' => 'Is it acceptable to invent another offer to push a buyer?', 'options' => ['Yes, it is common', 'Only at auctions', 'No, it is misleading and can break the law', 'Only if the vendor agrees'], 'answer' => 2, 'explanation' => 'Misleading buyers breaches consumer law and agent conduct rules.'],
                        ],
                    ],
                    [
                        'title' => 'Closing the deal',
                        'minutes' => 5,
                        'body' => "When you are close, summarise what has been agreed and what is left. Ask the question that settles it: \"If the vendor accepts settlement on the 14th, will you sign today at this price?\"\n\nOnce agreed, get contracts out the same day and keep both parties updated until settlement.",
                        'quiz' => [
                            ['question' => 'Near agreement, what should you do?', 'options' => ['Start again from scratch', 'Summarise what is agreed and ask a closing question', 'Wait a week', 'Raise the price'], 'answer' => 1, 'explanation' => 'Summarising and asking a clear question moves both parties to a decision.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Working with buyers',
                'summary' => 'Qualify buyers, run better inspections and turn today\'s buyer into tomorrow\'s vendor.',
                'topic' => 'buyers',
                'level' => 'starter',
                'lessons' => [
                    [
                        'title' => 'Qualify every enquiry',
                        'minutes' => 5,
                        'body' => "Ask every buyer: are you pre-approved, do you need to sell first, and what must the home have? Record the answers in your CRM.\n\nA qualified buyer list is how you sell homes quickly, and how you show vendors you have real buyers.",
                        'quiz' => [
                            ['question' => 'Which question helps qualify a buyer?', 'options' => ['What is your star sign?', 'Do you need to sell first?', 'Do you like the paint colour?', 'Which agent do you prefer?'], 'answer' => 1, 'explanation' => 'Needing to sell first affects their timing and ability to buy.'],
                        ],
                    ],
                    [
                        'title' => 'Inspections that sell',
                        'minutes' => 5,
                        'body' => "Greet every buyer, collect their details as your state's rules allow, and let them look without hovering. Ask afterwards what they liked and what would stop them buying. Follow up everyone within 24 hours.",
                        'quiz' => [
                            ['question' => 'When should you follow up inspection attendees?', 'options' => ['Within 24 hours', 'After a month', 'Only if they call you', 'Never'], 'answer' => 0, 'explanation' => 'Quick follow-up captures interest while it is fresh.'],
                        ],
                    ],
                    [
                        'title' => 'Buyers are future vendors',
                        'minutes' => 4,
                        'body' => 'Many buyers own a home they will sell. Ask about it. Keep in touch after they buy: a settlement gift, a check-in at six months, and a yearly market update. These are your future listings.',
                        'quiz' => [
                            ['question' => 'Why keep in touch with buyers after they buy?', 'options' => ['It is not useful', 'They are likely future vendors and referrers', 'To sell them insurance', 'Because portals require it'], 'answer' => 1, 'explanation' => 'Buyers you look after become your sellers and referrers.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Upselling your services with integrity',
                'summary' => 'Recommend marketing, styling and other services that genuinely help the vendor, and explain their value clearly.',
                'topic' => 'upselling',
                'level' => 'core',
                'lessons' => [
                    [
                        'title' => 'Start with the vendor\'s goal',
                        'minutes' => 5,
                        'body' => "Only recommend what helps the vendor reach their goal. If they want the best price, explain how professional photos, a floor plan or styling bring more buyers. If they want a quick sale, show what shortens the campaign.\n\nTie each service to a result: \"Homes with a floor plan get more enquiries\" is clearer than \"You should get a floor plan.\"",
                        'quiz' => [
                            ['question' => 'How should you recommend a service?', 'options' => ['List every service you sell', 'Tie it to the vendor\'s goal and a result', 'Only mention the cheapest', 'Do not mention services'], 'answer' => 1, 'explanation' => 'Linking a service to their goal shows value, not a sales pitch.'],
                        ],
                    ],
                    [
                        'title' => 'Packages and clear pricing',
                        'minutes' => 5,
                        'body' => 'Offer two or three packages with a clear price for each, including GST. Explain what each adds. Let the vendor choose. Never hide costs; vendors remember surprises.',
                        'quiz' => [
                            ['question' => 'A good way to offer services is…', 'options' => ['One expensive package only', 'Two or three clearly priced packages', 'Hidden costs added later', 'No prices until settlement'], 'answer' => 1, 'explanation' => 'Clear choices let vendors decide with confidence.'],
                        ],
                    ],
                    [
                        'title' => 'Handling "it\'s too expensive"',
                        'minutes' => 6,
                        'body' => "Ask what they are comparing it with. Then go back to the result: what does one extra buyer at the open home mean for the sale price? If it still doesn't fit, offer the smaller package. A vendor who trusts you will come back for more.",
                        'quiz' => [
                            ['question' => 'When a vendor says a package is too expensive, first…', 'options' => ['Drop the price immediately', 'Ask what they are comparing it with', 'Insist it is necessary', 'Walk away'], 'answer' => 1, 'explanation' => 'Understanding the comparison lets you answer the real concern.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Reading market conditions',
                'summary' => 'Use local data to explain the market to vendors and buyers, and adjust your advice as conditions change.',
                'topic' => 'market',
                'level' => 'core',
                'lessons' => [
                    [
                        'title' => 'The numbers that matter',
                        'minutes' => 6,
                        'body' => "Track these for your suburbs each month: days on market, number of listings, clearance or sale rate, and the gap between first price guide and sale price.\n\nRising listings with longer days on market suggest buyers have more choice. Falling listings with shorter days suggest a seller's market.",
                        'quiz' => [
                            ['question' => 'More listings and longer days on market usually mean…', 'options' => ['Buyers have more choice', 'Sellers have the upper hand', 'Nothing', 'Interest rates fell'], 'answer' => 0, 'explanation' => 'More supply and slower sales shift negotiating power to buyers.'],
                        ],
                    ],
                    [
                        'title' => 'Explaining the market simply',
                        'minutes' => 5,
                        'body' => "Use one or two numbers and a plain sentence: \"Homes like yours are taking about 35 days to sell, up from 21 in winter, so we should plan for a longer campaign.\" Avoid jargon and predictions you can't back up.",
                        'quiz' => [
                            ['question' => 'Good market commentary for vendors is…', 'options' => ['Full of jargon', 'Bold predictions', 'One or two numbers in plain language', 'Copied from the news'], 'answer' => 2, 'explanation' => 'Simple, local evidence is easier to trust and act on.'],
                        ],
                    ],
                    [
                        'title' => 'Adjusting your advice',
                        'minutes' => 5,
                        'body' => 'In a slower market, put more weight on presentation and realistic pricing from day one. In a faster market, consider shorter campaigns and clear deadlines for offers. Review your advice every month as the numbers move.',
                        'quiz' => [
                            ['question' => 'In a slower market you should emphasise…', 'options' => ['Overquoting to win listings', 'Presentation and realistic pricing', 'Shorter campaigns only', 'No change'], 'answer' => 1, 'explanation' => 'Buyers have choice, so presentation and price matter more.'],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Interviews and your real estate career',
                'summary' => 'Prepare for job interviews, and for interviewing new team members, with clear answers and good questions.',
                'topic' => 'interviews',
                'level' => 'starter',
                'lessons' => [
                    [
                        'title' => 'Preparing for an agency interview',
                        'minutes' => 6,
                        'body' => "Research the agency: its recent sales, its suburbs and how it advertises. Prepare short stories that show how you win trust, handle rejection and keep going.\n\nUse a simple structure: the situation, what you did, and the result.",
                        'quiz' => [
                            ['question' => 'A simple way to answer behaviour questions is…', 'options' => ['Situation, what you did, the result', 'A long life story', 'One-word answers', 'Talking about salary first'], 'answer' => 0, 'explanation' => 'This structure keeps answers clear and specific.'],
                        ],
                    ],
                    [
                        'title' => 'Questions to ask the principal',
                        'minutes' => 4,
                        'body' => 'Ask how new agents get leads, what training and support is available, how commission and retainers work, and what the top agents do differently. Their answers show whether you will grow there.',
                        'quiz' => [
                            ['question' => 'Which question best helps you judge an agency?', 'options' => ['What colour are the cars?', 'How do new agents get leads?', 'Is there free coffee?', 'When is the Christmas party?'], 'answer' => 1, 'explanation' => 'Lead flow and support decide how quickly you can build a business.'],
                        ],
                    ],
                    [
                        'title' => 'Interviewing a new team member',
                        'minutes' => 5,
                        'body' => 'For principals: ask candidates to role-play a short vendor call. Watch how they listen and ask questions. Check references, and confirm they hold the licence or registration your state requires.',
                        'quiz' => [
                            ['question' => 'A useful part of interviewing a sales agent is…', 'options' => ['A short role-play call', 'Only reading their CV', 'Asking about hobbies only', 'Skipping references'], 'answer' => 0, 'explanation' => 'A role-play shows real listening and questioning skills.'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
