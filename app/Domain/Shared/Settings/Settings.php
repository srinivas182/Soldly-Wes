<?php

namespace App\Domain\Shared\Settings;

use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Platform settings the super admin can change without a release (for example the commission
 * rate used by the savings calculator).
 *
 * Defaults live in config/settings.php; a value saved in the database wins. Secrets never go
 * here: they stay in the environment.
 */
class Settings
{
    private const CACHE_KEY = 'platform.settings';

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $saved = $this->saved();

        if (array_key_exists($key, $saved)) {
            return $saved[$key];
        }

        return config("settings.{$key}", $default);
    }

    public function float(string $key): float
    {
        $value = $this->get($key);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    public function string(string $key): string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : '';
    }

    public function set(string $key, mixed $value): void
    {
        $old = $this->get($key);

        PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);

        if ($old !== $value) {
            $this->audit->log('setting.updated', null, [$key => $old], [$key => $value]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function saved(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => PlatformSetting::query()
            ->pluck('value', 'key')
            ->all());
    }
}
