<?php

namespace App\Domain\Site;

use App\Domain\Site\Models\SitePage;
use App\Models\User;

/**
 * SoldSolo's own home page as a website builder page (Sprint 19.6), with the same message as the
 * built-in landing page, so the owner can change any of it without a developer. Every figure in
 * it is true: portals and destinations, states covered, the trial and the setup fee.
 */
class SiteStarter
{
    public function __construct(private readonly SiteBuilder $builder) {}

    /**
     * What a new builder home page for the main site starts with (Sprint 29.2): the main-site
     * message, not the agency one, which lives at /for-agents.
     *
     * @return list<array<string, mixed>>
     */
    public static function mainHome(): array
    {
        return [
            ['id' => 'hero-main', 'type' => 'hero', 'data' => [
                'eyebrow' => 'Homes, agents and every way to sell',
                'heading' => 'Find a home. Sell your way.',
                'text' => 'Homes from local agencies and private sellers in one search, and every way to sell, side by side.',
                'primary_label' => 'Search homes for sale', 'primary_href' => '/buy',
                'secondary_label' => 'Find an agent', 'secondary_href' => '/agents',
                'style' => 'dark',
            ]],
            ['id' => 'ways-to-sell', 'type' => 'features', 'data' => [
                'heading' => 'How do you want to sell?',
                'text' => 'Three ways, side by side. Pick the one that suits you.',
                'items' => [
                    ['icon' => 'home', 'title' => 'Sell it yourself', 'text' => 'You run the sale with our tools: portals, open homes, offers and paperwork, step by step.'],
                    ['icon' => 'users', 'title' => "With an agent's help", 'text' => 'Sell privately and book a local agent only for the parts you want.'],
                    ['icon' => 'check', 'title' => 'With an agent', 'text' => 'A local agent runs the whole sale. Compare agents and ask for free appraisals.'],
                ],
            ]],
            ['id' => 'get-started', 'type' => 'cta', 'data' => [
                'heading' => 'What is your home worth?',
                'text' => 'Ask up to three local agents for a free appraisal.',
                'button_label' => 'Find an agent', 'button_href' => '/agents',
            ]],
        ];
    }

    /**
     * The agency landing page as first published in the builder (Sprint 19.6). Kept so the
     * untouched copy can be recognised and retired (Sprint 29.2).
     *
     * @return list<array<string, mixed>>
     */
    public static function platformHome(): array
    {
        /** @var list<array{question: string, answer: string}> $faqs */
        $faqs = (array) config('content.faqs.agency', []);

        return [
            ['id' => 'hero-main', 'type' => 'hero', 'data' => [
                'eyebrow' => 'Private-sale software for Australian agencies',
                'heading' => 'Win the sellers who were never going to pay full commission.',
                'text' => 'Run your own branded private-sale service. Sellers get a free price estimate, an AI-written listing and real buyer matches. You set the prices, keep the fees and publish to realestate.com.au and Domain in one click.',
                'primary_label' => 'Start 14-day free trial', 'primary_href' => '/agencies/join',
                'secondary_label' => 'Book a demo', 'secondary_href' => '/demo',
                'style' => 'dark',
            ]],
            ['id' => 'key-figures', 'type' => 'stats', 'data' => ['heading' => '', 'items' => [
                ['value' => '60+', 'label' => 'Portals and destinations'],
                ['value' => '8', 'label' => 'States and territories, each with its rules built in'],
                ['value' => '14 days', 'label' => 'Free trial, no card needed'],
                ['value' => '$0', 'label' => 'Setup fee, and no lock-in'],
            ]]],
            ['id' => 'features', 'type' => 'features', 'data' => [
                'heading' => 'Everything your private-sale service needs',
                'text' => 'One subscription. Your brand on every page, email and brochure.',
                'items' => [
                    ['icon' => 'home', 'title' => 'Your branded storefront', 'text' => 'A private-sale site in your colours, on our address or your own domain. Sellers sign up, pay you and start in minutes.'],
                    ['icon' => 'tag', 'title' => 'Your prices, paid to you', 'text' => 'Set your own packages and add-ons. Sellers pay by card and the money goes straight to your Stripe account.'],
                    ['icon' => 'globe', 'title' => 'Publish to every portal', 'text' => 'realestate.com.au, Domain and more, with live status for each and plain-English fixes when a portal rejects something.'],
                    ['icon' => 'chart', 'title' => 'Free price estimate', 'text' => 'Owners see a value range on your storefront before they pay. More owners start, and you get the lead.'],
                    ['icon' => 'users', 'title' => 'Buyer matching', 'text' => 'Sellers see how many buyers are already looking. Matched buyers are alerted the moment a listing goes live.'],
                    ['icon' => 'sparkles', 'title' => 'AI Listing Studio', 'text' => "Agent-quality headline, description and photo tips from the seller's phone photos. You approve before it goes live."],
                ],
            ]],
            ['id' => 'compare', 'type' => 'comparison', 'data' => [
                'heading' => 'Why agencies choose SoldSolo', 'ours_label' => 'SoldSolo', 'theirs_label' => 'Typical private-sale software',
                'items' => [
                    ['label' => 'Branded seller sign-up and your own prices', 'ours' => 'Yes', 'theirs' => 'Yes'],
                    ['label' => 'Publish to realestate.com.au and Domain', 'ours' => 'In real time, with live status', 'theirs' => 'On a schedule'],
                    ['label' => 'Free price estimate for owners before they pay', 'ours' => 'Yes', 'theirs' => 'No'],
                    ['label' => 'Matched buyers shown to sellers', 'ours' => 'Yes', 'theirs' => 'No'],
                    ['label' => 'Seller dashboard with clear next steps', 'ours' => 'Yes', 'theirs' => 'Basic'],
                    ['label' => 'Partners can pull your listings or get changes instantly', 'ours' => 'Yes', 'theirs' => 'Limited'],
                    ['label' => 'Switch in a day with an import tool', 'ours' => 'Yes', 'theirs' => 'No'],
                ],
            ]],
            ['id' => 'how-it-works', 'type' => 'steps', 'data' => ['heading' => 'Live in an afternoon', 'items' => [
                ['title' => 'Start your free trial', 'text' => 'Choose a plan. We check your ABN and licence, and your storefront is ready straight away.'],
                ['title' => 'Make it yours', 'text' => 'Add your logo, colours and packages. Bring your listings across from your current software in a day.'],
                ['title' => 'Take on sellers', 'text' => 'Share your link. Sellers sign up, pay you and publish to the portals, with your team there when they want help.'],
            ]]],
            ['id' => 'pricing', 'type' => 'pricing', 'data' => ['heading' => 'Simple plans. Unlimited sellers.', 'text' => 'Prices include GST. 14-day free trial, no lock-in. Pay yearly and get 12 months for the price of 10.']],
            ['id' => 'questions', 'type' => 'faq', 'data' => ['heading' => 'Questions agencies ask', 'items' => array_map(fn (array $f) => ['question' => $f['question'], 'answer' => $f['answer']], $faqs)]],
            ['id' => 'get-started', 'type' => 'cta', 'data' => [
                'heading' => 'Offer private sale under your own brand',
                'text' => 'Start free for 14 days. No setup fee, no lock-in, unlimited sellers.',
                'button_label' => 'Start free trial', 'button_href' => '/agencies/join',
            ]],
        ];
    }

    /** @return array{title: string, description: string} */
    public static function platformSeo(): array
    {
        return [
            'title' => 'Private-sale software for Australian agencies',
            'description' => 'Run your own branded private-sale service. Free price estimates, buyer matching and one-click publishing to realestate.com.au and Domain. Unlimited sellers, no lock-in.',
        ];
    }

    /**
     * The main site has its own home page since Sprint 29.2, and the agency message moved to
     * /for-agents. A builder home page that is still the untouched agency starter would hide the
     * main home, so it is taken off the site. It stays as a draft in the website builder, so
     * nothing is lost. A home page the owner changed is never touched.
     *
     * @return bool whether the starter page was taken off the site
     */
    public function retireAgencyHome(?User $user = null): bool
    {
        $page = SitePage::query()->where('site', SiteBuilder::platform())->where('slug', '')->first();
        if ($page === null || $page->published === null || ! self::isUntouchedStarter($page->published['sections'])) {
            return false;
        }
        $page->forceFill(['draft' => $page->published, 'published' => null, 'published_at' => null, 'updated_by' => $user?->id])->save();

        return true;
    }

    /**
     * Whether these sections are the agency starter as first published (same sections, same wording).
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public static function isUntouchedStarter(array $sections): bool
    {
        $starter = Sections::clean(self::platformHome(), SiteBuilder::platform());
        $strip = fn (array $list) => array_map(fn (array $s) => [$s['id'] ?? null, $s['type'] ?? null, $s['data'] ?? null], $list);

        return $strip($sections) === $strip($starter);
    }
}
