<?php

namespace App\Domain\Plans;

/**
 * The ready-made follow-up plans every agency starts with (Sprint 33.4, owner decision: on for
 * every agency, with nothing sent until a principal approves the wording once).
 *
 * Steps: email (subject, body), sms (body), task (title, for the agent), wait (days). A step marked
 * "marketing" only goes to people who agreed to marketing; the rest are about something the person
 * asked about themselves. Merge fields: {first_name}, {agent_name}, {agent_mobile}, {property},
 * {agency}.
 */
class PlanLibrary
{
    public const TRIGGERS = [
        'enquiry' => 'Someone enquires about a listing',
        'open_home' => 'Someone comes to an open home',
        'no_show' => 'Someone booked an open home and didn’t come',
        'appraised' => 'An appraisal is done and not listed after a week',
        'settled' => 'A buyer’s purchase settles',
        'manual' => 'You add people yourself',
    ];

    /** @return array<string, array{name: string, trigger: string, steps: list<array<string, mixed>>}> */
    public static function plans(): array
    {
        return [
            'new_enquiry' => ['name' => 'New buyer enquiry', 'trigger' => 'enquiry', 'steps' => [
                ['type' => 'email', 'subject' => 'Thanks for asking about {property}', 'body' => "Hi {first_name},\n\nThanks for your enquiry about {property}. I’ll be in touch shortly with the details you asked for. If it’s easier, call me on {agent_mobile}.\n\n{agent_name}"],
                ['type' => 'task', 'title' => 'Call {first_name} about {property}'],
                ['type' => 'wait', 'days' => 3],
                ['type' => 'email', 'subject' => 'Still interested in {property}?', 'body' => "Hi {first_name},\n\nAre you still interested in {property}? I can arrange a private inspection, or send you similar homes as they come up. Just reply to this email.\n\n{agent_name}"],
            ]],
            'after_open_home' => ['name' => 'After an open home', 'trigger' => 'open_home', 'steps' => [
                ['type' => 'sms', 'body' => 'Thanks for coming to {property} today. Any questions, just reply. {agent_name}'],
                ['type' => 'wait', 'days' => 1],
                ['type' => 'email', 'subject' => 'What did you think of {property}?', 'body' => "Hi {first_name},\n\nThanks for coming to see {property}. What did you think? If you’d like the contract, a second look, or to talk about price, reply here or call me on {agent_mobile}.\n\n{agent_name}"],
                ['type' => 'task', 'title' => 'Call {first_name} for feedback on {property}'],
            ]],
            'open_home_no_show' => ['name' => 'Booked an open home and didn’t come', 'trigger' => 'no_show', 'steps' => [
                ['type' => 'email', 'subject' => 'Sorry we missed you at {property}', 'body' => "Hi {first_name},\n\nSorry we missed you at {property}. If you’d still like to see it, reply and I’ll find a time that suits, or book the next open home on the listing.\n\n{agent_name}"],
            ]],
            'appraisal_nurture' => ['name' => 'Appraised, not listed yet (12 months)', 'trigger' => 'appraised', 'steps' => [
                ['type' => 'email', 'marketing' => true, 'subject' => 'Thanks for having me at your home', 'body' => "Hi {first_name},\n\nThanks again for showing me through. Whenever you’re ready to talk about timing, I’m here. I’ll keep you posted on what sells nearby.\n\n{agent_name}"],
                ['type' => 'wait', 'days' => 30],
                ['type' => 'task', 'title' => 'Check in with {first_name} about selling'],
                ['type' => 'wait', 'days' => 60],
                ['type' => 'email', 'marketing' => true, 'subject' => 'What’s selling near you', 'body' => "Hi {first_name},\n\nA quick note on the market near you: homes like yours are still drawing good interest. If you’d like an updated price guide, reply and I’ll send one.\n\n{agent_name}"],
                ['type' => 'wait', 'days' => 90],
                ['type' => 'task', 'title' => 'Call {first_name}: six months since the appraisal'],
                ['type' => 'wait', 'days' => 180],
                ['type' => 'email', 'marketing' => true, 'subject' => 'A year on: is it time?', 'body' => "Hi {first_name},\n\nIt’s been a year since I appraised your home. Prices have moved since then. If you’re thinking about selling this year, I’m happy to update your appraisal at no cost.\n\n{agent_name}"],
            ]],
            'after_settlement' => ['name' => 'After a purchase settles', 'trigger' => 'settled', 'steps' => [
                ['type' => 'email', 'subject' => 'Welcome home', 'body' => "Hi {first_name},\n\nCongratulations on your new home. If there’s anything I can help with as you settle in, just reply.\n\n{agent_name}"],
                ['type' => 'wait', 'days' => 330],
                ['type' => 'task', 'title' => 'Home anniversary coming up for {first_name}'],
                ['type' => 'wait', 'days' => 35],
                ['type' => 'email', 'marketing' => true, 'subject' => 'Happy home anniversary', 'body' => "Hi {first_name},\n\nIt’s a year since you moved in. Happy home anniversary! If you’d ever like to know what your home is worth now, I’m happy to tell you.\n\n{agent_name}"],
            ]],
            'renter_to_buyer' => ['name' => 'Renter thinking of buying', 'trigger' => 'manual', 'steps' => [
                ['type' => 'email', 'marketing' => true, 'subject' => 'Thinking about buying?', 'body' => "Hi {first_name},\n\nIf you’re thinking about buying instead of renting, I can help you work out where to start: what you can borrow, which suburbs suit, and how to buy well.\n\n{agent_name}"],
                ['type' => 'wait', 'days' => 21],
                ['type' => 'email', 'marketing' => true, 'subject' => 'Homes you might like', 'body' => "Hi {first_name},\n\nA few homes have come up that could suit a first purchase. Reply and tell me what you’re after, and I’ll send the best ones as they list.\n\n{agent_name}"],
                ['type' => 'task', 'title' => 'Call {first_name} about buying'],
            ]],
        ];
    }
}
