<?php

namespace App\Domain\Network\Models;

use App\Domain\Agency\Models\Agency;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Agency $agency
 */
class Network extends Model
{
    protected $fillable = ['agency_id', 'enabled', 'join_open', 'intro', 'agreement_title', 'agreement_body', 'agreement_version'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'join_open' => 'boolean', 'agreement_version' => 'integer'];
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

    /** The agreement text as signed: the network's own wording, or Soldly's plain starting draft. */
    public function agreementText(): string
    {
        return filled($this->agreement_body) ? (string) $this->agreement_body : (string) config('network.default_agreement');
    }
}
