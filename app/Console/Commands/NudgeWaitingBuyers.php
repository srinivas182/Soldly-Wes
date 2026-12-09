<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Notifications\BuyerWaiting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Every few minutes: tell the right person when a buyer has waited past the response target. */
class NudgeWaitingBuyers extends Command
{
    protected $signature = 'soldly:inbox:nudge';

    protected $description = 'Remind sellers and agents about buyers waiting past the response target';

    public function handle(Inbox $inbox): int
    {
        $hours = (array) config('inbox.business_hours');
        $local = now()->setTimezone('Australia/Sydney');
        if (! in_array($local->dayOfWeekIso, (array) ($hours['days'] ?? []), true) || $local->hour < (int) ($hours['start'] ?? 8) || $local->hour >= (int) ($hours['end'] ?? 18)) {
            return self::SUCCESS;
        }
        $targets = Agency::query()->pluck('response_target_minutes', 'id');
        $sent = 0;
        Conversation::query()->with('contact')->where('status', 'open')->whereNotNull('waiting_since')->whereNull('nudged_at')
            ->where('waiting_since', '<=', now()->subMinutes(min(15, (int) config('inbox.response_target_minutes'))))
            ->orderBy('id')->chunkById(200, function ($chunk) use ($inbox, $targets, &$sent): void {
                foreach ($chunk as $conversation) {
                    /** @var Conversation $conversation */
                    $target = $conversation->owner_user_id !== null
                        ? (int) config('inbox.seller_response_target_minutes')
                        : (int) ($targets[$conversation->agency_id] ?? config('inbox.response_target_minutes'));
                    $waited = (int) floor((float) $conversation->waiting_since?->diffInMinutes(now()));
                    if ($waited < $target) {
                        continue;
                    }
                    $recipients = $inbox->recipients($conversation);
                    if ($recipients->isNotEmpty()) {
                        Notification::send($recipients, new BuyerWaiting($conversation, $waited));
                        $sent++;
                    }
                    $conversation->forceFill(['nudged_at' => now()])->save();
                }
            });
        $this->info("Reminded about {$sent} conversations.");

        return self::SUCCESS;
    }
}
