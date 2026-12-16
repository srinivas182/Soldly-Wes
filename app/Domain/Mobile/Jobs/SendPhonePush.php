<?php

namespace App\Domain\Mobile\Jobs;

use App\Domain\Mobile\FcmClient;
use App\Domain\Mobile\Models\DeviceToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sprint 15B.2: one push to each of a person's phones; phones that no longer exist are forgotten. */
class SendPhonePush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    /** @param  array{title: string, body: string, url: string|null}  $message */
    public function __construct(public readonly int $userId, public readonly array $message) {}

    public function handle(FcmClient $fcm): void
    {
        if (! $fcm->enabled()) {
            return;
        }
        foreach (DeviceToken::query()->where('user_id', $this->userId)->get() as $device) {
            match ($fcm->send($device->token, $this->message)) {
                'sent' => $device->forceFill(['last_sent_at' => now()])->save(),
                'gone' => $device->delete(),
                default => null, // a passing failure: the next push tries again
            };
        }
    }
}
