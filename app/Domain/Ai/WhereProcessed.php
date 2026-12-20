<?php

namespace App\Domain\Ai;

/**
 * Where AI and voice are processed, from the services actually set up (Sprint 50.13). The privacy policy and
 * collection notice read this, so they stay true when the provider changes in Admin › Integrations
 * (APP 1.4(g) and APP 8: the countries overseas recipients are likely to be in).
 *
 * @phpstan-type Service array{name: string, where: string, overseas: bool}
 */
final class WhereProcessed
{
    /** @return array{ai: Service|null, voice: list<Service>, countries: list<string>} */
    public static function now(): array
    {
        $ai = match ((string) config('ai.driver')) {
            'anthropic' => ['name' => 'Anthropic (Claude)', 'where' => 'outside Australia, mainly in the United States', 'overseas' => true],
            'bedrock' => ['name' => 'Amazon Bedrock', 'where' => 'in Australia (Sydney and Melbourne)', 'overseas' => false],
            default => null,
        };

        $openai = ['name' => 'OpenAI', 'where' => 'in the United States', 'overseas' => true];
        $amazon = ['name' => 'Amazon Transcribe', 'where' => 'in Australia (Sydney)', 'overseas' => false];
        $hasOpenAi = (string) config('copilot.transcribe.openai.key') !== '';
        $hasAmazon = (string) config('copilot.transcribe.bucket') !== '' && (string) config('copilot.transcribe.key') !== '';
        $voice = match ((string) config('copilot.transcribe.driver')) {
            'auto' => array_values(array_filter([$hasOpenAi ? $openai : null, $hasAmazon ? $amazon : null])),
            'openai' => $hasOpenAi ? [$openai] : [],
            'aws' => $hasAmazon ? [$amazon] : [],
            default => [],
        };

        $overseas = ($ai['overseas'] ?? false) || array_filter($voice, fn (array $s) => $s['overseas']) !== [];

        return ['ai' => $ai, 'voice' => $voice, 'countries' => $overseas ? ['the United States'] : []];
    }
}
