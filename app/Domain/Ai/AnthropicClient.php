<?php

namespace App\Domain\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Claude through the Claude API directly (Sprint 28.1). Requests are processed outside Australia,
 * so Amazon Bedrock with Australian inference profiles stays the default; this is the super
 * admin's choice in Admin › Integrations. Model ids are the Bedrock ones, translated here.
 */
class AnthropicClient implements AiClient
{
    public function __construct(private readonly string $key, private readonly string $url = 'https://api.anthropic.com/v1/messages') {}

    public function available(): bool
    {
        return $this->key !== '';
    }

    /** "au.anthropic.claude-sonnet-4-5-20250929-v1:0" → "claude-sonnet-4-5-20250929". */
    public static function model(string $bedrockId): string
    {
        $id = preg_replace('/^(?:[a-z]{2,4}\.)?anthropic\./', '', $bedrockId) ?? $bedrockId;

        return preg_replace('/-v\d+(?::\d+)?$/', '', $id) ?? $id;
    }

    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult
    {
        $body = [
            'model' => self::model($model),
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => array_map(fn (array $block) => in_array($block['type'], ['image', 'document'], true)
                ? ['type' => $block['type'], 'source' => ['type' => 'base64', 'media_type' => $block['media_type'], 'data' => $block['data']]]
                : $block, $content)]],
        ];

        try {
            $response = Http::timeout(60)->withHeaders(['x-api-key' => $this->key, 'anthropic-version' => '2023-06-01'])->acceptJson()->post($this->url, $body);
        } catch (Throwable $e) {
            Log::warning('Claude API request failed', ['error' => $e->getMessage()]);
            throw new AiException('The AI writer is not reachable right now. Please try again in a minute.');
        }

        // A retired or unknown model (404 not_found_error): try once with the fallback model, so the
        // features keep working, and say loudly that the setting needs updating (19 Dec 2026).
        $fallback = (string) config('ai.models.fallback');
        if ($response->status() === 404 && $response->json('error.type') === 'not_found_error' && $fallback !== '' && self::model($fallback) !== self::model($model)) {
            Log::error('Claude model not found; using the fallback model. Update AI_MODEL_* in .env.', [
                'model' => self::model($model), 'fallback' => self::model($fallback), 'message' => mb_substr((string) $response->json('error.message'), 0, 300),
            ]);

            return $this->complete($fallback, $system, $content, $maxTokens);
        }

        if ($response->failed()) {
            Log::warning('Claude API error', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw new AiException(match ($response->status()) {
                429, 529 => 'The AI writer is busy. Please try again in a minute.',
                401, 403 => 'The AI key was not accepted. Check it in Admin › Integrations.',
                default => 'The AI writer could not answer. Please try again.',
            });
        }

        $text = '';
        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }

        return new AiResult($text, self::model($model), (int) $response->json('usage.input_tokens', 0), (int) $response->json('usage.output_tokens', 0));
    }
}
