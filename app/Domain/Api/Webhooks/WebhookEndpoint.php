<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Api\Models\ApiClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Where a partner wants listing events sent.
 *
 * @property int $id
 * @property int $api_client_id
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property string $status
 * @property Carbon|null $failing_since
 * @property Carbon|null $last_success_at
 * @property Carbon|null $paused_at
 * @property-read ApiClient|null $client
 */
class WebhookEndpoint extends Model
{
    protected $fillable = ['api_client_id', 'url', 'secret', 'events', 'status', 'failing_since', 'last_success_at', 'paused_at'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'failing_since' => 'datetime', 'last_success_at' => 'datetime', 'paused_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ApiClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
