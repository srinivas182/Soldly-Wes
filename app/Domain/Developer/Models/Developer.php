<?php

namespace App\Domain\Developer\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A developer account on the developer portal (Sprint 13.1): a person or business building on
 * SoldSolo's API. Sandbox access is immediate; live access to an agency comes from that agency.
 *
 * @property int $id
 * @property int $user_id
 * @property string $business_name
 * @property string|null $abn
 * @property string $country
 * @property string|null $website
 * @property string|null $privacy_email
 * @property string $terms_version
 * @property Carbon $terms_accepted_at
 * @property string $status
 * @property-read User|null $user
 */
class Developer extends Model
{
    protected $fillable = ['user_id', 'business_name', 'abn', 'country', 'website', 'privacy_email', 'terms_version', 'terms_accepted_at', 'status'];

    protected function casts(): array
    {
        return ['terms_accepted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<DeveloperApp, $this>
     */
    public function apps(): HasMany
    {
        return $this->hasMany(DeveloperApp::class);
    }

    public function isOverseas(): bool
    {
        return $this->country !== 'AU';
    }
}
