<?php

namespace App\Domain\Listing\Translations;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Listings in other languages (Sprint 18.5): Simplified Chinese first, then Vietnamese, Hindi and
 * Korean. AI (the provider set in Admin › Integrations) drafts the translation; the agent checks and approves
 * it; only approved text is shown on the property page and sent to overseas portals.
 */
class ListingTranslations
{
    public const LOCALES = [
        'zh-Hans' => ['name' => 'Simplified Chinese', 'native' => '简体中文'],
        'vi' => ['name' => 'Vietnamese', 'native' => 'Tiếng Việt'],
        'hi' => ['name' => 'Hindi', 'native' => 'हिन्दी'],
        'ko' => ['name' => 'Korean', 'native' => '한국어'],
    ];

    private const RULES = 'You translate Australian property listings. Translate the headline and description into %s. Keep every fact, number, address and name exactly; '
        .'do not add, remove or soften anything; keep paragraph breaks; use natural, plain wording a buyer would read; keep Australian terms (strata, body corporate, '
        .'land size in square metres) with a short explanation in brackets the first time if needed. Reply only with JSON: {"headline": "...", "description": "..."}.';

    public function __construct(private readonly AiClient $ai, private readonly AuditLogger $audit) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** A fresh AI draft for one language, replacing any earlier draft (approved text stays until replaced). */
    public function translate(Listing $listing, string $locale, User $by): ListingTranslation
    {
        if (! isset(self::LOCALES[$locale])) {
            throw ValidationException::withMessages(['locale' => 'Choose a language.']);
        }
        if (blank($listing->description)) {
            throw ValidationException::withMessages(['locale' => 'Write the description in English first.']);
        }
        $key = 'translations:'.$listing->id.':'.now()->toDateString();
        if ((int) Cache::get($key, 0) >= (int) config('ai.translations_per_day', 20)) {
            throw ValidationException::withMessages(['locale' => 'That\'s enough translations for this listing today. Try again tomorrow.']);
        }
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->endOfDay());
        try {
            $result = $this->ai->complete((string) config('ai.models.writer'), sprintf(self::RULES, self::LOCALES[$locale]['name']), [['type' => 'text',
                'text' => json_encode(['headline' => (string) $listing->headline, 'description' => (string) $listing->description], JSON_UNESCAPED_UNICODE) ?: '{}']], 3000);
            $json = $result->json();
        } catch (AiException) {
            throw ValidationException::withMessages(['locale' => 'Translation isn\'t available right now. Please try again soon.']);
        }
        $description = trim((string) ($json['description'] ?? ''));
        if ($description === '') {
            throw ValidationException::withMessages(['locale' => 'The translation came back empty. Please try again.']);
        }
        $translation = ListingTranslation::query()->updateOrCreate(['listing_id' => $listing->id, 'locale' => $locale], [
            'headline' => mb_substr(trim((string) ($json['headline'] ?? '')), 0, 200) ?: null, 'description' => $description, 'status' => 'draft', 'machine' => true,
            'approved_by' => null, 'approved_at' => null,
        ]);
        $this->audit->log('listing.translated', $listing, [], ['locale' => $locale], $by);

        return $translation;
    }

    /** The agent's checked text, approved for buyers and portals. */
    public function approve(Listing $listing, string $locale, ?string $headline, string $description, User $by): ListingTranslation
    {
        $translation = ListingTranslation::query()->where('listing_id', $listing->id)->where('locale', $locale)->firstOrFail();
        $translation->forceFill(['headline' => filled($headline) ? trim((string) $headline) : null, 'description' => trim($description), 'status' => 'approved',
            'approved_by' => $by->id, 'approved_at' => now()])->save();
        $this->audit->log('listing.translation_approved', $listing, [], ['locale' => $locale], $by);

        return $translation;
    }

    public function remove(Listing $listing, string $locale, User $by): void
    {
        ListingTranslation::query()->where('listing_id', $listing->id)->where('locale', $locale)->delete();
        $this->audit->log('listing.translation_removed', $listing, [], ['locale' => $locale], $by);
    }

    /** @return array<string, array{headline: string|null, description: string}> approved translations by locale */
    public function approved(Listing $listing): array
    {
        $out = [];
        foreach (ListingTranslation::query()->where('listing_id', $listing->id)->where('status', 'approved')->get() as $t) {
            $out[$t->locale] = ['headline' => $t->headline, 'description' => (string) $t->description];
        }

        return $out;
    }
}
