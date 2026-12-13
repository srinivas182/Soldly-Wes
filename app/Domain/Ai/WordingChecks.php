<?php

namespace App\Domain\Ai;

use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Support\Brand;

/**
 * Plain rules applied to every headline and description, whoever wrote them: contact details,
 * claims buyers cannot check, wording about who should live there, and price wording that does
 * not match how the price is shown.
 */
class WordingChecks
{
    private const CLAIMS = '/\b(best|perfect|unbeatable|nothing compares|once[- ]in[- ]a[- ]lifetime|won\'?t last|guaranteed|cheapest|number one|must[- ]see|dream home|rare opportunity)\b/i';

    private const WHO = '/\b((perfect|ideal|great|made|suits?|suited)\s+(for|to)\s+(the\s+)?(young\s+)?(famil(y|ies)|couples?|singles?|retirees?|professionals?|students?|seniors?|elderly|christians?|muslims?|first[- ]home[- ]buyers?|downsizers?))\b|\bno\s+(children|kids)\b|\b(christian|muslim|jewish|hindu|buddhist)\s+(family|buyers?|tenants?)\b/i';

    /**
     * @return list<array{key: string, message: string, found: string}>
     */
    public function check(?string $text, ?Listing $listing = null): array
    {
        $text = (string) $text;
        if (trim($text) === '') {
            return [];
        }

        $issues = [];
        foreach (self::contactDetails($text) as $found) {
            $issues[] = ['key' => 'contact', 'message' => 'Remove contact details: buyers enquire through '.Brand::name().', which keeps you safe from spam and scams.', 'found' => $found];
        }
        if (preg_match(self::CLAIMS, $text, $m) === 1) {
            $issues[] = ['key' => 'claims', 'message' => 'Avoid claims buyers cannot check, such as "best" or "won\'t last". Describe what the home has instead.', 'found' => $m[0]];
        }
        if (preg_match(self::WHO, $text, $m) === 1) {
            $issues[] = ['key' => 'who', 'message' => 'Describe the home, not who should live in it. For example, "three bedrooms near two schools" rather than "perfect for young families".', 'found' => $m[0]];
        }
        if ($listing !== null && preg_match('/\$\s?\d[\d,.]*\s?(k|m|million)?\b/i', $text, $m) === 1
            && ($listing->price_mode === 'hidden' || ($listing->sale_method === SaleMethod::Auction && strtoupper($listing->state) === 'QLD'))) {
            $issues[] = ['key' => 'price', 'message' => 'The text mentions a price, but the price is hidden for this listing. Remove it from the text.', 'found' => $m[0]];
        }

        return $issues;
    }

    /**
     * Phone numbers, email addresses and links in the text.
     *
     * @return list<string>
     */
    public static function contactDetails(string $text): array
    {
        $found = [];
        foreach ([
            '/(?:\+?61|\b0)[\s\-]?[2-478](?:[\s\-]?\d){8}\b/',
            '/[\w.+\-]+@[\w\-]+\.[\w.\-]+/',
            '/\b(?:https?:\/\/|www\.)\S+/i',
        ] as $pattern) {
            if (preg_match($pattern, $text, $m) === 1) {
                $found[] = $m[0];
            }
        }

        return $found;
    }
}
