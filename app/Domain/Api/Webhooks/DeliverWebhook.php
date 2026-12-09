<?php

namespace App\Domain\Api\Webhooks;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one webhook delivery. Retries are scheduled by soldly:webhooks:retry, not the queue. */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(WebhookSender $sender): void
    {
        $delivery = WebhookDelivery::query()->whereKey($this->deliveryId)->first();
        if ($delivery !== null) {
            $sender->send($delivery);
        }
    }
}
