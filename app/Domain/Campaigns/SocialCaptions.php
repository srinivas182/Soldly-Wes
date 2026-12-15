<?php

namespace App\Domain\Campaigns;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\WordingChecks;
use App\Domain\Brand\BrandKits;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Templates\MarketingData;
use App\Support\Brand;
use Illuminate\Support\Str;
use Throwable;

/**
 * Social captions written for each platform (Sprint 46.1): Facebook (friendly), Instagram (short, line breaks, a few
 * local hashtags), LinkedIn (professional, no emoji), a short SMS line and alt text for the image. Only the listing's
 * facts, price only as shown; the wording checks flag anything risky before approval. Plain fallbacks without AI.
 */
class SocialCaptions
{
    public const TONES = ['warm' => 'Warm', 'premium' => 'Premium', 'straightforward' => 'Straightforward'];

    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'];

    private const RULES = <<<'TXT'
You write social media posts for an Australian real estate agency on {brand}, one for each platform, about one property.
Rules: use only the facts given; never invent features, views, distances, condition or claims; state a price only exactly as given, or not at all; Australian English; no phone numbers or email addresses.
- facebook: 2 to 4 short sentences, friendly, at most 2 emojis, then the link on its own line.
- instagram: 1 to 3 short lines with line breaks, at most 2 emojis, the link is NOT included (say "Link in bio"), then up to 5 hashtags about the suburb, state and real estate (no other topics).
- linkedin: 2 to 3 professional sentences, no emojis, no hashtags, then the link on its own line.
- sms: one line under 140 characters with the link.
- alt_text: a plain description of the cover photo for screen readers, under 120 characters, from the facts only (for example "Front of a three-bedroom brick house in Manly").
Reply with JSON only: {"facebook": "...", "instagram": "...", "linkedin": "...", "sms": "...", "alt_text": "..."}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly MarketingData $data, private readonly BrandKits $brands, private readonly WordingChecks $wording) {}

    /**
     * @return array{facebook: string, instagram: string, linkedin: string, sms: string, alt_text: string, tone: string, ai: bool}
     */
    public function write(Listing $listing, string $moment, string $tone = 'warm'): array
    {
        $tone = array_key_exists($tone, self::TONES) ? $tone : 'warm';
        $plain = $this->plain($listing, $moment);
        if (! $this->ai->available()) {
            return [...$plain, 'tone' => $tone, 'ai' => false];
        }
        $l = $this->data->for($listing)['listing'];
        $facts = 'Moment: '.(Campaign::MOMENTS[$moment] ?? $moment).". Suburb: {$l['suburb']}. State: ".strtoupper((string) $listing->state).". Headline: {$l['headline']}. Facts: "
            .implode(', ', $l['facts']).". Price shown: {$l['price']}. Link: ".($moment === 'sold' ? $l['estimate_url'] : $l['url']).'. Tone: '.self::TONES[$tone].'.';
        try {
            $json = $this->ai->complete((string) config('ai.models.writer'), trim(Brand::text(self::RULES)."\n".$this->brands->forListing($listing)->voice()), [['type' => 'text', 'text' => $facts]], 900)->json();
        } catch (Throwable) {
            return [...$plain, 'tone' => $tone, 'ai' => false];
        }
        $out = [];
        foreach (['facebook' => 1500, 'instagram' => 2000, 'linkedin' => 1500, 'sms' => 160, 'alt_text' => 120] as $key => $max) {
            $text = is_string($json[$key] ?? null) ? trim($json[$key]) : '';
            $out[$key] = $text !== '' && mb_strlen($text) <= $max && WordingChecks::contactDetails($text) === [] ? $text : $plain[$key];
        }
        $out['instagram'] = $this->cleanHashtags($out['instagram']);

        return [...$out, 'tone' => $tone, 'ai' => true];
    }

    /**
     * Problems in each caption, from the listing wording checks (claims, price rules, contact details).
     *
     * @param  array<string, mixed>  $captions
     * @return array<string, list<array{key: string, message: string, found: string}>>
     */
    public function issues(Listing $listing, array $captions): array
    {
        $out = [];
        foreach (array_keys(self::PLATFORMS) as $p) {
            $found = $this->wording->check(is_string($captions[$p] ?? null) ? $captions[$p] : '', $listing);
            if ($found !== []) {
                $out[$p] = $found;
            }
        }

        return $out;
    }

    /** @return array{facebook: string, instagram: string, linkedin: string, sms: string, alt_text: string} */
    public function plain(Listing $listing, string $moment): array
    {
        $l = $this->data->for($listing)['listing'];
        $link = $moment === 'sold' ? $l['estimate_url'] : $l['url'];
        $lead = match ($moment) {
            'sold' => "Just sold in {$l['suburb']}.".($l['price'] !== 'Sold' ? " {$l['price']}." : '').' Thinking of selling? See what your home is worth.',
            'under_offer' => "Under offer in {$l['suburb']}: {$l['headline']}.",
            'price_update' => "New price in {$l['suburb']}: {$l['headline']}. {$l['price']}.",
            'open_home' => "Open home in {$l['suburb']}: {$l['headline']}. See the times and every photo.",
            default => "Just listed in {$l['suburb']}: {$l['headline']}. ".implode(' · ', $l['facts']).". {$l['price']}.",
        };
        $tags = $this->hashtags((string) $l['suburb'], (string) $listing->state);

        return [
            'facebook' => $lead."\n".$link,
            'instagram' => $lead."\nLink in bio.\n\n".$tags,
            'linkedin' => $lead."\n".$link,
            'sms' => Str::limit(Str::before($lead, '.').'. '.$link, 160, ''),
            'alt_text' => Str::limit(trim(implode(' ', array_filter([$l['facts'][0] ?? null, 'home in', $l['suburb']]))), 120, ''),
        ];
    }

    private function hashtags(string $suburb, string $state): string
    {
        $s = preg_replace('/[^A-Za-z0-9]/', '', ucwords(strtolower($suburb))) ?? '';
        $st = strtoupper($state);

        return trim(implode(' ', array_filter(['#'.$s.'RealEstate', '#'.$s, $st !== '' ? '#'.$st.'RealEstate' : null, '#ForSale'])));
    }

    /** At most 5 hashtags, letters and digits only. */
    private function cleanHashtags(string $text): string
    {
        $seen = 0;

        return (string) preg_replace_callback('/#([^\s#]+)/u', function (array $m) use (&$seen): string {
            $tag = preg_replace('/[^\p{L}\p{N}_]/u', '', $m[1]) ?? '';
            if ($tag === '' || ++$seen > 5) {
                return '';
            }

            return '#'.$tag;
        }, $text);
    }
}
