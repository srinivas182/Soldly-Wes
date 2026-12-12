<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Ai\AiClients;
use App\Models\User;
use Throwable;

/** Asks the AI for one short sentence with the provider and keys set now. */
class AiTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (! AiClients::real()) {
            return ['ok' => false, 'message' => 'Choose Amazon Bedrock or the Claude API first, and save.'];
        }
        try {
            $result = AiClients::make()->complete((string) config('ai.models.checker'), 'You are testing a connection. Reply in five words or fewer.', [['type' => 'text', 'text' => 'Say that the connection works.']], 30);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $where = config('ai.driver') === 'bedrock' ? 'Amazon Bedrock ('.config('ai.bedrock.region').')' : 'the Claude API';

        return trim($result->text) === ''
            ? ['ok' => false, 'message' => "{$where} answered with no text. Check that model access is granted."]
            : ['ok' => true, 'message' => "Connected to {$where}. The AI said: \"".mb_substr(trim($result->text), 0, 80).'"'];
    }
}
