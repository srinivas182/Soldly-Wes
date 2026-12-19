<?php

namespace Tests\Feature\Ai;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AnthropicClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** 19 Dec 2026: Claude Sonnet 4.5 was retired on 30 Nov 2026 and the AI writer stopped answering (CRED-01). */
class ClaudeModelsTest extends TestCase
{
    public function test_the_defaults_are_current_claude_models(): void
    {
        // The defaults written in the config files (an environment may override them, as CI does).
        foreach (['ai.php', 'copilot.php', 'verification.php'] as $file) {
            $code = (string) file_get_contents(config_path($file));
            $this->assertStringNotContainsString('claude-sonnet-4-5', $code, "{$file} still names the retired Sonnet 4.5.");
            preg_match_all("/env\('AI_MODEL_[A-Z_]+', '([^']+)'\)/", $code, $m);
            foreach ($m[1] as $model) {
                $this->assertMatchesRegularExpression('/^claude-(sonnet|haiku)-5-5$/', AnthropicClient::model($model), "{$file}: {$model}");
            }
        }
    }

    public function test_a_retired_model_falls_back_to_a_current_one_and_says_so(): void
    {
        config(['ai.models.fallback' => 'claude-sonnet-5-5']);
        Log::spy();
        Http::fake(function (Request $request) {
            return $request['model'] === 'claude-sonnet-4-5-20250929'
                ? Http::response(['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'model: claude-sonnet-4-5-20250929 was not found. It was retired on 2026-11-30.']], 404)
                : Http::response(['content' => [['type' => 'text', 'text' => 'Bright family home.']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 4]]);
        });

        $result = (new AnthropicClient('sk-test'))->complete('au.anthropic.claude-sonnet-4-5-20250929-v1:0', 'Write.', [['type' => 'text', 'text' => 'A house']]);

        $this->assertSame('Bright family home.', $result->text);
        $this->assertSame('claude-sonnet-5-5', $result->model);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'using the fallback model'))->once();
    }

    public function test_when_the_fallback_is_missing_too_it_still_says_the_ai_could_not_answer(): void
    {
        config(['ai.models.fallback' => 'claude-sonnet-5-5']);
        Http::fake(['*' => Http::response(['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'not found']], 404)]);

        $this->expectException(AiException::class);
        (new AnthropicClient('sk-test'))->complete('claude-sonnet-4-5-20250929', 'Write.', [['type' => 'text', 'text' => 'x']]);
    }
}
