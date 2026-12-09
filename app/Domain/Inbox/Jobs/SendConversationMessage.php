<?php

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Channels\ChannelRegistry;
use App\Domain\Inbox\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Sends one outgoing message; retried a few times, then shown as failed in the conversation. */
class SendConversationMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $messageId) {}

    public function handle(ChannelRegistry $channels): void
    {
        $message = Message::query()->with('conversation.contact')->whereKey($this->messageId)->first();
        if ($message === null || $message->status !== 'queued') {
            return;
        }
        try {
            $id = $channels->for($message->channel)->send($message);
        } catch (ValidationException $e) {
            // A rule refused it (STOP, no mobile, the seller's message cap): tell the sender, don't retry.
            $message->forceFill(['status' => 'failed', 'error' => mb_substr((string) collect($e->errors())->flatten()->first(), 0, 300)])->save();

            return;
        }
        $message->refresh();
        if ($message->status === 'queued') {
            $message->forceFill(['status' => 'sent', 'provider_id' => $id, 'error' => null])->save();
        }
    }

    public function failed(Throwable $e): void
    {
        Message::query()->whereKey($this->messageId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'updated_at' => now()]);
    }
}
