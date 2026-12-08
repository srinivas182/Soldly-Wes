<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $stripe_id
 * @property string $type
 * @property string|null $account
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 * @property int $attempts
 * @property string|null $last_error
 */
class StripeEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime', 'attempts' => 'integer'];
    }

    /**
     * The event's object (for example the checkout session or the invoice).
     *
     * @return array<string, mixed>
     */
    public function object(): array
    {
        $object = $this->payload['data']['object'] ?? [];

        return is_array($object) ? $object : [];
    }
}
