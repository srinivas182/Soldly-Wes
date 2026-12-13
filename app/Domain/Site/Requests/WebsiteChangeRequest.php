<?php

namespace App\Domain\Site\Requests;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Models\Order;
use App\Domain\Shared\Audit\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An agency's request for a website change, quoted and paid upfront (Sprint 30.4).
 *
 * @property int $id
 * @property string $public_id
 * @property int $agency_id
 * @property int|null $requested_by
 * @property string $title
 * @property string $details
 * @property string|null $page
 * @property string|null $screenshot_path
 * @property bool $urgent
 * @property string $status requested, quoted, paid, in_progress, done, declined or cancelled
 * @property int|null $quote_cents
 * @property int|null $quote_days
 * @property string|null $quote_note
 * @property Carbon|null $quoted_at
 * @property int|null $order_id
 * @property Carbon|null $paid_at
 * @property Carbon|null $started_at
 * @property Carbon|null $done_at
 * @property string|null $done_note
 * @property int|null $website_addon_id
 * @property Carbon $created_at
 * @property-read Agency $agency
 * @property-read User|null $requester
 * @property-read WebsiteAddon|null $addon
 * @property-read Order|null $order
 */
class WebsiteChangeRequest extends Model
{
    use Auditable, HasUlids;

    public const STATUSES = [
        'requested' => 'Waiting for a quote',
        'quoted' => 'Quoted: waiting for your approval',
        'paid' => 'Paid: in the queue',
        'in_progress' => 'In progress',
        'done' => 'Done',
        'declined' => 'Not possible',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = ['agency_id', 'requested_by', 'title', 'details', 'page', 'screenshot_path', 'urgent', 'status', 'website_addon_id'];

    protected function casts(): array
    {
        return [
            'urgent' => 'boolean',
            'quote_cents' => 'integer',
            'quote_days' => 'integer',
            'quoted_at' => 'datetime',
            'paid_at' => 'datetime',
            'started_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function screenshotUrl(): ?string
    {
        return $this->screenshot_path !== null ? Storage::disk('public')->url($this->screenshot_path) : null;
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<WebsiteAddon, $this>
     */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(WebsiteAddon::class, 'website_addon_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
