<?php

namespace App\Domain\Compliance\Models;

use App\Domain\Listing\Models\Listing;
use App\Domain\Vault\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a listing's state compliance checklist. The rule (config/compliance.php) says what
 * it is; this row says where the seller is up to.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property string $rule
 * @property string $status todo | ordered | done | not_applicable
 * @property int|null $document_id
 * @property string|null $reason
 * @property Carbon|null $done_at
 * @property int|null $done_by
 * @property Carbon|null $overridden_at
 * @property int|null $overridden_by
 * @property string|null $override_reason
 * @property Carbon|null $reminded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Listing $listing
 * @property-read Document|null $document
 * @property-read User|null $overrider
 */
class ComplianceItem extends Model
{
    public const STATUSES = ['todo' => 'To do', 'ordered' => 'Ordered', 'done' => 'Done', 'not_applicable' => 'Not needed'];

    protected $fillable = ['listing_id', 'agency_id', 'rule', 'status', 'document_id', 'reason', 'done_at', 'done_by',
        'overridden_at', 'overridden_by', 'override_reason', 'reminded_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime', 'overridden_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function overrider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }

    /** Done, not needed, or let through by a principal. */
    public function satisfied(): bool
    {
        return in_array($this->status, ['done', 'not_applicable'], true) || $this->overridden_at !== null;
    }
}
