<?php

namespace App\Domain\Sre\Jobs;

use App\Domain\Sre\SreAgentAccounts;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Keeps an agent's SRE profile in step after their Soldly profile changes (Sprint 31.3). */
class SyncSreProfile implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    public function handle(SreAgentAccounts $accounts): void
    {
        $user = User::query()->find($this->userId);
        if ($user !== null) {
            $accounts->syncProfile($user);
        }
    }
}
