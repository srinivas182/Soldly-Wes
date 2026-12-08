<?php

namespace App\Domain\Marketing\Analytics;

use Illuminate\Support\Str;

/**
 * Where a visit came from. AI answer engines are their own channel so the results of AEO work
 * can be seen (SEO and AEO standard, rule 8).
 */
enum Channel: string
{
    case AiSearch = 'ai_search';
    case Organic = 'organic';
    case Paid = 'paid';
    case Social = 'social';
    case Email = 'email';
    case Referral = 'referral';
    case Direct = 'direct';

    private const AI = ['chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'gemini.google.com', 'copilot.microsoft.com', 'claude.ai', 'you.com', 'phind.com', 'meta.ai', 'grok.com'];

    private const SEARCH = ['google.', 'bing.com', 'duckduckgo.com', 'yahoo.', 'ecosia.org', 'search.brave.com', 'baidu.com'];

    private const SOCIAL = ['facebook.com', 'instagram.com', 'linkedin.com', 't.co', 'x.com', 'twitter.com', 'youtube.com', 'tiktok.com', 'pinterest.', 'reddit.com', 'lnkd.in'];

    /**
     * @param  array<string, mixed>  $query
     */
    public static function detect(?string $referrerHost, array $query, ?string $ownHost = null): self
    {
        $medium = Str::lower((string) ($query['utm_medium'] ?? ''));
        $source = Str::lower((string) ($query['utm_source'] ?? ''));

        $paidClick = isset($query['gclid']) || isset($query['msclkid']);
        if ($paidClick || in_array($medium, ['cpc', 'ppc', 'paid', 'paidsearch', 'paid_social', 'display'], true)) {
            return self::Paid;
        }
        if ($medium === 'email' || $source === 'newsletter') {
            return self::Email;
        }
        if ($source !== '' && self::matches($source, self::AI)) {
            return self::AiSearch;
        }

        $host = Str::lower((string) $referrerHost);
        if ($host === '' || ($ownHost !== null && $host === Str::lower($ownHost))) {
            return $medium === 'social' ? self::Social : self::Direct;
        }
        if (self::matches($host, self::AI)) {
            return self::AiSearch;
        }
        if (self::matches($host, self::SEARCH)) {
            return self::Organic;
        }
        if (self::matches($host, self::SOCIAL) || $medium === 'social') {
            return self::Social;
        }

        return self::Referral;
    }

    /**
     * @param  list<string>  $needles
     */
    private static function matches(string $host, array $needles): bool
    {
        foreach ($needles as $needle) {
            $hit = str_ends_with($needle, '.')
                ? str_contains($host, $needle)
                : $host === $needle || str_ends_with($host, '.'.$needle);
            if ($hit) {
                return true;
            }
        }

        return false;
    }

    public function label(): string
    {
        return match ($this) {
            self::AiSearch => 'AI answer engines',
            self::Organic => 'Search engines',
            self::Paid => 'Paid ads',
            self::Social => 'Social media',
            self::Email => 'Email',
            self::Referral => 'Other websites',
            self::Direct => 'Direct',
        };
    }
}
