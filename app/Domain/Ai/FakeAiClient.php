<?php

namespace App\Domain\Ai;

/** For tests: returns scripted replies in order and records what was asked. */
class FakeAiClient implements AiClient
{
    /** @var list<array{model: string, system: string, content: array<int, array<string, string>>}> */
    public array $calls = [];

    /**
     * @param  list<string>  $replies
     */
    public function __construct(private array $replies = []) {}

    public function push(string $reply): self
    {
        $this->replies[] = $reply;

        return $this;
    }

    public function available(): bool
    {
        return true;
    }

    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult
    {
        $this->calls[] = ['model' => $model, 'system' => $system, 'content' => $content];
        $reply = array_shift($this->replies) ?? '{}';

        return new AiResult($reply, $model, 100, 50);
    }
}
