<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Models\IntegrationSetting;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Integration settings saved in Admin › Integrations (Sprint 28.1). At start-up they are laid over
 * the values from .env, so a value saved on the page wins and everything else keeps coming from
 * the server. The cache holds only the encrypted values; secrets never leave the server.
 */
class IntegrationSettings
{
    private const CACHE_KEY = 'integration_settings.v1';

    /**
     * Config values as the server set them, before anything saved on the page was laid over.
     *
     * @var array<string, mixed>
     */
    private static array $server = [];

    /**
     * Fields saved on the page: integration => field => value.
     *
     * @var array<string, array<string, string>>
     */
    private static array $saved = [];

    /** Lays the saved settings over the config. Called once at start-up, and again after a save. */
    public static function apply(Repository $config, bool $startUp = true): void
    {
        if ($startUp) {
            self::$server = []; // a new start-up reads the server's values afresh
        }
        $rows = self::load();
        self::$saved = [];
        foreach (IntegrationCatalog::all() as $key => $integration) {
            foreach ($integration['fields'] as $field) {
                $path = (string) $field['config'];
                if ($path === 'mail.default' && $config->get('mail.default') === 'demo') {
                    $path = 'soldly.demo.mailer'; // demo mode keeps capturing; the choice is used for real emails (Sprint 53.2)
                }
                if (! array_key_exists($path, self::$server)) {
                    self::$server[$path] = $config->get($path);
                }
                $value = $field['readonly'] ? null : ($rows[$key][$field['name']] ?? null);
                if (is_string($value) && $value !== '') {
                    self::$saved[$key][$field['name']] = $value;
                    $config->set($path, match ($field['cast']) {
                        'csv' => array_values(array_filter(array_map('trim', explode(',', $value)))),
                        'bool' => $value === 'yes', // Sprint 53.2: a yes/no choice
                        default => $value,
                    });
                } elseif (array_key_exists($path, self::$server)) {
                    $config->set($path, self::$server[$path]); // removed from the page: back to the server's value
                }
            }
        }
    }

    /**
     * Integrations whose saved values can't be read (for example after the server's APP_KEY changed).
     *
     * @var list<string>
     */
    private static array $unreadable = [];

    /** Why the saved settings couldn't be read at all this request, if they couldn't. */
    private static ?string $loadError = null;

    /**
     * Each integration is read on its own, so one unreadable row can't hide every other saved setting.
     *
     * @return array<string, array<string, string>>
     */
    private static function load(): array
    {
        self::$unreadable = [];
        self::$loadError = null;
        try {
            // Read straight from the database (a handful of rows), so a cache problem can never hide saved settings.
            $encrypted = DB::table('integration_settings')->pluck('values', 'key')->all();
        } catch (Throwable $e) {
            // Before the table exists (fresh install, migrations) nothing is laid over; otherwise say why.
            self::$loadError = mb_substr($e->getMessage(), 0, 200);

            return [];
        }
        $out = [];
        foreach ((array) $encrypted as $key => $value) {
            try {
                $decoded = json_decode(Crypt::decryptString(is_string($value) ? $value : ''), true);
            } catch (Throwable) {
                self::$unreadable[] = (string) $key;
                Log::warning("Integration settings for {$key} could not be decrypted; they need saving again.");

                continue;
            }
            $out[(string) $key] = is_array($decoded) ? array_filter($decoded, fn ($v, $k) => is_string($v) && is_string($k), ARRAY_FILTER_USE_BOTH) : [];
        }

        return $out;
    }

    /**
     * What's saved for an integration, for diagnosing (field names only, never values).
     *
     * @return array{load_error: string|null, unreadable: bool, saved_fields: list<string>}
     */
    public function diagnose(string $integration): array
    {
        return ['load_error' => self::$loadError, 'unreadable' => $this->unreadable($integration), 'saved_fields' => array_keys(self::$saved[$integration] ?? [])];
    }

    /** True when this integration has saved values the server can no longer read. */
    public function unreadable(string $integration): bool
    {
        return in_array($integration, self::$unreadable, true);
    }

    /** Where a field's value comes from: "page", "server" or null (not set). */
    public function source(string $integration, string $field): ?string
    {
        if (isset(self::$saved[$integration][$field])) {
            return 'page';
        }
        $definition = self::field($integration, $field);
        $server = $definition !== null ? (self::$server[$definition['config']] ?? config($definition['config'])) : null;

        return self::text($server) !== null ? 'server' : null;
    }

    /** The value in use now (secrets included: for the server only, never for the browser). */
    public function current(string $integration, string $field): ?string
    {
        $definition = self::field($integration, $field);

        if ($definition === null) {
            return null;
        }
        $value = config($definition['config']);
        // Sprint 53.2 (owner, 22 Dec 2026): demo mode swaps the mailer for its capture; show the one chosen here.
        if ($definition['config'] === 'mail.default' && $value === 'demo') {
            $value = config('soldly.demo.mailer');
        }
        if ($definition['cast'] === 'bool') {
            return $value ? 'yes' : 'no';
        }

        return self::text($value);
    }

    /** A config value as text: lists (webhook secrets) joined with commas; blank as null. */
    private static function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /** @return array{name: string, config: string, cast: string|null, readonly: bool}|null */
    private static function field(string $integration, string $field): ?array
    {
        foreach (IntegrationCatalog::find($integration)['fields'] ?? [] as $definition) {
            if ($definition['name'] === $field) {
                return $definition;
            }
        }

        return null;
    }

    /** Whether the fields the chosen option needs are all set, from the page or the server. */
    public function connected(string $integration): bool
    {
        $definition = IntegrationCatalog::find($integration);
        if ($definition === null) {
            return false;
        }
        $choice = $definition['switch'] !== null ? (string) $this->current($integration, $definition['switch']) : '*';
        $needed = $definition['required'][$choice] ?? null;
        if ($needed === null) {
            return false; // "off", or a choice that needs nothing set up
        }

        return collect($needed)->every(fn (string $field) => $this->current($integration, $field) !== null);
    }

    /**
     * Saves what the super admin entered. A secret left blank keeps its saved value; "clear"
     * removes a field so the server's value (if any) applies again.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $clear
     * @return list<string> the fields that changed
     */
    public function save(string $integration, array $input, array $clear, User $by): array
    {
        $definition = IntegrationCatalog::find($integration);
        abort_if($definition === null, 404);
        $row = IntegrationSetting::query()->firstOrNew(['key' => $integration]);
        try {
            $values = (array) ($row->getAttribute('values') ?? []); // decrypts: throws if saved with an old key
        } catch (Throwable) {
            // Saved with an old key and unreadable: start a fresh row with what's entered now.
            IntegrationSetting::query()->where('key', $integration)->delete();
            $row = new IntegrationSetting(['key' => $integration]);
            $values = [];
        }
        $changed = [];
        foreach ($definition['fields'] as $field) {
            $name = $field['name'];
            if ($field['readonly']) {
                continue; // set on the server only
            }
            if (in_array($name, $clear, true)) {
                if (array_key_exists($name, $values)) {
                    unset($values[$name]);
                    $changed[] = $name;
                }

                continue;
            }
            $value = is_scalar($input[$name] ?? null) ? trim((string) $input[$name]) : '';
            if ($value === '' || ($value === ($values[$name] ?? null))) {
                continue; // blank keeps what is saved (secrets are never sent back to be re-saved)
            }
            $values[$name] = $value;
            $changed[] = $name;
        }
        if ($changed === []) {
            return [];
        }
        $row->forceFill(['values' => $values, 'updated_by' => $by->id, 'tested_at' => null, 'test_ok' => null, 'test_message' => null])->save();
        $this->refresh();
        app(AuditLogger::class)->log('integration.updated', $row, [], ['integration' => $integration, 'fields' => $changed], $by); // names only, never values

        return $changed;
    }

    /** @param array{ok: bool, message: string} $result */
    public function recordTest(string $integration, array $result, User $by): void
    {
        $row = IntegrationSetting::query()->firstOrNew(['key' => $integration]);
        try {
            $values = (array) ($row->getAttribute('values') ?? []);
        } catch (Throwable) {
            IntegrationSetting::query()->where('key', $integration)->delete();
            $row = new IntegrationSetting(['key' => $integration]);
            $values = [];
        }
        $row->forceFill(['values' => $values, 'tested_at' => now(), 'test_ok' => $result['ok'], 'test_message' => mb_substr($result['message'], 0, 500)])->save();
        $this->refresh(false);
        app(AuditLogger::class)->log('integration.tested', $row, [], ['integration' => $integration, 'ok' => $result['ok']], $by);
    }

    /** Clears the cache, lays the settings over the config again, and tells workers to restart. */
    private function refresh(bool $restartWorkers = true): void
    {
        Cache::forget(self::CACHE_KEY);
        self::apply(app('config'), false);
        if ($restartWorkers && ! app()->runningUnitTests()) {
            Artisan::call('queue:restart');
        }
    }

    /** "set, ending 1a2b" for the browser: never the secret itself. */
    public static function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_strlen($value) > 8 ? '•••• '.mb_substr($value, -4) : '••••';
    }
}
