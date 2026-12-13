<?php

namespace App\Domain\Newsletter;

use App\Domain\Shared\Settings\Settings;

/**
 * The newsletter template library (Sprint 33.5): starting points an agent can change block by
 * block. Merge fields: {first_name}, {agent_name}, {agency}.
 */
class NewsletterTemplates
{
    /** @return array<string, array{name: string, subject: string, blocks: list<array<string, mixed>>}> */
    public static function all(): array
    {
        $off = (array) app(Settings::class)->get('newsletters.templates_off', []); // HQ's choice (Sprint 33.9)

        return array_diff_key(self::library(), array_flip($off));
    }

    /** @return array<string, array{name: string, subject: string, blocks: list<array<string, mixed>>}> every template */
    public static function library(): array
    {
        return [
            'just_sold' => ['name' => 'Just sold round-up', 'subject' => 'Recently sold near you', 'blocks' => [
                ['type' => 'heading', 'text' => 'Recently sold near you'],
                ['type' => 'text', 'text' => "Hi {first_name},\n\nHere are homes we’ve sold lately. If you’re wondering what yours would sell for, I’m happy to tell you."],
                ['type' => 'listings', 'title' => 'Sold', 'ids' => []],
                ['type' => 'button', 'label' => 'What’s my home worth?', 'url' => ''],
            ]],
            'open_homes' => ['name' => 'Open homes this weekend', 'subject' => 'Open homes this weekend', 'blocks' => [
                ['type' => 'heading', 'text' => 'Open homes this weekend'],
                ['type' => 'text', 'text' => "Hi {first_name},\n\nThese homes are open this weekend. Reply if you’d like a private look instead."],
                ['type' => 'listings', 'title' => 'Open this weekend', 'ids' => []],
            ]],
            'new_listings' => ['name' => 'New on the market', 'subject' => 'New on the market', 'blocks' => [
                ['type' => 'heading', 'text' => 'New on the market'],
                ['type' => 'text', 'text' => "Hi {first_name},\n\nA few new homes you might like, before they reach the big portals."],
                ['type' => 'listings', 'title' => 'Just listed', 'ids' => []],
            ]],
            'check_in' => ['name' => 'Seasonal check-in', 'subject' => 'A quick hello from {agent_name}', 'blocks' => [
                ['type' => 'text', 'text' => "Hi {first_name},\n\nJust a quick hello. If you have any questions about property, or want to know what’s happening in your street, reply to this email any time.\n\n{agent_name}"],
            ]],
            'blank' => ['name' => 'Start from blank', 'subject' => 'News from {agency}', 'blocks' => [
                ['type' => 'text', 'text' => 'Hi {first_name},'],
            ]],
        ];
    }
}
