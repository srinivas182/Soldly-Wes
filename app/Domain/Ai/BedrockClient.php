<?php

namespace App\Domain\Ai;

use App\Domain\Shared\Aws\SignatureV4;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Claude on Amazon Bedrock (InvokeModel). With the Australian ("au.") inference profiles,
 * requests are processed only in the Sydney and Melbourne regions.
 */
class BedrockClient implements AiClient
{
    private readonly SignatureV4 $signer;

    public function __construct(private readonly string $region, string $key, string $secret)
    {
        $this->signer = new SignatureV4($key, $secret, $region, 'bedrock');
    }

    public function available(): bool
    {
        return true;
    }

    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult
    {
        $url = "https://bedrock-runtime.{$this->region}.amazonaws.com/model/".rawurlencode($model).'/invoke';
        $body = (string) json_encode([
            'anthropic_version' => 'bedrock-2023-05-31',
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => array_map(fn (array $block) => in_array($block['type'], ['image', 'document'], true)
                ? ['type' => $block['type'], 'source' => ['type' => 'base64', 'media_type' => $block['media_type'], 'data' => $block['data']]]
                : $block, $content)]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $headers = $this->signer->headers('POST', $url, ['content-type' => 'application/json', 'accept' => 'application/json'], $body);
            $response = Http::timeout(60)->withHeaders($headers)->withBody($body, 'application/json')->post($url);
        } catch (Throwable $e) {
            Log::warning('Bedrock request failed', ['error' => $e->getMessage()]);
            throw new AiException('The AI writer is not reachable right now. Please try again in a minute.');
        }

        if ($response->failed()) {
            Log::warning('Bedrock error', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw new AiException($response->status() === 429
                ? 'The AI writer is busy. Please try again in a minute.'
                : 'The AI writer could not answer. Please try again.');
        }

        $data = (array) $response->json();
        $text = '';
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
        $usage = (array) ($data['usage'] ?? []);

        return new AiResult($text, $model, (int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0));
    }
}
