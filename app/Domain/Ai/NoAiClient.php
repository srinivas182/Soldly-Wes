<?php

namespace App\Domain\Ai;

/** AI switched off (no Bedrock keys yet). */
class NoAiClient implements AiClient
{
    public function available(): bool
    {
        return false;
    }

    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult
    {
        throw new AiException('The AI writer is not switched on yet. You can write the listing yourself in the meantime.');
    }
}
