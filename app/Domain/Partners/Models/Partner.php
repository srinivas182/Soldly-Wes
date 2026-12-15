<?php

namespace App\Domain\Partners\Models;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A referral partner (Sprint 40): an agency, an agent, or anyone else who joined.
 *
 * @property int $id
 * @property string $kind agency, agent, partner or sre (a socialrealestate.ai member, Sprint 43.2)
 * @property string|null $sre_account_id
 * @property string|null $name
 * @property string|null $email
 * @property Carbon|null $consented_at
 * @property string|null $consent_version
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $code
 * @property string $status
 * @property float|null $rate_percent
 * @property string|null $abn
 * @property bool $gst_registered
 * @property string|null $payout_account_id
 * @property bool $payout_account_ready
 * @property array{bsb: string, account: string, name: string}|null $bank_details
 * @property-read Agency|null $agency
 * @property-read User|null $user
 */
class Partner extends Model
{
    public const KINDS = ['agency' => 'Agency', 'agent' => 'Agent', 'partner' => 'Outside partner'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'rate_percent' => 'float', 'payout_account_ready' => 'boolean', 'gst_registered' => 'boolean', 'bank_details' => 'encrypted:array'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PartnerReferral, $this> */
    public function referrals(): HasMany
    {
        return $this->hasMany(PartnerReferral::class);
    }

    /** @return HasMany<PartnerCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(PartnerCommission::class);
    }

    public function displayName(): string
    {
        if ($this->kind === 'sre') {
            return ($this->name ?? 'Member').' (socialrealestate.ai)';
        }

        return $this->kind === 'agency' ? ($this->agency->name ?? 'Agency') : ($this->user->name ?? 'Partner').($this->kind === 'agent' && $this->agency !== null ? ' ('.$this->agency->name.')' : '');
    }

    public function link(): string
    {
        return rtrim((string) config('app.url'), '/').'/r/'.$this->code;
    }
}
