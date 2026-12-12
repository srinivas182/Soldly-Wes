<?php

namespace App\Domain\Integrations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One integration's settings saved in Admin › Integrations (Sprint 28.1). The values are encrypted
 * with the app key and never sent to the browser.
 *
 * @property int $id
 * @property string $key
 * @property array<string, string> $values
 * @property int|null $updated_by
 * @property Carbon|null $tested_at
 * @property bool|null $test_ok
 * @property string|null $test_message
 * @property Carbon|null $updated_at
 */
class IntegrationSetting extends Model
{
    protected $fillable = ['key', 'values', 'updated_by', 'tested_at', 'test_ok', 'test_message'];

    protected function casts(): array
    {
        return ['values' => 'encrypted:array', 'tested_at' => 'datetime', 'test_ok' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
