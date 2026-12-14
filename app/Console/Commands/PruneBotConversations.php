<?php

namespace App\Console\Commands;

use App\Domain\Ai\Bot\Models\BotConversation;
use Illuminate\Console\Command;

/** Website bot chats where nobody left details are deleted after 90 days (Sprint 39.2). */
class PruneBotConversations extends Command
{
    protected $signature = 'soldly:bots:prune';

    protected $description = 'Delete website bot chats without consent after 90 days';

    public function handle(): int
    {
        $n = BotConversation::query()->whereNull('consent_at')->where('created_at', '<', now()->subDays(90))->delete();
        $this->info("Deleted {$n} chats.");

        return self::SUCCESS;
    }
}
