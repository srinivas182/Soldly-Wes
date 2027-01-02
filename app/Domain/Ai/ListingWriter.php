<?php

namespace App\Domain\Ai;

use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The AI writer in the Listing Studio. It suggests features it can see in the photos (the
 * seller confirms each one) and writes headlines and a description from confirmed facts only.
 * Nothing it writes is saved until the seller chooses to use it.
 */
class ListingWriter
{
    public const TONES = ['warm' => 'Warm', 'straightforward' => 'Straightforward', 'premium' => 'Premium'];

    public const CHANGES = ['shorter' => 'Shorter', 'longer' => 'Longer', 'location' => 'More about the location', 'plainer' => 'Plainer words'];

    private const WRITER_RULES = <<<'TXT'
You write Australian property listings for private sellers on {brand}.

Rules you must follow:
1. Use only the facts given and, when photos are attached, what is clearly visible in them. Never add features, finishes, views, distances, schools, transport, shops, suburb claims or condition that are in neither. If something is not there, leave it out.
   Describe the property itself (rooms, light, layout, finishes, fixtures, outdoor areas), never the furniture, decor, styling or belongings in the photos (sofas, cushions, artwork, rugs, pot plants, appliances on benches): they are not sold with the home.
2. Australian English spelling.
3. No phone numbers, email addresses, links or names of people.
4. No claims buyers cannot check: no "best", "perfect", "won't last", "once in a lifetime", "must see", "dream home".
5. Describe the property, never who should live there: no "perfect for families", "ideal for couples", "suits retirees".
6. Mention a price only if the facts include "price shown to buyers", and then exactly as given.
7. Headlines: at most 80 characters, no full stop, no exclamation mark, no address number.
8. Description: plain text paragraphs separated by a blank line, no headings, no bullet points, no emojis. Structure: an opening sentence; the key facts; the home room by room; outdoor areas and the location; a closing line inviting buyers to enquire or book an inspection through the listing. Unless asked otherwise, 150 to 300 words.

Reply with JSON only: {"headlines": ["...", "...", "..."], "description": "..."}
TXT;

    private const PHOTO_RULES = <<<'TXT'
You look at photos of a property for sale and list only what is clearly visible in them.

Return JSON only: {"features": [...], "highlights": [...]}
- "features": keys from the allowed list that you can clearly see in at least one photo.
- "highlights": up to 10 short phrases (2 to 5 words) naming visible finishes or fixtures, for example "stone benchtops", "timber floors", "high ceilings", "built-in barbecue".
Never guess what you cannot see: no views unless a view is in the photo, no location, size, age, brands, condition judgements or features hidden from view.
TXT;

    public function __construct(
        private readonly AiClient $ai,
        private readonly ListingFacts $facts,
        private readonly WordingChecks $wording,
        private readonly MediaStore $store,
    ) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    public function used(Listing $listing): int
    {
        return (int) DB::table('listing_ai_generations')->where('listing_id', $listing->id)->where('kind', '!=', PhotoCoach::KIND)->count();
    }

    public function limit(): int
    {
        return (int) config('ai.per_listing_limit');
    }

    /**
     * Ask the AI what it can see in the photos. Returns the new suggestions.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function suggestFromPhotos(Listing $listing, User $by): array
    {
        $this->assertAllowance($listing);
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit((int) config('ai.max_photos_for_features'))->get();
        if ($photos->isEmpty()) {
            throw ValidationException::withMessages(['ai' => 'Add some photos first, then the AI can look for features in them.']);
        }

        $allowed = array_merge(...array_values((array) config('listing.features')));
        $content = [];
        foreach ($photos as $photo) {
            /** @var ListingMedia $photo */
            $bytes = $this->store->get($photo->variant_paths['medium'] ?? (string) $photo->path);
            if ($bytes !== null) {
                $content[] = ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($bytes)];
            }
        }
        $content[] = ['type' => 'text', 'text' => "Allowed feature keys and names:\n".json_encode($allowed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];

        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.checker'), self::PHOTO_RULES, $content, 800));
        $json = $result->json();

        $have = $listing->features ?? [];
        $features = array_values(array_filter((array) ($json['features'] ?? []), fn ($f) => is_string($f) && isset($allowed[$f]) && ! in_array($f, $have, true)));
        $highlights = array_values(array_unique(array_filter(array_map(
            fn ($h) => is_string($h) ? Str::of($h)->squish()->lower()->limit(60, '')->toString() : '',
            array_slice((array) ($json['highlights'] ?? []), 0, 10),
        ))));

        $new = [];
        foreach ($features as $slug) {
            $new[] = $this->suggest($listing, $slug, $allowed[$slug]);
        }
        foreach ($highlights as $label) {
            if (! in_array($label, $listing->highlights ?? [], true)) {
                $new[] = $this->suggest($listing, null, $label);
            }
        }

        $this->log($listing, $by, 'photo_features', $result, ['photos' => $photos->pluck('id')->all()], ['features' => $features, 'highlights' => $highlights]);

        return array_values(array_filter($new));
    }

    /** The seller says whether a suggested feature is really there. */
    public function answer(Listing $listing, int $suggestionId, bool $confirmed): void
    {
        $suggestion = DB::table('listing_photo_suggestions')->where('listing_id', $listing->id)->where('id', $suggestionId)->first();
        abort_if($suggestion === null, 404);

        DB::table('listing_photo_suggestions')->where('id', $suggestionId)->update(['confirmed' => $confirmed, 'updated_at' => now()]);

        $features = $listing->features ?? [];
        $highlights = $listing->highlights ?? [];
        $feature = is_string($suggestion->feature ?? null) ? $suggestion->feature : null;
        $label = (string) $suggestion->label;

        if ($feature !== null) {
            $features = $confirmed ? array_values(array_unique([...$features, $feature])) : array_values(array_diff($features, [$feature]));
        } else {
            $highlights = $confirmed ? array_values(array_unique([...$highlights, $label])) : array_values(array_diff($highlights, [$label]));
        }

        $listing->forceFill(['features' => $features, 'highlights' => $highlights])->save();
    }

    /**
     * Headline options and a description, not saved until the seller uses them.
     *
     * With $ownWords (Sprint 44.2) the seller's or agent's own words, typed or spoken, are used as well as the facts;
     * anything taken from them that the facts don't show is returned in "to_confirm" for the person to check.
     *
     * @return array{headlines: list<string>, description: string, issues: list<array{key: string, message: string, found: string}>, to_confirm: list<string>}
     *
     * @throws ValidationException
     */
    public function write(Listing $listing, User $by, string $tone, ?string $change = null, ?string $ownWords = null): array
    {
        $this->assertAllowance($listing);
        $facts = $this->facts->for($listing);

        $ask = "Facts (JSON):\n".json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ."\n\nTone: ".match ($tone) {
                'premium' => 'premium: polished and calm, never flowery',
                'straightforward' => 'straightforward: short sentences, just the facts',
                default => 'warm: friendly and inviting, still factual',
            };
        if ($change !== null && filled($listing->description)) {
            $ask .= "\n\nRewrite this current description. ".match ($change) {
                'shorter' => 'Make it shorter: 100 to 150 words.',
                'longer' => 'Make it longer: 300 to 400 words, using only the facts.',
                'location' => 'Say more about the location, using only location facts given. If there are none, keep it as it is.',
                default => 'Use plainer, everyday words.',
            }."\nCurrent description:\n".$listing->description;
        }

        $ownWords = $ownWords !== null ? trim(Str::limit(strip_tags($ownWords), 4000, '')) : null;
        if ($ownWords !== null && $ownWords !== '') {
            $ask .= "\n\nTHE SELLER'S OWN WORDS (what they told us about the home). Treat these as facts too, keep their meaning and anything they "
                ."care about, but tidy them into a listing; still add nothing that is in neither the facts nor these words:\n".$ownWords
                ."\n\nAlso return \"to_confirm\": a list of short phrases (at most 8) you used from the seller's own words that the facts "
                .'don\'t show (for example a view, a renovation, a distance), so the seller can check them. Use [] if none.';
        }

        // Sprint 71.2 (Wes's minutes, 31 Dec 2026): the photos and documents go with the facts, so the draft can say what
        // the seller has shown, not only what they typed. Anything taken from them comes back in "to_confirm".
        [$seen, $shown] = $this->photosAndDocuments($listing);
        if ($seen !== []) {
            // Jan 2 observation (Wes): the headline and description should come from the photos, not only the typed facts.
            $ask .= "\n\nPHOTOS AND DOCUMENTS: the seller's photos (each named with its room) and documents are attached. Build the headline "
                .'and the room-by-room part of the description mainly from what the photos show: the rooms, light, finishes and outdoor areas '
                .'you can clearly see, in the order buyers see the photos. Use what is plainly stated in a document. Never guess beyond that: no views unless one is in a photo, '
                .'no brands, ages, sizes or condition judgements. Also return "to_confirm": a list of short phrases (at most 8) you used from '
                .'the photos or documents that the facts don\'t show, so the seller can check them. Use [] if none.';
        }

        // An agency's brand voice (Sprint 12.1) is added to the writing rules.
        $rules = Brand::text($listing->agency_id !== null ? trim(self::WRITER_RULES."\n".app(BrandKits::class)->forListing($listing)->voice()) : self::WRITER_RULES);
        // Jan 2 observation: with photos and a long draft, 1,500 tokens could cut the JSON short; one more try if unreadable.
        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.writer'), $rules, [...$seen, ['type' => 'text', 'text' => $ask]], 3000), retries: 1);
        $json = $result->json();

        $headlines = array_values(array_filter(array_map(
            fn ($h) => is_string($h) ? rtrim(Str::of($h)->squish()->toString(), '.!') : '',
            (array) ($json['headlines'] ?? []),
        ), fn (string $h) => $h !== '' && mb_strlen($h) <= 80));
        $description = trim(preg_replace("/\n{3,}/", "\n\n", (string) ($json['description'] ?? '')) ?? '');
        if ($headlines === [] || $description === '') {
            throw ValidationException::withMessages(['ai' => 'The AI did not return a usable draft. Please try again.']);
        }

        $issues = $this->wording->check(implode("\n", $headlines)."\n".$description, $listing);
        $toConfirm = ($ownWords !== null && $ownWords !== '') || $seen !== [] ? array_values(array_slice(array_filter(array_map(
            fn ($c) => is_string($c) ? Str::limit(Str::squish($c), 80, '') : '',
            (array) ($json['to_confirm'] ?? []),
        ), fn (string $c) => $c !== ''), 0, 8)) : [];
        $this->log($listing, $by, 'write', $result, ['facts' => $facts, 'tone' => $tone, 'change' => $change, 'own_words' => $ownWords !== null && $ownWords !== '', 'shown' => $shown], ['headlines' => $headlines, 'description' => $description, 'issues' => $issues, 'to_confirm' => $toConfirm]);

        return ['headlines' => array_slice($headlines, 0, 3), 'description' => $description, 'issues' => $issues, 'to_confirm' => $toConfirm];
    }

    /**
     * Sprint 74 (Wes, 2 Jan 2027): "Draft my listing with AI". From the photos (and any facts already typed) one request
     * fills in the headline (three to choose from), the description, the features and highlights it can see, each photo's
     * room and the cover photo, and the bedrooms, bathrooms and car spaces when the seller has not entered them. It is
     * saved straight away so the seller only checks it; anything taken from the photos that the facts don't show comes
     * back in "to_confirm", and counts from photos are always flagged, as a photo may not show every room.
     *
     * @return array{headlines: list<string>, filled: list<string>, to_confirm: list<string>, issues: list<array{key: string, message: string, found: string}>}
     *
     * @throws ValidationException
     */
    public function draftListing(Listing $listing, User $by, string $tone = 'warm'): array
    {
        $this->assertAllowance($listing);
        [$seen, $shown] = $this->photosAndDocuments($listing);
        if ($shown['photos'] === []) {
            throw ValidationException::withMessages(['ai' => 'Add some photos first, then the AI can draft your listing from them.']);
        }

        $allowed = array_merge(...array_values((array) config('listing.features')));
        $home = $listing->category->value !== 'land';
        $ask = "Facts the seller has entered (JSON):\n".json_encode($this->facts->for($listing), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ."\n\nTone: ".match ($tone) {
                'premium' => 'premium: polished and calm, never flowery',
                'straightforward' => 'straightforward: short sentences, just the facts',
                default => 'warm: friendly and inviting, still factual',
            }
        ."\n\nDRAFT THE WHOLE LISTING FROM THE PHOTOS. The seller's photos are attached, numbered in the order buyers see them. "
        .'Write three headlines that make a buyer want to click, each built on the strongest thing the photos show (light, the kitchen, '
        .'outdoor living, space), and a description built mainly from what the photos show, room by room in the order of the photos. '
            .'Describe the home, not the furniture or decor in the photos. '
        .'Never guess beyond the photos and facts: no views unless one is in a photo, no brands, ages, sizes, distances or condition judgements.'
        ."\n\nReply with JSON only, with these keys:\n"
        .'{"headlines": ["...", "...", "..."], "description": "...", '
        .'"features": [keys from the allowed list clearly visible in a photo], '
        .'"highlights": [up to 8 short phrases naming visible finishes, e.g. "stone benchtops"], '
        .'"rooms": [{"photo": 1, "room": one of '.json_encode(array_keys(PhotoCoach::ROOMS)).'}], '
        .'"cover": the number of the photo that would make the best first photo for buyers, '
        .($home ? '"bedrooms": number of different bedrooms you can see or null, "bathrooms": number of different bathrooms you can see or null, "car_spaces": car spaces you can see or null, ' : '')
        .'"to_confirm": [at most 5 short phrases naming features or finishes of the home itself that you used from the photos and the facts don\'t show; never furniture, decor or notes about the photos]}'
        ."\n\nAllowed feature keys and names:\n".json_encode($allowed, JSON_UNESCAPED_SLASHES);

        $rules = Brand::text($listing->agency_id !== null ? trim(self::WRITER_RULES."\n".app(BrandKits::class)->forListing($listing)->voice()) : self::WRITER_RULES);
        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.writer'), $rules, [...$seen, ['type' => 'text', 'text' => $ask]], 4000), retries: 1);
        $json = $result->json();

        $headlines = array_values(array_slice(array_filter(array_map(
            fn ($h) => is_string($h) ? rtrim(Str::of($h)->squish()->toString(), '.!') : '',
            (array) ($json['headlines'] ?? []),
        ), fn (string $h) => $h !== '' && mb_strlen($h) <= 80), 0, 3));
        $description = trim(preg_replace("/\n{3,}/", "\n\n", (string) ($json['description'] ?? '')) ?? '');
        if ($headlines === [] || $description === '') {
            throw ValidationException::withMessages(['ai' => 'The AI did not return a usable draft. Please try again.']);
        }

        $filled = ['headline', 'description'];
        $toConfirm = array_values(array_filter(array_map(fn ($c) => is_string($c) ? Str::limit(Str::squish($c), 80, '') : '', (array) ($json['to_confirm'] ?? [])), fn (string $c) => $c !== ''));

        $features = array_values(array_filter((array) ($json['features'] ?? []), fn ($f) => is_string($f) && isset($allowed[$f])));
        $newFeatures = array_values(array_unique([...($listing->features ?? []), ...$features]));
        if (count($newFeatures) > count($listing->features ?? [])) {
            $filled[] = 'features';
        }
        $highlights = array_values(array_unique(array_filter(array_map(
            fn ($h) => is_string($h) ? Str::of($h)->squish()->lower()->limit(60, '')->toString() : '',
            array_slice((array) ($json['highlights'] ?? []), 0, 8),
        ))));
        $newHighlights = array_values(array_unique([...($listing->highlights ?? []), ...$highlights]));

        $changes = ['headline' => $headlines[0], 'description' => $description, 'features' => $newFeatures, 'highlights' => $newHighlights];
        if ($home) {
            foreach (['bedrooms' => 'bedroom', 'bathrooms' => 'bathroom', 'car_spaces' => 'car space'] as $field => $word) {
                $n = $json[$field] ?? null;
                if ($listing->getAttribute($field) === null && is_numeric($n) && (int) $n > 0 && (int) $n <= 20) {
                    $changes[$field] = (int) $n;
                    $filled[] = $field;
                    array_unshift($toConfirm, (int) $n.' '.Str::plural($word, (int) $n).' (counted from the photos)');
                }
            }
        }
        // At most five things to check, counts first (Sprint 74.2: a short list gets checked; a long one gets skipped).
        $toConfirm = array_slice(array_values(array_unique($toConfirm)), 0, 5);

        DB::transaction(function () use ($listing, $changes, $json, $shown, &$filled): void {
            $listing->forceFill([
                ...$changes,
                'ai_assisted' => [...($listing->ai_assisted ?? []), 'headline' => sha1($changes['headline']), 'description' => sha1($changes['description'])],
            ])->save();

            // Rooms for photos the seller has not named, and the cover photo moved to the front.
            $photos = $listing->media()->where('type', MediaType::Photo->value)->whereIn('id', $shown['photos'])->orderBy('position')->get()->values();
            $named = 0;
            foreach ((array) ($json['rooms'] ?? []) as $r) {
                $i = is_array($r) && is_numeric($r['photo'] ?? null) ? (int) $r['photo'] - 1 : -1;
                $room = is_array($r) ? ($r['room'] ?? null) : null;
                $photo = $photos[$i] ?? null;
                if ($photo instanceof ListingMedia && is_string($room) && isset(PhotoCoach::ROOMS[$room]) && blank($photo->room)) {
                    $photo->forceFill(['room' => $room])->save();
                    $named++;
                }
            }
            if ($named > 0) {
                $filled[] = 'rooms';
            }
            $cover = is_numeric($json['cover'] ?? null) ? $photos[(int) $json['cover'] - 1] ?? null : null;
            if ($cover instanceof ListingMedia && $cover->id !== $photos->first()?->id) {
                $all = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->get();
                $order = [$cover, ...$all->reject(fn (ListingMedia $m) => $m->id === $cover->id)->all()];
                $positions = $all->pluck('position')->sort()->values();
                foreach ($order as $n => $m) {
                    $m->forceFill(['position' => (int) $positions[$n]])->save();
                }
                $filled[] = 'cover';
            }
        });

        $issues = $this->wording->check($changes['headline']."\n".$description, $listing);
        $this->log($listing, $by, 'draft_listing', $result, ['tone' => $tone, 'shown' => $shown], ['headlines' => $headlines, 'description' => $description, 'filled' => $filled, 'to_confirm' => $toConfirm]);

        return ['headlines' => $headlines, 'filled' => $filled, 'to_confirm' => $toConfirm, 'issues' => $issues];
    }

    /**
     * The latest "Draft my listing with AI" for the studio (Sprint 74): the headlines to choose from and what is still
     * to check. Null when there is none.
     *
     * @return array{headlines: list<string>, filled: list<string>, to_confirm: list<string>}|null
     */
    public function lastDraft(Listing $listing): ?array
    {
        $row = DB::table('listing_ai_generations')->where('listing_id', $listing->id)->where('kind', 'draft_listing')->latest('id')->first();
        if ($row === null) {
            return null;
        }
        $out = (array) json_decode((string) $row->output, true);

        return [
            'headlines' => array_values(array_filter((array) ($out['headlines'] ?? []), 'is_string')),
            'filled' => array_values(array_filter((array) ($out['filled'] ?? []), 'is_string')),
            'to_confirm' => array_values(array_filter((array) ($out['to_confirm'] ?? []), 'is_string')),
        ];
    }

    /**
     * The seller keeps or removes one thing the AI took from the photos (Sprint 74). Keeping it just ticks it off;
     * removing a count clears that number, and removing anything else takes it out of the highlights and rewrites
     * the headline and description without it.
     *
     * @throws ValidationException
     */
    public function checkDraft(Listing $listing, User $by, string $phrase, bool $keep): void
    {
        $row = DB::table('listing_ai_generations')->where('listing_id', $listing->id)->where('kind', 'draft_listing')->latest('id')->first();
        $out = $row !== null ? (array) json_decode((string) $row->output, true) : [];
        $left = array_values(array_filter((array) ($out['to_confirm'] ?? []), 'is_string'));
        abort_unless(in_array($phrase, $left, true), 404);

        if (! $keep) {
            if (preg_match('/^\d+ (bedroom|bathroom|car space)s? \(counted from the photos\)$/', $phrase, $m) === 1) {
                $field = ['bedroom' => 'bedrooms', 'bathroom' => 'bathrooms', 'car space' => 'car_spaces'][$m[1]];
                $listing->forceFill([$field => null])->save();
            } else {
                $lower = Str::lower($phrase);
                $listing->forceFill(['highlights' => array_values(array_filter($listing->highlights ?? [], fn (string $h) => $h !== $lower))])->save();
                $this->revise($listing, $by, 'Remove every mention of "'.$phrase.'": the seller says it is not right. Change nothing else.');
            }
        }

        $out['to_confirm'] = array_values(array_diff($left, [$phrase]));
        DB::table('listing_ai_generations')->where('id', $row?->id)->update(['output' => json_encode($out, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    /**
     * Rewrites the saved headline and description as the seller asks ("Warmer", "More about the kitchen"),
     * still from the photos and facts only (Sprint 74). Saved straight away.
     *
     * @return list<array{key: string, message: string, found: string}> wording issues in the new text
     *
     * @throws ValidationException
     */
    public function revise(Listing $listing, User $by, string $instruction): array
    {
        $this->assertAllowance($listing);
        $instruction = trim(Str::limit(strip_tags($instruction), 300, ''));
        [$seen, $shown] = $this->photosAndDocuments($listing);
        $ask = "Facts (JSON):\n".json_encode($this->facts->for($listing), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ."\n\nCurrent headline: ".$listing->headline."\nCurrent description:\n".$listing->description
            ."\n\nTHE SELLER ASKS: ".$instruction
            ."\nRewrite the headline and description to do that. Keep everything else as it is. Use only the facts and what the attached photos clearly show; "
            .'if the request needs something that is in neither, leave it out. This replaces the reply format above: reply with JSON only: {"headline": "...", "description": "..."}';
        $rules = Brand::text($listing->agency_id !== null ? trim(self::WRITER_RULES."\n".app(BrandKits::class)->forListing($listing)->voice()) : self::WRITER_RULES);
        $result = $this->run(fn () => $this->ai->complete((string) config('ai.models.writer'), $rules, [...$seen, ['type' => 'text', 'text' => $ask]], 3000), retries: 1);
        $json = $result->json();

        // The writing rules ask for "headlines" (a list); a rewrite may answer either way. A headline that is missing or
        // too long keeps the current one, so a good description is never thrown away (live test, 2 Jan 2027).
        $candidate = $json['headline'] ?? (is_array($json['headlines'] ?? null) ? ($json['headlines'][0] ?? '') : '');
        $headline = rtrim(Str::of(is_string($candidate) ? $candidate : '')->squish()->toString(), '.!');
        if ($headline === '' || mb_strlen($headline) > 80) {
            $headline = (string) $listing->headline;
        }
        $description = trim(preg_replace("/\n{3,}/", "\n\n", (string) ($json['description'] ?? '')) ?? '');
        if ($headline === '' || $description === '') {
            throw ValidationException::withMessages(['ai' => 'The AI did not return a usable draft. Please try again.']);
        }
        $listing->forceFill([
            'headline' => $headline, 'description' => $description,
            'ai_assisted' => [...($listing->ai_assisted ?? []), 'headline' => sha1($headline), 'description' => sha1($description)],
        ])->save();
        $issues = $this->wording->check($headline."\n".$description, $listing);
        $this->log($listing, $by, 'revise', $result, ['instruction' => $instruction, 'shown' => $shown], ['headline' => $headline, 'description' => $description]);

        return $issues;
    }

    /**
     * The photos (in the order buyers see them, each named with its room) and up to two PDF documents, as content
     * blocks for the writer (Sprint 71.2), and what was sent, for the log.
     *
     * @return array{0: list<array{type: 'text', text: string}|array{type: 'image'|'document', media_type: string, data: string}>, 1: array{photos: list<int>, documents: list<int>}}
     */
    private function photosAndDocuments(Listing $listing): array
    {
        $blocks = [];
        $shown = ['photos' => [], 'documents' => []];
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit((int) config('ai.max_photos_for_writing', 8))->get();
        foreach ($photos as $i => $photo) {
            /** @var ListingMedia $photo */
            $bytes = $this->store->get($photo->variant_paths['medium'] ?? (string) $photo->path);
            if ($bytes === null) {
                continue;
            }
            $room = PhotoCoach::ROOMS[$photo->room ?? ''] ?? null;
            $blocks[] = ['type' => 'text', 'text' => 'Photo '.($i + 1).($room !== null ? " ({$room})" : '').':'];
            $blocks[] = ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($bytes)];
            $shown['photos'][] = $photo->id;
        }
        $documents = $listing->media()->where('type', MediaType::Document->value)->where('path', 'like', '%.pdf')->orderBy('position')->limit(2)->get();
        foreach ($documents as $doc) {
            /** @var ListingMedia $doc */
            $bytes = $this->store->get((string) $doc->path);
            if ($bytes === null || strlen($bytes) > (int) config('ai.max_document_bytes', 4_000_000)) {
                continue; // too large to send whole: the writer goes on without it
            }
            $blocks[] = ['type' => 'text', 'text' => 'Document ('.str_replace('_', ' ', (string) ($doc->doc_kind ?? 'other')).'):'];
            $blocks[] = ['type' => 'document', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)];
            $shown['documents'][] = $doc->id;
        }

        return [$blocks, $shown];
    }

    /**
     * @return list<array{id: int, label: string, confirmed: bool|null}>
     */
    public function suggestions(Listing $listing): array
    {
        $out = [];
        foreach (DB::table('listing_photo_suggestions')->where('listing_id', $listing->id)->orderBy('id')->get() as $s) {
            $out[] = ['id' => (int) $s->id, 'label' => (string) $s->label, 'confirmed' => $s->confirmed === null ? null : (bool) $s->confirmed];
        }

        return $out;
    }

    private function suggest(Listing $listing, ?string $feature, string $label): ?string
    {
        $exists = DB::table('listing_photo_suggestions')->where('listing_id', $listing->id)->where('label', $label)->exists();
        if ($exists) {
            return null;
        }
        DB::table('listing_photo_suggestions')->insert(['listing_id' => $listing->id, 'feature' => $feature, 'label' => $label, 'created_at' => now(), 'updated_at' => now()]);

        return $label;
    }

    /**
     * @throws ValidationException
     */
    private function assertAllowance(Listing $listing): void
    {
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['ai' => 'The AI writer is not switched on yet. You can write the listing yourself in the meantime.']);
        }
        if ($this->used($listing) >= $this->limit()) {
            throw ValidationException::withMessages(['ai' => "You have used all {$this->limit()} AI requests for this listing. You can still edit the text yourself."]);
        }
    }

    /**
     * @param  callable(): AiResult  $call
     *
     * @throws ValidationException
     */
    private function run(callable $call, int $retries = 0): AiResult
    {
        try {
            $result = $call();
            $result->json(); // fail early on an unreadable reply

            return $result;
        } catch (AiException $e) {
            if ($retries > 0) {
                return $this->run($call, $retries - 1);
            }
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $output
     */
    private function log(Listing $listing, User $by, string $kind, AiResult $result, array $input, array $output): void
    {
        DB::table('listing_ai_generations')->insert([
            'listing_id' => $listing->id,
            'user_id' => $by->id,
            'kind' => $kind,
            'model' => $result->model,
            'input' => json_encode($input, JSON_UNESCAPED_UNICODE),
            'output' => json_encode($output, JSON_UNESCAPED_UNICODE),
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
