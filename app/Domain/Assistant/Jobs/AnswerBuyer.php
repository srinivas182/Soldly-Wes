<?php

namespace App\Domain\Assistant\Jobs;

use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Inbox\Models\Conversation;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The assistant answers the buyer's latest message, if it should. */
class AnswerBuyer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $conversationId) {}

    public function uniqueId(): string
    {
        return (string) $this->conversationId;
    }

    public function handle(BuyerAssistant $assistant): void
    {
        $conversation = Conversation::query()->with(['listing', 'contact'])->whereKey($this->conversationId)->first();
        if ($conversation !== null && $conversation->last_channel !== 'chat' && $assistant->shouldAnswer($conversation)) {
            $assistant->respond($conversation);
        }
    }
}
