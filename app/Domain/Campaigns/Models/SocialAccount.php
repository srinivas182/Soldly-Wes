<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Facebook Page, Instagram professional account or LinkedIn company page connected for
 * campaigns (Sprint 12.5). The token is encrypted and never sent to the browser.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string $provider
 * @property string $external_id
 * @property string $name
 * @property string $token
 * @property Carbon|null $expires_at
 * @property bool $enabled
 * @property string $status
 * @property string|null $last_error
 */
class SocialAccount extends Model
{
    public const PROVIDERS = ['facebook' => 'Facebook Page', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn page'];

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected $attributes = ['enabled' => true, 'status' => 'active'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'expires_at' => 'datetime', 'enabled' => 'boolean'];
    }
}
