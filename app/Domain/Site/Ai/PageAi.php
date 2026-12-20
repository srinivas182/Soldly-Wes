<?php

namespace App\Domain\Site\Ai;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiClients;
use App\Domain\Ai\AiException;
use App\Domain\Ai\AiResult;
use App\Domain\Ai\WordingChecks;
use App\Domain\Brand\BrandKits;
use App\Domain\Ideas\Rewards;
use App\Domain\Site\Sections;
use App\Domain\Site\SectionTypes;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * AI for website pages (Sprint 30.6): draft a page from a few notes, rewrite a piece of text, and
 * review a page before it goes live.
 *
 * Drafts come back as our own section data and go through the same cleaning as anything typed in
 * the editor, so a draft can never break a page or add HTML; they arrive as a draft and are never
 * published by the AI. Reviews combine plain checks (always) with an AI read (on request). Only the
 * legal items block publishing: an agency site needs its licence number and its name.
 *
 * Runs on the AI provider set in Admin › Integrations: the Claude API directly (the owner's choice,
 * 13 December 2026, as the site runs on DigitalOcean) or Bedrock; Bedrock only in an Australian
 * region. The demo and tests use their own sample clients.
 */
class PageAi
{
    public const PAGE_TYPES = [
        'home' => 'Home page',
        'about' => 'About us',
        'selling' => 'Selling with us',
        'buying' => 'Buying with us',
        'suburb' => 'A suburb we cover',
        'careers' => 'Careers',
        'contact' => 'Contact us',
        'other' => 'Something else',
    ];

    public const REWRITES = ['shorter' => 'Shorter', 'friendlier' => 'Friendlier', 'professional' => 'More professional', 'plainer' => 'Plainer words'];

    private const DRAFT_RULES = <<<'TXT'
You draft website pages for Australian real estate agencies and for {brand}, a private-sale property site.

Rules you must follow:
1. Use only the facts given. Never invent numbers, sales results, years in business, awards, reviews, prices, staff names, suburbs, phone numbers, emails or addresses. If a fact is missing, write around it or leave that part out.
2. Australian English. Plain, warm, professional words; short sentences.
3. No claims buyers or sellers cannot check: no "best", "number one", "guaranteed", "unbeatable".
4. Never say who should live somewhere (no "perfect for families").
5. Use only the section types and fields listed, within each field's character limit. Links must be pages on the site (starting with /) or left empty.
6. Live sections (marked live) fill themselves from real data: include them with just a heading.
7. Between 3 and 7 sections. Start with a hero.

Reply with JSON only: {"sections": [{"type": "...", "data": {"field": "value"}}]}
TXT;

    private const REWRITE_RULES = <<<'TXT'
You rewrite one piece of text from a real estate website. Keep its meaning and every fact; add nothing new; Australian English; no claims that cannot be checked; never say who should live somewhere. Stay within the character limit given.
Reply with JSON only: {"text": "..."}
TXT;

    private const REVIEW_RULES = <<<'TXT'
You review the text of one page of an Australian real estate website before it goes live. Look for: spelling and grammar mistakes, hard or unclear wording, jargon, sentences that are too long, and claims nobody can check ("best", "guaranteed").
Do not rewrite text that is fine. Do not comment on design. At most 10 findings, most important first.
For each, give the section id and field name exactly as given, a short message saying what is wrong, and a corrected replacement for the whole field within its limit.
Reply with JSON only: {"findings": [{"section": "...", "field": "...", "message": "...", "suggestion": "..."}]}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly WordingChecks $wording) {}

    public function available(): bool
    {
        return $this->ai->available() && $this->australian();
    }

    /** The Claude API directly, or Bedrock in an Australian region. */
    public function australian(): bool
    {
        if (! AiClients::real() || config('ai.driver') === 'anthropic') {
            return true;
        }

        return str_starts_with((string) config('ai.bedrock.region'), 'ap-southeast-');
    }

    public function used(string $site): int
    {
        return (int) DB::table('site_ai_uses')->where('site', $site)->where('created_at', '>=', now()->startOfMonth())->count();
    }

    public function allowance(?Storefront $storefront): int
    {
        $plan = $storefront?->agency?->subscription?->plan;
        $own = $plan?->getAttribute('ai_allowance');

        return is_numeric($own) ? (int) $own : (int) config('ai.site_monthly_limit');
    }

    /**
     * A draft page from the page type and a few notes.
     *
     * @return list<array{id: string, type: string, hidden: bool, hide_mobile: bool, data: array<string, mixed>}>
     *
     * @throws ValidationException
     */
    public function draft(string $site, ?Storefront $storefront, string $pageType, string $notes, User $by): array
    {
        $this->assertCanUse($site, $storefront, $by);
        $types = SectionTypes::forSite($site);
        $ask = 'Page: '.(self::PAGE_TYPES[$pageType] ?? 'Something else')
            ."\n\nFacts (JSON):\n".json_encode($this->facts($storefront, $notes), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ."\n\nSection types you may use (JSON):\n".json_encode($this->schema($types), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.writer'), $this->rules(Brand::text(self::DRAFT_RULES), $storefront), [['type' => 'text', 'text' => $ask]], 3000));
        $this->log($site, $storefront, $by, 'draft', $result);

        // Each section is cleaned on its own: one the AI got wrong is dropped, not the whole draft.
        $sections = [];
        foreach ((array) ($result->json()['sections'] ?? []) as $section) {
            if (! is_array($section) || ! isset($types[$section['type'] ?? ''])) {
                continue;
            }
            try {
                $sections[] = Sections::clean([['type' => $section['type'], 'data' => is_array($section['data'] ?? null) ? $section['data'] : []]], $site)[0];
            } catch (ValidationException) {
                continue;
            }
        }
        if ($sections === []) {
            throw ValidationException::withMessages(['ai' => 'The AI did not return a usable draft. Please try again.']);
        }

        return array_slice($sections, 0, 10);
    }

    /**
     * @throws ValidationException
     */
    public function rewrite(string $site, ?Storefront $storefront, string $text, string $how, int $max, User $by): string
    {
        $this->assertCanUse($site, $storefront, $by);
        $ask = 'How: '.(self::REWRITES[$how] ?? 'Plainer words')."\nCharacter limit: {$max}\nText:\n".$text;
        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.checker'), $this->rules(self::REWRITE_RULES, $storefront), [['type' => 'text', 'text' => $ask]], 1200));
        $this->log($site, $storefront, $by, 'rewrite', $result);
        $out = trim((string) ($result->json()['text'] ?? ''));
        if ($out === '') {
            throw ValidationException::withMessages(['ai' => 'The AI did not return a usable rewrite. Please try again.']);
        }

        return Str::limit($out, $max, '');
    }

    /**
     * Findings for a page: plain checks always, an AI read when asked. "block" findings stop
     * publishing; "advice" can be fixed or ignored.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array{id: string, severity: string, section: string|null, field: string|null, message: string, found: string|null, suggestion: string|null}>
     *
     * @throws ValidationException
     */
    public function review(string $site, ?Storefront $storefront, array $sections, bool $withAi, ?User $by): array
    {
        $findings = [...$this->legal($storefront), ...$this->plainChecks($sections, $site)];

        if ($withAi) {
            $this->assertCanUse($site, $storefront, $by);
            $texts = $this->texts($sections, $site);
            if ($texts !== []) {
                $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.checker'), self::REVIEW_RULES, [['type' => 'text', 'text' => json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]']], 2000));
                if ($by !== null) {
                    $this->log($site, $storefront, $by, 'review', $result);
                }
                $known = [];
                foreach ($texts as $t) {
                    $known[$t['section'].'|'.$t['field']] = $t;
                }
                foreach (array_slice((array) ($result->json()['findings'] ?? []), 0, 10) as $f) {
                    if (! is_array($f)) {
                        continue;
                    }
                    $key = (string) ($f['section'] ?? '').'|'.(string) ($f['field'] ?? '');
                    if (! isset($known[$key]) || trim((string) ($f['message'] ?? '')) === '') {
                        continue; // only fields that exist on this page
                    }
                    $suggestion = trim((string) ($f['suggestion'] ?? ''));
                    $findings[] = [
                        'id' => 'ai-'.md5($key.(string) $f['message']),
                        'severity' => 'advice',
                        'section' => (string) $f['section'],
                        'field' => (string) $f['field'],
                        'message' => Str::limit(trim((string) $f['message']), 300),
                        'found' => Str::limit($known[$key]['text'], 160),
                        'suggestion' => $suggestion !== '' ? Str::limit($suggestion, $known[$key]['max'], '') : null,
                    ];
                }
            }
        }

        return $findings;
    }

    /**
     * What the law needs on an agency's website: its name and licence number, shown in the footer.
     *
     * @return list<array{id: string, severity: string, section: null, field: null, message: string, found: null, suggestion: null}>
     */
    public function legal(?Storefront $storefront): array
    {
        $agency = $storefront?->agency;
        if ($storefront === null || $storefront->is_house || $agency === null) {
            return [];
        }
        $out = [];
        if (trim((string) $agency->licence_number) === '') {
            $out[] = ['id' => 'legal-licence', 'severity' => 'block', 'section' => null, 'field' => null,
                'message' => "Add your agency's licence number in Settings › Agency details. It is shown in your website's footer, as advertising rules require.", 'found' => null, 'suggestion' => null];
        }
        if (trim((string) $agency->name) === '') {
            $out[] = ['id' => 'legal-name', 'severity' => 'block', 'section' => null, 'field' => null,
                'message' => "Add your agency's name in Settings › Agency details.", 'found' => null, 'suggestion' => null];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array{id: string, severity: string, section: string|null, field: string|null, message: string, found: string|null, suggestion: string|null}>
     */
    private function plainChecks(array $sections, string $site): array
    {
        $out = [];
        foreach ($this->texts($sections, $site) as $t) {
            foreach ($this->wording->check($t['text']) as $issue) {
                if ($issue['key'] === 'contact') {
                    continue; // an agency's own website may show its phone and email
                }
                $out[] = ['id' => "words-{$t['section']}-{$t['field']}-{$issue['key']}", 'severity' => 'advice', 'section' => $t['section'], 'field' => $t['field'],
                    'message' => $issue['message'], 'found' => $issue['found'], 'suggestion' => null];
            }
            if (preg_match('/\b(click here|read more|here)\b/i', $t['text']) === 1 && str_ends_with($t['field'], 'label')) {
                $out[] = ['id' => "label-{$t['section']}-{$t['field']}", 'severity' => 'advice', 'section' => $t['section'], 'field' => $t['field'],
                    'message' => 'Say where the button goes, for example "See homes for sale", so everyone, including screen reader users, knows.', 'found' => $t['text'], 'suggestion' => null];
            }
        }
        foreach ($sections as $s) {
            if ($s['hidden'] ?? false) {
                continue;
            }
            $id = (string) ($s['id'] ?? '');
            $d = is_array($s['data'] ?? null) ? $s['data'] : [];
            // Only buttons that take a link: a form's Send button and the featured home's button don't (20 Dec 2026).
            $fields = SectionTypes::TYPES[(string) ($s['type'] ?? '')]['fields'] ?? [];
            foreach (['primary' => ['primary_label', 'primary_href'], 'secondary' => ['secondary_label', 'secondary_href'], 'button' => ['button_label', 'button_href']] as [$label, $href]) {
                if (! array_key_exists($href, $fields)) {
                    continue;
                }
                if (trim((string) ($d[$label] ?? '')) !== '' && trim((string) ($d[$href] ?? '')) === '') {
                    $out[] = ['id' => "link-{$id}-{$label}", 'severity' => 'advice', 'section' => $id, 'field' => $href, 'message' => 'This button has no link, so it will not show. Add where it should go.', 'found' => (string) $d[$label], 'suggestion' => null];
                }
            }
            if (($s['type'] ?? '') === 'logo_strip') {
                foreach ((array) ($d['items'] ?? []) as $i => $logo) {
                    if (is_array($logo) && trim((string) ($logo['image'] ?? '')) !== '' && trim((string) ($logo['name'] ?? '')) === '') {
                        $out[] = ['id' => "alt-{$id}-{$i}", 'severity' => 'advice', 'section' => $id, 'field' => 'items', 'message' => 'Add the name of each logo, so screen readers can say it.', 'found' => null, 'suggestion' => null];
                    }
                }
            }
            if (($s['type'] ?? '') === 'video' && trim((string) ($d['url'] ?? '')) === '') {
                $out[] = ['id' => "video-{$id}", 'severity' => 'advice', 'section' => $id, 'field' => 'url', 'message' => 'Add a YouTube or Vimeo link, or the video section stays empty.', 'found' => null, 'suggestion' => null];
            }
            if (($s['type'] ?? '') === 'map' && trim((string) ($d['address'] ?? '')) === '') {
                $out[] = ['id' => "map-{$id}", 'severity' => 'advice', 'section' => $id, 'field' => 'address', 'message' => 'Add an address, or the map stays empty.', 'found' => null, 'suggestion' => null];
            }
        }

        return $out;
    }

    /**
     * Every text field on the page, with its limit.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array{section: string, field: string, text: string, max: int}>
     */
    private function texts(array $sections, string $site): array
    {
        $types = SectionTypes::forSite($site);
        $out = [];
        foreach ($sections as $s) {
            $type = $types[(string) ($s['type'] ?? '')] ?? null;
            if ($type === null || ($s['hidden'] ?? false)) {
                continue;
            }
            $d = is_array($s['data'] ?? null) ? $s['data'] : [];
            foreach ($type['fields'] as $name => $field) {
                if (in_array($field['type'], ['text', 'textarea'], true) && is_string($d[$name] ?? null) && trim($d[$name]) !== '') {
                    $out[] = ['section' => (string) ($s['id'] ?? ''), 'field' => $name, 'text' => $d[$name], 'max' => (int) ($field['max'] ?? 500)];
                }
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function facts(?Storefront $storefront, string $notes): array
    {
        $agency = $storefront?->agency;
        $facts = ['site' => $storefront === null ? Brand::name().' for agencies' : ($storefront->is_house ? Brand::name().' for private sellers' : 'An agency storefront')];
        if ($storefront !== null && ! $storefront->is_house) {
            $facts['agency'] = $agency->name ?? $storefront->name;
            $facts['about'] = $storefront->about !== null ? Str::limit((string) $storefront->about, 800) : null;
            $facts['team_size'] = $agency?->memberships()->where('status', 'active')->count();
        }
        $facts['notes_from_the_user'] = Str::limit($notes, 2000);

        return array_filter($facts, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, array<string, mixed>>  $types
     * @return array<string, mixed>
     */
    private function schema(array $types): array
    {
        $out = [];
        foreach ($types as $key => $type) {
            $fields = [];
            foreach ($type['fields'] as $name => $field) {
                if ($field['type'] === 'image') {
                    continue; // the AI never picks images
                }
                $fields[$name] = array_filter([
                    'type' => $field['type'],
                    'max' => $field['max'] ?? null,
                    'options' => isset($field['options']) ? array_keys($field['options']) : null,
                    'fields' => isset($field['fields']) ? array_map(fn ($f) => array_filter(['type' => $f['type'], 'max' => $f['max'] ?? null]), array_filter($field['fields'], fn ($f) => $f['type'] !== 'image')) : null,
                    'max_items' => $field['max_items'] ?? null,
                ], fn ($v) => $v !== null);
            }
            $out[$key] = ['description' => $type['description'], 'live' => (bool) ($type['live'] ?? false), 'fields' => $fields];
        }

        return $out;
    }

    private function rules(string $rules, ?Storefront $storefront): string
    {
        // An agency's brand voice (Sprint 12.1) shapes its pages too.
        $agency = $storefront?->agency;
        $voice = $agency !== null ? trim(app(BrandKits::class)->resolve($agency, null)->voice()) : '';

        return $voice !== '' ? $rules."\n".Str::limit($voice, 800) : $rules;
    }

    /**
     * @throws ValidationException
     */
    private function assertCanUse(string $site, ?Storefront $storefront, ?User $by = null): void
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['ai' => 'AI writing is not switched on for this site.']);
        }
        // Beyond the allowance, AI credits earned for ideas and problems pay for each use (Sprint 35.2).
        if ($this->used($site) >= $this->allowance($storefront) && ($by === null || app(Rewards::class)->balance($by) < 1)) {
            throw ValidationException::withMessages(['ai' => "You have used this month's AI allowance for your website. It resets on the 1st, or AI credits can pay for more."]);
        }
    }

    private function run(callable $call): AiResult
    {
        try {
            /** @var AiResult $result */
            $result = $call();
            $result->json();

            return $result;
        } catch (AiException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
    }

    private function log(string $site, ?Storefront $storefront, User $by, string $kind, AiResult $result): void
    {
        if ($this->used($site) >= $this->allowance($storefront)) {
            app(Rewards::class)->spend($by, 'Website AI: '.$kind);
        }
        DB::table('site_ai_uses')->insert([
            'site' => $site,
            'agency_id' => $storefront?->agency_id,
            'user_id' => $by->id,
            'kind' => $kind,
            'model' => Str::limit($result->model, 120, ''),
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'created_at' => now(),
        ]);
    }
}
