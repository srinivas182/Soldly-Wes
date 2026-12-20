<?php

namespace App\Domain\Copilot\Transcribe;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenAI speech to text (Sprint 50.12, owner decision 20 Dec 2026): the default, with Amazon Transcribe behind it.
 * The clip is sent once to /audio/transcriptions and the text comes straight back; it waits in the cache for up to
 * 10 minutes until it is read once. Soldly stores no audio. OpenAI processes it in the US or EU.
 */
class OpenAiTranscribe implements ReadyAtOnce, Transcriber
{
    /** Helps with the words agents say most: suburbs, streets, names and stages. */
    private const PROMPT = 'Australian real estate agent speaking. Expect people\'s names, street addresses, suburbs, prices, '
        .'and words like appraisal, listing, prospect, vendor, settlement, open home.';

    private const KEEP_SECONDS = 600;

    public function __construct(
        private readonly string $key,
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly Cache $cache,
    ) {}

    public function available(): bool
    {
        return $this->key !== '';
    }

    public function start(string $audio, string $mime, string $name): string
    {
        try {
            $response = Http::withToken($this->key)->timeout(60)
                ->attach('file', $audio, $this->fileName($name, $mime), ['Content-Type' => $mime])
                ->post(rtrim($this->baseUrl, '/').'/audio/transcriptions', ['model' => $this->model, 'language' => 'en', 'prompt' => self::PROMPT, 'response_format' => 'json']);
        } catch (Throwable $e) {
            throw new TranscribeFailed('Couldn’t reach the speech service: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->failed()) {
            throw new TranscribeFailed('The speech service refused the voice note ('.$response->status().'). Try again, or type it.');
        }
        $text = $response->json('text');
        $this->cache->put($this->cacheKey($name), is_string($text) ? trim($text) : '', self::KEEP_SECONDS);

        return $name;
    }

    public function result(string $job): ?string
    {
        $text = $this->cache->pull($this->cacheKey($job));
        if (! is_string($text)) {
            throw new TranscribeFailed('That voice note took too long to pick up. Try again, or type it.');
        }

        return $text;
    }

    public function readyAtOnce(string $job): bool
    {
        return true;
    }

    private function cacheKey(string $job): string
    {
        return 'transcribe:openai:'.$job;
    }

    private function fileName(string $name, string $mime): string
    {
        $ext = match (true) {
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a') => 'm4a',
            str_contains($mime, 'mpeg') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            default => 'webm',
        };

        return $name.'.'.$ext;
    }
}
