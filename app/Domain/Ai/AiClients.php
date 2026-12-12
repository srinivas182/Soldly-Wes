<?php

namespace App\Domain\Ai;

/** The AI client for the provider set now: Bedrock, Claude API or none (Sprint 28.1). */
final class AiClients
{
    public static function make(): AiClient
    {
        return match ((string) config('ai.driver')) {
            'bedrock' => new BedrockClient((string) config('ai.bedrock.region'), (string) config('ai.bedrock.key'), (string) config('ai.bedrock.secret')),
            'anthropic' => new AnthropicClient((string) config('ai.anthropic.key'), (string) config('ai.anthropic.url')),
            default => new NoAiClient,
        };
    }

    /** Whether a real provider is set (the demo uses sample answers otherwise). */
    public static function real(): bool
    {
        return in_array((string) config('ai.driver'), ['bedrock', 'anthropic'], true);
    }
}
