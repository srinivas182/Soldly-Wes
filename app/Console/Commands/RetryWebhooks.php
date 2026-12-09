<?php

namespace App\Console\Commands;

use App\Domain\Api\Webhooks\DeliverWebhook;
use App\Domain\Api\Webhooks\WebhookDelivery;
use Illuminate\Console\Command;

/** Sends webhook deliveries whose retry time has come, and clears deliveries older than 30 days. */
class RetryWebhooks extends Command
{
    protected $signature = 'soldly:webhooks:retry';

    protected $description = 'Retry due webhook deliveries';

    public function handle(): int
    {
        $due = WebhookDelivery::query()->whereIn('status', ['pending', 'failed'])->where('next_attempt_at', '<=', now())
            ->whereHas('endpoint', fn ($q) => $q->where('status', 'active'))->orderBy('id')->limit(500)->pluck('id');
        foreach ($due as $id) {
            DeliverWebhook::dispatch((int) $id);
        }
        WebhookDelivery::query()->where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Queued {$due->count()} deliveries.");

        return self::SUCCESS;
    }
}
