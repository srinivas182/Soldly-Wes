<?php

namespace App\Domain\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * An app's credentials for one environment. The secret is shown once; after a roll the old
 * secret keeps working for 24 hours so the partner can deploy the new one.
 *
 * @property int $id
 * @property int $developer_app_id
 * @property string $environment
 * @property string $client_id
 * @property string $secret_hash
 * @property string|null $previous_secret_hash
 * @property Carbon|null $previous_expires_at
 * @property Carbon|null $last_used_at
 * @property-read DeveloperApp|null $app
 */
class AppClient extends Model
{
    protected $fillable = ['developer_app_id', 'environment', 'client_id', 'secret_hash', 'previous_secret_hash', 'previous_expires_at', 'last_used_at'];

    protected $hidden = ['secret_hash', 'previous_secret_hash'];

    protected function casts(): array
    {
        return ['previous_expires_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<DeveloperApp, $this>
     */
    public function app(): BelongsTo
    {
        return $this->belongsTo(DeveloperApp::class, 'developer_app_id');
    }

    public function checkSecret(string $secret): bool
    {
        if (Hash::check($secret, $this->secret_hash)) {
            return true;
        }

        return $this->previous_secret_hash !== null && $this->previous_expires_at !== null && $this->previous_expires_at->isFuture()
            && Hash::check($secret, $this->previous_secret_hash);
    }

    public function isSandbox(): bool
    {
        return $this->environment === 'sandbox';
    }
}
