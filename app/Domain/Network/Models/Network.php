<?php

namespace App\Domain\Network\Models;

use App\Domain\Agency\Models\Agency;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An agency running as a network of independent agents (Sprint 18.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property bool $enabled
 * @property bool $join_open
 * @property string|null $intro
 * @property string $agreement_title
 * @property string|null $agreement_body
 * @property int $agreement_version
 * @property array<string, float|int|string>|null $referral_fees
 * @property string $network_share_percent
 * @property bool $recruitment_enabled
 * @property list<float|int|string>|null $recruitment_levels
 * @property int $recruitment_months
 * @property int|null $recruitment_cap_cents
 * @property string $payout_mode
 * @property string $payout_frequency
 * @property int $payout_min_cents
 * @property bool $payout_add_gst
 * @property list<string>|null $countries AU, US (Sprint 18.5)
 * @property array{user_id: string, bank: string, user_name: string, bsb: string, account: string, account_name: string}|null $aba
 * @property Carbon|null $legal_review_confirmed_at
 * @property int|null $legal_review_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Agency $agency
 */
class Network extends Model
{
    protected $fillable = ['agency_id', 'enabled', 'join_open', 'intro', 'agreement_title', 'agreement_body', 'agreement_version', 'referral_fees', 'network_share_percent', 'recruitment_enabled',
        'recruitment_levels', 'recruitment_months', 'recruitment_cap_cents', 'payout_mode', 'payout_frequency', 'payout_min_cents', 'payout_add_gst', 'countries'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'join_open' => 'boolean', 'agreement_version' => 'integer', 'referral_fees' => 'array', 'recruitment_enabled' => 'boolean',
            'recruitment_levels' => 'array', 'recruitment_months' => 'integer', 'recruitment_cap_cents' => 'integer', 'payout_min_cents' => 'integer', 'payout_add_gst' => 'boolean',
            'legal_review_confirmed_at' => 'datetime', 'aba' => 'encrypted:array', 'countries' => 'array'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return HasMany<MembershipType, $this> */
    public function types(): HasMany
    {
        return $this->hasMany(MembershipType::class, 'agency_id', 'agency_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<NetworkLicensee, $this> */
    public function licensees(): HasMany
    {
        return $this->hasMany(NetworkLicensee::class, 'agency_id', 'agency_id');
    }

    /** The referral fee for this kind of referral, as a percent of the receiving agent's commission. */
    public function referralFee(string $kind): float
    {
        return (float) (($this->referral_fees ?? [])[$kind] ?? 0);
    }

    /** @return list<float> recruitment share percents, level 1 first (empty when switched off) */
    public function levels(): array
    {
        return $this->recruitment_enabled && $this->legal_review_confirmed_at !== null ? array_map('floatval', $this->recruitment_levels ?? []) : [];
    }

    /** The agreement text as signed: the network's own wording, or SoldSolo's plain starting draft. */
    public function agreementText(): string
    {
        return filled($this->agreement_body) ? (string) $this->agreement_body : Brand::text((string) config('network.default_agreement'));
    }
}
