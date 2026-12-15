<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Ai\AiClients;
use App\Domain\Integrations\IntegrationSettings;
use App\Models\User;
use Throwable;

/** Asks the AI for one short sentence with the provider and keys set now. */
class AiTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $settings = app(IntegrationSettings::class);
        if ($settings->unreadable('ai')) {
            return ['ok' => false, 'message' => 'The saved AI settings can no longer be read (the server\'s key changed). Choose the provider, enter the key again and save.'];
        }
        if (! AiClients::real()) {
            $driver = (string) config('ai.driver');
            $d = $settings->diagnose('ai');
            $why = $d['load_error'] !== null ? ' Saved settings could not be read: '.$d['load_error'].'.'
                : ' Saved on this page: '.($d['saved_fields'] === [] ? 'nothing' : implode(', ', $d['saved_fields'])).'.';

            return ['ok' => false, 'message' => 'The provider in use is "'.($driver === '' ? 'not set' : $driver).'". Choose Amazon Bedrock or the Claude API, enter its key, save, then test again.'.$why];
        }
        $needed = config('ai.driver') === 'bedrock' ? ['bedrock_key' => 'AWS access key ID', 'bedrock_secret' => 'AWS secret access key'] : ['anthropic_key' => 'Claude API key'];
        foreach ($needed as $field => $label) {
            if ($settings->current('ai', $field) === null) {
                return ['ok' => false, 'message' => "The {$label} isn't set. Enter it and save, then test again."];
            }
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
