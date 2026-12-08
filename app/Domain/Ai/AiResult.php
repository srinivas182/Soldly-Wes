<?php

namespace App\Domain\Ai;

final readonly class AiResult
{
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}

    /**
     * The first JSON object in the reply (models sometimes wrap JSON in a sentence or code fence).
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $start = strpos($this->text, '{');
        $end = strrpos($this->text, '}');
        if ($start === false || $end === false || $end < $start) {
            throw new AiException('The AI reply could not be read. Please try again.');
        }

        $decoded = json_decode(substr($this->text, $start, $end - $start + 1), true);
        if (! is_array($decoded)) {
            throw new AiException('The AI reply could not be read. Please try again.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
