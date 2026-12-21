<?php

namespace App\Domain\Site\Templates;

use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Sections;
use App\Domain\Site\SiteBuilder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agents' own website templates (Sprint 51.8, owner 21 Dec 2026: "modern, a photo of the agent, their rating,
 * each template its own design"). Six designs, each a complete home page with real photos and full wording.
 * The agent's photo, name, rating, numbers, homes and reviews come from Soldly; {first}, {name}, {areas} and
 * {agency} are filled in. Picking one puts it in the agent's draft; they edit it in the website builder.
 */
final class AgentTemplates
{
    private const P = '/images/site-templates/library/';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array{key: string, name: string, description: string}> */
    public static function rows(): array
    {
        return array_map(fn (array $t) => ['key' => $t['key'], 'name' => $t['name'], 'description' => $t['description']], self::all());
    }

    /** @return list<array{key: string, name: string, description: string, look: string, sections: list<array{type: string, data: array<string, mixed>}>}> */
    public static function all(): array
    {
        $sell = ['type' => 'image_cards', 'data' => ['heading' => 'How I can help', 'text' => '', 'style' => 'services', 'items' => [
            ['image' => self::P.'house-white-gable.jpg', 'title' => 'Selling your home', 'text' => 'A clear plan, an honest price guide and weekly updates, from the first visit to settlement.', 'href' => '#contact'],
            ['image' => self::P.'kitchen-island.jpg', 'title' => 'Selling privately, with my help', 'text' => 'Run your own sale with a fixed-price package, and call on me for the parts you want help with.', 'href' => '/sell-privately'],
            ['image' => self::P.'living-bright.jpg', 'title' => 'A free appraisal', 'text' => 'Know what your home is worth, based on recent sales nearby, before you decide anything.', 'href' => '/estimate'],
        ]]];
        $suburbs = fn (string $style) => ['type' => 'image_cards', 'data' => ['heading' => 'Where I sell', 'text' => 'I live and work in {areas}. I know the streets, the schools and what buyers are paying.', 'style' => $style, 'items' => [
            ['image' => self::P.'house-garden.jpg', 'title' => '{area1}', 'text' => 'Family homes, quiet streets and parks.', 'href' => '/properties'],
            ['image' => self::P.'houses-waterfront.jpg', 'title' => '{area2}', 'text' => 'Close to the water, the cafés and the train.', 'href' => '/properties'],
            ['image' => self::P.'house-contemporary.jpg', 'title' => '{area3}', 'text' => 'New builds, townhouses and room to grow.', 'href' => '/properties'],
        ]]];
        $how = ['type' => 'steps', 'data' => ['heading' => 'How I sell your home', 'items' => [
            ['title' => 'We meet at your home', 'text' => 'I look at the home with you and talk through what buyers nearby are paying.'],
            ['title' => 'A plan and a price guide', 'text' => 'You get a written plan: price guide, marketing, timing and every cost.'],
            ['title' => 'On the market', 'text' => 'Professional photos, the major property sites, open homes and a report every week.'],
            ['title' => 'Offers to settlement', 'text' => 'Every offer in writing, my advice on each, and help right through to the keys.'],
        ]]];
        $listings = ['type' => 'listings', 'data' => ['heading' => 'My homes for sale', 'count' => '6']];
        $sold = ['type' => 'recent_sales', 'data' => ['heading' => 'Recently sold', 'text' => '']];
        $reviews = fn (string $style, string $image = '') => ['type' => 'testimonials', 'data' => ['heading' => 'What my clients say', 'count' => '3', 'style' => $style, ...($image !== '' ? ['image' => self::P.$image.'.jpg'] : [])]];
        $appraisal = fn (string $image) => ['type' => 'appraisal_split', 'data' => [
            'heading' => 'What is your home worth?', 'text' => 'Start with a free instant estimate, then I will give you a price guide based on what is selling on your street.',
            'image' => self::P.$image.'.jpg',
            'items' => [['text' => 'Free and no obligation'], ['text' => 'Based on real sales nearby'], ['text' => 'From your local agent, not a call centre']],
        ]];
        $faq = ['type' => 'faq', 'data' => ['heading' => 'Questions sellers ask me', 'items' => [
            ['question' => 'How much will it cost to sell?', 'answer' => 'You get every cost in writing before we start: my fee, marketing and anything else. No surprises.'],
            ['question' => 'How long will it take?', 'answer' => 'Most homes I sell are under offer within three to five weeks. I will tell you what to expect for yours.'],
            ['question' => 'Can I sell privately and still get help?', 'answer' => 'Yes. Choose a private-sale package and call on me for the price guide, the open homes or the negotiation.'],
        ]]];
        $contact = ['type' => 'contact_form', 'data' => ['heading' => 'Talk to {first}', 'text' => 'Your message comes straight to me. I reply the same day.', 'button_label' => 'Send to {first}']];
        $band = fn (string $image) => ['type' => 'image_band', 'data' => ['image' => self::P.$image.'.jpg', 'heading' => 'Thinking of selling?', 'text' => 'Ask me for a free appraisal. No pressure, just good advice.', 'button_label' => 'Book a time', 'button_href' => '#contact']];
        $top = fn (string $style, string $image, string $eyebrow, string $text) => ['type' => 'agent_profile', 'data' => ['style' => $style, 'image' => self::P.$image.'.jpg', 'eyebrow' => $eyebrow, 'text' => $text, 'show_numbers' => true]];

        return [
            ['key' => 'curve', 'name' => 'Curve', 'look' => 'agent-curve',
                'description' => 'Soft curves and warm colour, with your photo in an arch. Friendly and modern.',
                'sections' => [
                    $top('curve', 'house-garden', 'Your local agent in {area1}', 'Honest advice, a clear plan and an update every week, from the first visit to the keys.'),
                    $listings, $sell, $reviews('cards'), $suburbs('places'), $sold, $appraisal('house-white-gable'), $contact,
                ]],
            ['key' => 'split', 'name' => 'Split', 'look' => 'agent-split',
                'description' => 'Bold and direct: your photo on one side, your numbers on the other.',
                'sections' => [
                    $top('split', 'house-white-modern', 'Real estate in {areas}', 'I sell homes for the best price the market will pay, and I tell you exactly where your sale stands.'),
                    $listings, $how, $reviews('spotlight', 'living-loft'), $sold, $suburbs('places'), $faq, $contact,
                ]],
            ['key' => 'editorial', 'name' => 'Editorial', 'look' => 'agent-editorial',
                'description' => 'Like a magazine feature: serif headings, big photos and room to tell your story.',
                'sections' => [
                    $top('editorial', 'living-curved', 'Meet {first}', 'Selling homes in {areas} with care, patience and results you can check.'),
                    ['type' => 'image_text', 'data' => ['heading' => 'Why I do this', 'text' => 'A home is the biggest thing most people ever sell. I treat every sale that way: properly prepared, well marketed and negotiated hard, with you told everything along the way.', 'image' => self::P.'dining-garden.jpg', 'image_side' => 'right']],
                    $listings, $reviews('spotlight', 'house-dusk-grey'), $sold, $how, $band('house-twilight'), $contact,
                ]],
            ['key' => 'dark', 'name' => 'Dark', 'look' => 'agent-dark',
                'description' => 'Black and gold, for prestige homes and a premium personal brand.',
                'sections' => [
                    $top('dark', 'pool-night', 'Prestige property · {area1}', 'A considered campaign for every home, and a private, personal service from first meeting to settlement.'),
                    ['type' => 'featured_listing', 'data' => ['heading' => 'Featured home', 'button_label' => 'View this home']],
                    $listings, $reviews('spotlight', 'house-stone-estate'), $sold, $appraisal('living-loft'), $contact,
                ]],
            ['key' => 'minimal', 'name' => 'Minimal', 'look' => 'agent-minimal',
                'description' => 'White space and clean type. Everything a client needs, nothing they don\'t.',
                'sections' => [
                    $top('minimal', 'house-white-gable', '{agency}', 'Straightforward advice and a sale that runs to plan.'),
                    $listings, $sold, $reviews('cards'), $faq, $contact,
                ]],
            ['key' => 'card', 'name' => 'Profile card', 'look' => 'agent-card',
                'description' => 'Your details on a profile card that works like an app on phones.',
                'sections' => [
                    $top('card', 'houses-waterfront', '{agency}', 'Buying or selling in {areas}? Call, message or book a time, whichever suits you.'),
                    $listings, $how, $reviews('cards'), $suburbs('services'), $sold, $band('beach-palms'), $contact,
                ]],
        ];
    }

    /**
     * The template's home page for this agent, cleaned, for the preview and for applying.
     *
     * @return array{title: string, look: string, sections: list<array<string, mixed>>}
     */
    public function home(AgentSite $site, string $key): array
    {
        $template = collect(self::all())->firstWhere('key', $key);
        if ($template === null) {
            throw ValidationException::withMessages(['template' => 'That template is no longer offered.']);
        }

        return ['title' => $template['name'].' template', 'look' => $template['look'],
            'sections' => Sections::clean($this->fill($template['sections'], $this->tokens($site)), SiteBuilder::forAgent($site))];
    }

    /** Puts the template in the agent's home page draft; they publish it from the builder. */
    public function apply(AgentSite $site, string $key, User $by): void
    {
        ['look' => $look, 'sections' => $sections] = $this->home($site, $key);
        $siteKey = SiteBuilder::forAgent($site);
        DB::transaction(function () use ($siteKey, $sections, $look, $by): void {
            $page = SitePage::query()->firstOrNew(['site' => $siteKey, 'slug' => '']);
            $page->forceFill([
                'title' => $page->exists ? $page->title : 'Home',
                'draft' => ['sections' => $sections, 'seo' => $page->draft['seo'] ?? ['title' => '', 'description' => ''], 'look' => $look],
                'in_menu' => $page->exists ? $page->in_menu : false,
                'updated_by' => $by->id,
            ])->save();
        });
        $this->audit->log('agent_site.template_applied', $site->agency, [], ['site' => $site->id, 'template' => $key], $by);
    }

    /** @return array<string, string> */
    private function tokens(AgentSite $site): array
    {
        $areas = array_values(array_filter($site->areas ?? []));
        $defaults = ['Your suburb', 'Nearby suburbs', 'The coast'];
        $list = $areas === [] ? 'your area' : (count($areas) > 1 ? implode(', ', array_slice($areas, 0, -1)).' and '.end($areas) : $areas[0]);

        return [
            '{first}' => Str::before((string) $site->user->name, ' ') ?: (string) $site->user->name,
            '{name}' => (string) $site->user->name,
            '{agency}' => (string) ($site->agency->name ?? ''),
            '{areas}' => $list,
            '{area1}' => $areas[0] ?? $defaults[0],
            '{area2}' => $areas[1] ?? $defaults[1],
            '{area3}' => $areas[2] ?? $defaults[2],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  array<string, string>  $tokens
     * @return list<array<string, mixed>>
     */
    private function fill(array $sections, array $tokens): array
    {
        $walk = function (mixed $v) use (&$walk, $tokens): mixed {
            if (is_string($v)) {
                return strtr($v, $tokens);
            }

            return is_array($v) ? array_map($walk, $v) : $v;
        };

        return array_values(array_map(fn (array $s) => ['type' => $s['type'], 'hidden' => false, 'data' => $walk($s['data'])], $sections));
    }
}
