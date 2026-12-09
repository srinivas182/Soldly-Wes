<?php

namespace App\Domain\Ai;

/**
 * A large language model. Messages follow the Anthropic Messages shape: each content block is
 * text, a base64 image, or a base64 PDF document.
 */
interface AiClient
{
    public function available(): bool;

    /**
     * @param  list<array{type: 'text', text: string}|array{type: 'image', media_type: string, data: string}|array{type: 'document', media_type: string, data: string}>  $content
     */
    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult;
}
