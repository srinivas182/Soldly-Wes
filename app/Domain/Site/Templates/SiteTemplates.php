<?php

namespace App\Domain\Site\Templates;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Sections;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Page limits and ready-made websites by tier (Sprint 30.7).
 *
 * A template is a set of pages already written for a real estate agency, with the agency's own
 * name, about text, phone and email filled in. Applying one never touches what visitors see: every
 * page arrives as a draft to check and publish. Pages count against the tier's page limit; moving
 * to a smaller tier never deletes pages, it only stops new ones.
 */
class SiteTemplates
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The tier of the agency that owns a site; null for Soldly's own sites. */
    public function plan(?Storefront $storefront): ?AgencyPlan
    {
        return $storefront !== null && ! $storefront->is_house ? $storefront->agency?->subscription?->plan : null;
    }

    public function pageLimit(?Storefront $storefront): ?int
    {
        return $this->plan($storefront)?->page_limit;
    }

    public function pagesUsed(string $site): int
    {
        return SitePage::query()->where('site', $site)->count();
    }

    /**
     * @throws ValidationException
     */
    public function assertRoom(string $site, ?Storefront $storefront, int $adding = 1): void
    {
        $limit = $this->pageLimit($storefront);
        if ($limit !== null && $this->pagesUsed($site) + $adding > $limit) {
            $plan = $this->plan($storefront);
            throw ValidationException::withMessages([
                'slug' => "Your {$plan?->name} plan includes {$limit} pages and you have {$this->pagesUsed($site)}. Delete a page you don't need, or change plan in Billing for more.",
            ]);
        }
    }

    /**
     * Templates for a site, each saying whether this tier can use it.
     *
     * @return Collection<int, array{key: string, name: string, description: string, pages: list<string>, allowed: bool}>
     */
    public function forSite(?Storefront $storefront): Collection
    {
        $allowed = $this->plan($storefront)?->allowed_templates;

        return SiteTemplate::query()->where('active', true)->ordered()->get()->map(fn (SiteTemplate $t) => [
            'key' => $t->key,
            'name' => $t->name,
            'description' => $t->description,
            'pages' => array_values(array_map(fn (array $p) => (string) $p['title'], $t->pages)),
            'allowed' => $allowed === null || in_array($t->key, $allowed, true),
        ]);
    }

    /**
     * Apply a template as drafts: the home page's draft is replaced, other pages are made or have
     * their draft replaced. Nothing is published.
     *
     * @return int pages drafted
     *
     * @throws ValidationException
     */
    public function apply(string $site, ?Storefront $storefront, string $key, User $by): int
    {
        $template = SiteTemplate::query()->where('key', $key)->where('active', true)->first();
        $entry = $this->forSite($storefront)->firstWhere('key', $key);
        if ($template === null || $entry === null) {
            throw ValidationException::withMessages(['template' => 'That template is no longer offered.']);
        }
        if (! $entry['allowed']) {
            throw ValidationException::withMessages(['template' => "{$template->name} isn't included in your plan. Change plan in Billing to use it."]);
        }
        if ($storefront === null) {
            throw ValidationException::withMessages(['template' => 'Templates are for storefront websites.']);
        }

        $existing = SitePage::query()->where('site', $site)->pluck('slug')->all();
        $new = count(array_filter($template->pages, fn (array $p) => ! in_array((string) $p['slug'], $existing, true)));
        $this->assertRoom($site, $storefront, $new);
        $tokens = $this->tokens($storefront);

        DB::transaction(function () use ($template, $site, $tokens, $by): void {
            foreach ($template->pages as $p) {
                $sections = Sections::clean($this->fill($p['sections'], $tokens), $site);
                $slug = (string) $p['slug'];
                $page = SitePage::query()->firstOrNew(['site' => $site, 'slug' => $slug]);
                $draft = ['sections' => $sections, 'seo' => $page->exists ? ($page->draft['seo'] ?? ['title' => '', 'description' => '']) : ['title' => '', 'description' => '']];
                $page->forceFill([
                    'title' => $page->exists ? $page->title : (string) $p['title'],
                    'draft' => $draft,
                    'in_menu' => $page->exists ? $page->in_menu : (bool) ($p['in_menu'] ?? false),
                    'updated_by' => $by->id,
                ])->save();
            }
        });
        $this->audit->log('site.template_applied', $storefront, [], ['template' => $key, 'site' => $site], $by);

        return count($template->pages);
    }

    /**
     * The template's home page with this agency's details, for "Preview".
     *
     * @return array{title: string, sections: list<array<string, mixed>>}
     */
    public function previewHome(string $site, ?Storefront $storefront, string $key): array
    {
        $template = SiteTemplate::query()->where('key', $key)->where('active', true)->firstOrFail();
        $home = collect($template->pages)->firstWhere('slug', '') ?? $template->pages[0];
        $tokens = $storefront !== null ? $this->tokens($storefront) : ['{agency}' => 'Your agency', '{about}' => '', '{phone}' => '', '{email}' => ''];

        return ['title' => "{$template->name} template", 'sections' => Sections::clean($this->fill($home['sections'], $tokens), $site)];
    }

    /**
     * HQ: keep the pages of a site as a new template for agencies.
     *
     * @throws ValidationException
     */
    public function saveFromSite(string $site, string $name, string $description, User $by): SiteTemplate
    {
        $pages = SitePage::query()->where('site', $site)->orderByRaw("slug = '' desc")->orderBy('title')->get();
        if ($pages->isEmpty()) {
            throw ValidationException::withMessages(['name' => 'This site has no pages to keep.']);
        }
        $base = Str::limit(Str::slug($name), 34, '') ?: 'template';
        $key = $base;
        for ($n = 2; SiteTemplate::query()->where('key', $key)->exists(); $n++) {
            $key = $base.'-'.$n;
        }
        $template = SiteTemplate::query()->create([
            'key' => $key, 'name' => $name, 'description' => $description, 'builtin' => false, 'active' => true,
            'sort_order' => (int) SiteTemplate::query()->max('sort_order') + 1,
            'pages' => $pages->map(fn (SitePage $p) => ['title' => $p->title, 'slug' => $p->slug, 'in_menu' => $p->in_menu, 'sections' => $p->draft['sections'] ?? []])->values()->all(),
        ]);
        $this->audit->log('site.template_saved', $template, [], ['site' => $site], $by);

        return $template;
    }

    /**
     * @return array<string, string>
     */
    private function tokens(Storefront $storefront): array
    {
        $agency = $storefront->agency;

        return [
            '{agency}' => (string) ($agency->name ?? $storefront->name),
            '{about}' => Str::limit(trim((string) $storefront->about), 1200, ''),
            '{phone}' => (string) ($agency->phone ?? ''),
            '{email}' => (string) ($agency->email ?? ''),
        ];
    }

    /**
     * @param  array<mixed>  $sections
     * @param  array<string, string>  $tokens
     * @return array<mixed>
     */
    private function fill(array $sections, array $tokens): array
    {
        array_walk_recursive($sections, function (mixed &$value) use ($tokens): void {
            if (is_string($value)) {
                $value = trim(preg_replace('/[ \t]{2,}/', ' ', strtr($value, $tokens)) ?? $value);
            }
        });

        return $sections;
    }

    /**
     * The six ready-made websites. Every figure on them comes from live sections (results, listings,
     * team, reviews); the words are general and use the agency's own details.
     *
     * @return list<array{key: string, name: string, description: string, pages: list<array{title: string, slug: string, in_menu: bool, sections: list<array<string, mixed>>}>}>
     */
    public static function builtins(): array
    {
        $styles = [
            'classic' => ['Classic', 'Clean and familiar: headline beside a photo, your listings first.', 'split', 'Welcome to {agency}'],
            'modern' => ['Modern', 'A full-width photo banner, bold type and plenty of space.', 'banner', 'Selling homes, made simple'],
            'coastal' => ['Coastal', 'Relaxed and light, with your area up front.', 'banner', 'Local agents who know your area'],
            'prestige' => ['Prestige', 'Calm and confident, for premium homes.', 'banner', 'Exceptional homes, handled with care'],
            'rural' => ['Rural', 'Down-to-earth, with acreage and lifestyle in mind.', 'split', 'Country and lifestyle property'],
            'rentals' => ['Rentals first', 'For agencies that lead with property management.', 'banner', 'Rentals and property management'],
        ];
        $out = [];
        foreach ($styles as $key => [$name, $description, $style, $headline]) {
            $rentals = $key === 'rentals';
            $hero = ['type' => 'hero', 'data' => [
                'eyebrow' => '{agency}',
                'heading' => $headline,
                'text' => $rentals ? 'Homes to rent, and care for your investment property, from a local team.' : 'Sell with us, sell privately with our help, or find your next home.',
                'primary_label' => $rentals ? 'See homes for rent' : 'Get a free appraisal',
                'primary_href' => $rentals ? '/properties?type=rent' : '/estimate',
                'secondary_label' => 'Homes for sale',
                'secondary_href' => '/properties',
                'style' => $style,
                'image' => "/images/site-templates/{$key}-hero.jpg", // free Pexels photos, kept on Soldly
            ]];
            $story = ['type' => 'image_text', 'data' => [
                'heading' => $rentals ? 'Looking after your investment' : 'A local team you can talk to',
                'text' => $rentals
                    ? "From finding the right tenant to routine inspections and repairs, {agency} looks after your property as if it were our own.\n\nYou get clear statements, quick answers and a property manager who knows your home."
                    : "At {agency} we sell homes in the streets we know. You get honest advice on price, a marketing plan that suits your home, and regular updates until the keys are handed over.\n\nPrefer to sell privately? Choose a fixed-price package and we help at the moments that matter.",
                'button_label' => $rentals ? 'Talk to a property manager' : 'Book a free appraisal',
                'button_href' => $rentals ? '/get-in-touch' : '/estimate',
                'image' => "/images/site-templates/{$key}-room.jpg",
                'image_side' => 'right',
            ]];
            $why = ['type' => 'features', 'data' => [
                'heading' => $rentals ? 'Why landlords and renters choose {agency}' : 'Why people choose {agency}',
                'text' => $rentals ? 'Local property managers who answer the phone.' : 'A local team, honest advice and a choice in how you sell.',
                'items' => $rentals ? [
                    ['icon' => 'shield', 'title' => 'Careful tenant checks', 'text' => 'Identity, references and rental history checked before we recommend anyone.'],
                    ['icon' => 'clock', 'title' => 'Fast repairs', 'text' => 'Trusted local tradespeople, and you approve anything over your limit.'],
                    ['icon' => 'chart', 'title' => 'Clear statements', 'text' => 'Monthly statements and an end-of-year summary for your accountant.'],
                ] : [
                    ['icon' => 'home', 'title' => 'Local knowledge', 'text' => 'We live and work in the area, and we know what buyers here look for.'],
                    ['icon' => 'tag', 'title' => 'Your choice of service', 'text' => 'Full service, or sell privately with our help at a fixed price.'],
                    ['icon' => 'message', 'title' => 'Straight answers', 'text' => 'Honest advice on price, and regular updates from start to settlement.'],
                ],
            ]];
            $how = ['type' => 'steps', 'data' => ['heading' => 'How selling with us works', 'items' => [
                ['title' => 'Free appraisal', 'text' => 'We look at your home and recent sales nearby, and agree a plan and a price guide.'],
                ['title' => 'Marketing', 'text' => 'Photos, your listing on the major property sites, signboard and open homes.'],
                ['title' => 'Offers', 'text' => 'Every offer in writing, with our advice, and the final say is always yours.'],
                ['title' => 'Settlement', 'text' => 'We work with your conveyancer right through to handing over the keys.'],
            ]]];
            $faq = ['type' => 'faq', 'data' => ['heading' => 'Common questions', 'items' => $rentals ? [
                ['question' => 'What does property management cost?', 'answer' => 'Ask us for a quote for your property. Our fees are written in your management agreement, with nothing hidden.'],
                ['question' => 'How do you choose tenants?', 'answer' => 'We check identity, income, references and rental history, and recommend the applicant we think is best. You decide.'],
                ['question' => 'Can I see my property online?', 'answer' => 'Yes. You can see statements, inspections and repairs whenever you like.'],
            ] : [
                ['question' => 'How much is my home worth?', 'answer' => 'Start with a free online estimate, then book an appraisal for a price guide based on recent sales nearby.'],
                ['question' => 'Can I sell privately with your help?', 'answer' => 'Yes. Choose a fixed-price package and we help at the moments that matter, such as inspections and offers.'],
                ['question' => 'How long does it take to sell?', 'answer' => 'It depends on the home and the market. We share what similar homes nearby have taken at your appraisal.'],
                ['question' => 'Is there a lock-in contract?', 'answer' => 'We explain the agreement before you sign, including how and when it can end.'],
            ]]];
            $estimate = ['type' => 'estimate', 'data' => ['heading' => 'What is your home worth?', 'text' => 'Free and instant. No email needed.']];
            $listings = ['type' => 'listings', 'data' => ['heading' => $rentals ? 'Latest homes' : 'Homes for sale', 'count' => '6']];
            $results = ['type' => 'results', 'data' => ['heading' => 'Our results']];
            $reviews = ['type' => 'testimonials', 'data' => ['heading' => 'What our clients say', 'count' => '3']];
            $cta = ['type' => 'cta', 'data' => ['heading' => $rentals ? 'Own an investment property?' : 'Thinking of selling?', 'text' => $rentals ? 'Ask us about looking after it.' : 'Book a free, no-obligation appraisal.', 'button_label' => $rentals ? 'Talk to us' : 'Book an appraisal', 'button_href' => $rentals ? '/get-in-touch' : '/estimate']];
            $suburb = ['type' => 'suburb_profile', 'data' => ['heading' => 'Our area', 'suburb' => '', 'text' => $key === 'rural' ? 'Acreage, small farms and country homes, and the towns that serve them. We know the land, the water and the roads.' : 'Beaches, parks and cafes close by. We live and work here, and know what makes each street different.']];

            $home = match ($key) {
                'classic' => [$hero, $listings, $story, $why, $results, $reviews, $faq, $estimate],
                'modern' => [$hero, $why, $story, $how, $listings, $reviews, $cta],
                'coastal', 'rural' => [$hero, $suburb, $listings, $story, $why, $reviews, $estimate],
                'prestige' => [$hero, $listings, $story, $why, $results, $reviews, $cta],
                default => [$hero, $why, $story, $listings, $faq, $cta],
            };

            $out[] = ['key' => $key, 'name' => $name, 'description' => $description, 'pages' => [
                ['title' => 'Home', 'slug' => '', 'in_menu' => false, 'sections' => $home],
                ['title' => 'Our story', 'slug' => 'our-story', 'in_menu' => true, 'sections' => [
                    ['type' => 'image_text', 'data' => ['heading' => 'About {agency}', 'text' => '{about}', 'image' => '/images/site-templates/team.jpg', 'image_side' => 'right']],
                    ['type' => 'team', 'data' => ['heading' => 'Meet the team']],
                    ['type' => 'testimonials', 'data' => ['heading' => 'In our clients\' words', 'count' => '6']],
                ]],
                ['title' => 'Selling', 'slug' => 'selling', 'in_menu' => true, 'sections' => [
                    ['type' => 'hero', 'data' => ['heading' => 'Selling with {agency}', 'text' => 'Choose how much help you want: full service, or selling privately with our support.', 'primary_label' => 'Get a free appraisal', 'primary_href' => '/estimate', 'style' => 'banner', 'image' => '/images/site-templates/selling.jpg']],
                    ['type' => 'steps', 'data' => ['heading' => 'How it works', 'items' => [
                        ['title' => 'Appraisal', 'text' => 'We look at your home and recent sales nearby, and agree a plan.'],
                        ['title' => 'Marketing', 'text' => 'Photos, your listing on the major portals, and inspections.'],
                        ['title' => 'Offers', 'text' => 'We handle offers and keep you informed at every step.'],
                        ['title' => 'Sold', 'text' => 'We work with your conveyancer through to settlement.'],
                    ]]],
                    ['type' => 'pricing', 'data' => ['heading' => 'Selling privately with our help', 'text' => 'Fixed prices, including GST.']],
                    ['type' => 'results', 'data' => ['heading' => 'Our results']],
                ]],
                ['title' => 'Renting', 'slug' => 'renting', 'in_menu' => true, 'sections' => [
                    ['type' => 'image_text', 'data' => ['heading' => 'Renting with {agency}', 'text' => 'Looking for a home to rent, or someone to look after your investment property? Our property managers are local and easy to reach.', 'button_label' => 'Talk to us', 'button_href' => '/get-in-touch', 'image' => '/images/site-templates/renting.jpg', 'image_side' => 'left']],
                    ['type' => 'listings', 'data' => ['heading' => 'Our latest homes', 'count' => '6']],
                    ['type' => 'cta', 'data' => ['heading' => 'Own an investment property?', 'text' => 'Ask us about property management.', 'button_label' => 'Contact us', 'button_href' => '/get-in-touch']],
                ]],
                ['title' => 'Get in touch', 'slug' => 'get-in-touch', 'in_menu' => true, 'sections' => [
                    ['type' => 'contact_form', 'data' => ['heading' => 'Get in touch', 'text' => 'Call {phone} or email {email}, or send us a message.', 'button_label' => 'Send']],
                    ['type' => 'map', 'data' => ['heading' => 'Find us', 'address' => '', 'text' => '']],
                ]],
            ]];
        }

        return $out;
    }
}
