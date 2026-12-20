<?php

namespace Tests\Feature\Copilot;

use App\Domain\Copilot\Transcribe\AwsTranscribe;
use App\Domain\Copilot\Transcribe\FallbackTranscriber;
use App\Domain\Copilot\Transcribe\NoTranscriber;
use App\Domain\Copilot\Transcribe\OpenAiTranscribe;
use App\Domain\Copilot\Transcribe\TranscribeFailed;
use App\Domain\Copilot\Transcribe\Transcriber;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 50.12 (owner decision, 20 Dec 2026): voice goes to OpenAI first, then Amazon Transcribe in Sydney. */
class VoiceProvidersTest extends TestCase
{
    private function openai(string $key = 'sk-test'): OpenAiTranscribe
    {
        return new OpenAiTranscribe($key, 'https://api.openai.com/v1', 'gpt-4o-mini-transcribe', Cache::store('array'));
    }

    public function test_openai_turns_a_clip_into_text_once_and_keeps_no_copy(): void
    {
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => ' Move Daniel Ross to Appraised. '])]);
        $openai = $this->openai();

        $job = $openai->start('RIFF-audio', 'audio/webm', 'soldly-1-abc');

        $this->assertTrue($openai->readyAtOnce($job));
        $this->assertSame('Move Daniel Ross to Appraised.', $openai->result($job));
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer sk-test') && str_contains($r->body(), 'gpt-4o-mini-transcribe')
            && str_contains($r->body(), 'filename="soldly-1-abc.webm"') && str_contains($r->body(), 'Australian real estate'));
        $this->expectException(TranscribeFailed::class); // read once, then gone
        $openai->result($job);
    }

    public function test_the_chain_uses_openai_first_and_amazon_when_openai_refuses(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'quota']], 429)]);
        $amazon = new class implements Transcriber
        {
            public function available(): bool
            {
                return true;
            }

            public function start(string $audio, string $mime, string $name): string
            {
                return $name;
            }

            public function result(string $job): ?string
            {
                return 'from Amazon';
            }
        };
        $chain = new FallbackTranscriber(['openai' => $this->openai(), 'aws' => $amazon]);

        $job = $chain->start('audio', 'audio/webm', 'soldly-2-xyz');

        $this->assertSame('aws:soldly-2-xyz', $job);
        $this->assertFalse($chain->readyAtOnce($job), 'Amazon is checked after a short wait.');
        $this->assertSame('from Amazon', $chain->result($job));
    }

    public function test_openai_answers_straight_away_through_the_chain_and_unset_services_are_skipped(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'Call Sophie on Friday'])]);
        $chain = new FallbackTranscriber(['openai' => $this->openai(), 'aws' => new AwsTranscribe('ap-southeast-2', '', '', '')]);

        $job = $chain->start('audio', 'audio/mp4', 'n1');

        $this->assertSame('openai:n1', $job);
        $this->assertTrue($chain->readyAtOnce($job));
        $this->assertSame('Call Sophie on Friday', $chain->result($job));

        $none = new FallbackTranscriber(['openai' => $this->openai(''), 'aws' => new AwsTranscribe('ap-southeast-2', '', '', '')]);
        $this->assertFalse($none->available(), 'No mic until one service is set up.');
        $this->expectException(TranscribeFailed::class);
        $none->start('audio', 'audio/webm', 'n2');
    }

    public function test_the_setting_picks_the_service(): void
    {
        foreach (['auto' => FallbackTranscriber::class, 'openai' => OpenAiTranscribe::class, 'aws' => AwsTranscribe::class, 'none' => NoTranscriber::class] as $driver => $class) {
            config(['copilot.transcribe.driver' => $driver]);
            $this->app->forgetInstance(Transcriber::class);
            $this->assertInstanceOf($class, app(Transcriber::class));
        }
        config(['copilot.transcribe.driver' => 'auto', 'copilot.transcribe.openai.key' => 'sk-live']);
        $this->app->forgetInstance(Transcriber::class);
        $this->assertTrue(app(Transcriber::class)->available());
    }
}
