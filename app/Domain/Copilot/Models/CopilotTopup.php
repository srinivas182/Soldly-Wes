<?php

namespace App\Domain\Copilot\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Extra copilot requests an agency bought for a month (Sprint 14.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $requests
 * @property int $price_cents
 * @property string $period
 * @property int|null $bought_by
 * @property string|null $stripe_invoice_item
 */
class CopilotTopup extends Model
{
    protected $fillable = ['agency_id', 'requests', 'price_cents', 'period', 'bought_by', 'stripe_invoice_item'];
}
