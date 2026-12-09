<?php

namespace App\Domain\Api\Webhooks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One event sent (or being retried) to one endpoint.
 *
 * @property int $id
 * @property int $webhook_endpoint_id
 * @property string $event_id
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property int|null $response_status
 * @property string|null $last_error
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 * @property-read WebhookEndpoint|null $endpoint
 */
class WebhookDelivery extends Model
{
    protected $fillable = ['webhook_endpoint_id', 'event_id', 'event_type', 'payload', 'status', 'attempts', 'next_attempt_at', 'response_status', 'last_error', 'delivered_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'next_attempt_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
