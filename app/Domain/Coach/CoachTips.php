<?php

namespace App\Domain\Coach;

/**
 * The curated tip library (Sprint 42.6): short, practical, Australian. Used on its own when the AI is off, and as
 * the theme the AI personalises otherwise, so tips never run dry.
 */
final class CoachTips
{
    /** @var list<string> */
    public const TIPS = [
        'Call one past vendor today just to say hello. Referrals come from people who remember you.',
        'Before your next appraisal, pick the three comparable sales you would defend in front of a buyer.',
        'Reply to every new enquiry within the hour. Fast replies win more inspections than clever ones.',
        'Ask every open home visitor one question: "What would stop you buying this home?"',
        'Send your vendors their weekly report before they ask for it. Trust is built on Mondays.',
        'Write down your price evidence before you quote. It protects you and the vendor.',
        'Block 30 minutes for prospecting before you open your inbox.',
        'Follow up yesterday\'s open home visitors today, while the home is still fresh in their minds.',
        'Thank someone in your team today for something specific.',
        'Practise one tough conversation with AI this week: the fee objection is a good start.',
        'Check every listing photo on a phone screen. That\'s where most buyers see it first.',
        'Ask a happy buyer for a review while the excitement is fresh.',
        'Call a buyer who missed out last month. They\'re often the most motivated buyer you have.',
        'Lead your next vendor update with the numbers, then the feedback in buyers\' own words.',
        'Before you counter-offer, agree the vendor\'s walk-away point in writing.',
        'Spend ten minutes on one Academy lesson. Small daily learning beats a weekend cram.',
        'If a listing has few enquiries after two weekends, raise it with the vendor early, with evidence.',
        'Keep your database clean: add one useful note to five contacts today.',
        'Turn one buyer enquiry into a conversation about their own home. Buyers are future vendors.',
        'Explain the next step clearly at the end of every call: who does what, by when.',
        'Know your suburb\'s days on market this month. Vendors notice agents who know the numbers.',
        'Send a short, useful market update to three past clients. No hard sell.',
        'Prepare your answer to "Why should I pay your fee?" in two sentences.',
        'Book your next appraisal before the day ends. Momentum is a habit.',
        'Listen more than you talk at your next appointment. Count the questions you ask.',
        'Check your open home sign-ins are all followed up before Monday lunch.',
        'Celebrate small wins with your team. Energy is contagious.',
        'Take a proper break today. Good agents are rested agents.',
        'Read your listing description aloud. If it sounds like a brochure, make it sound like a person.',
        'When a buyer says "too expensive", ask what they\'re comparing it with.',
        'Note one thing you learnt this week and share it at the next sales meeting.',
        'Reconnect with an investor in your database: rental demand may have changed their plans.',
        'Ask your principal for one piece of feedback this week.',
        'Plan tomorrow tonight: your three most important calls first thing.',
    ];

    /** A tip for this person on this day, spread so the same agent rarely sees one twice in a month. */
    public static function for(int $userId, string $day): string
    {
        $n = count(self::TIPS);

        return self::TIPS[(crc32($userId.'|'.$day) + (int) (strtotime($day) / 86400)) % $n];
    }
}
