<?php

namespace App\Domain\Shared\Features;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Illuminate\Support\Facades\Cache;

/**
 * Answers "is this feature on?" for the platform or for one agency.
 *
 * Order of precedence: agency override, then the platform setting in the database, then the
 * default in config/features.php. Unknown features are off.
 */
class FeatureManager
{
    private const CACHE_KEY = 'features.state';

    public function __construct(
        private readonly CurrentAgency $currentAgency,
        private readonly AuditLogger $audit,
    ) {}

    public function enabled(string $key, ?Agency $agency = null): bool
    {
        $agencyId = $agency !== null ? $agency->id : $this->currentAgency->id();
        $state = $this->state();

        if ($agencyId !== null && isset($state['overrides'][$key][$agencyId])) {
            return $state['overrides'][$key][$agencyId];
        }

        if (array_key_exists($key, $state['platform'])) {
            return $state['platform'][$key];
        }

        return (bool) (config("features.{$key}.enabled") ?? false);
    }

    /**
     * Every known feature and whether it is on, for the given or current agency.
     *
     * @return array<string, bool>
     */
    public function all(?Agency $agency = null): array
    {
        /** @var array<string, mixed> $configured */
        $configured = (array) config('features', []);
        $keys = array_unique(array_merge(array_keys($configured), array_keys($this->state()['platform'])));
        $flags = [];

        foreach ($keys as $key) {
            $flags[$key] = $this->enabled($key, $agency);
        }

        ksort($flags);

        return $flags;
    }

    public function setForPlatform(string $key, bool $enabled): void
    {
        $feature = $this->feature($key);
        $old = $feature->enabled;
        $feature->update(['enabled' => $enabled]);
        $this->audit->log('feature.platform_changed', $feature, ['enabled' => $old], ['enabled' => $enabled]);
        $this->flush();
    }

    public function setForAgency(string $key, Agency $agency, bool $enabled): void
    {
        $feature = $this->feature($key);
        FeatureOverride::query()->updateOrCreate(
            ['feature_id' => $feature->id, 'agency_id' => $agency->id],
            ['enabled' => $enabled],
        );
        $this->audit->log('feature.agency_changed', $feature, [], ['agency_id' => $agency->id, 'enabled' => $enabled]);
        $this->flush();
    }

    public function clearAgencyOverride(string $key, Agency $agency): void
    {
        FeatureOverride::query()
            ->where('agency_id', $agency->id)
            ->whereHas('feature', fn ($query) => $query->where('key', $key))
            ->delete();
        $this->flush();
    }

    /**
     * Create any features from config/features.php that are not in the database yet.
     */
    public function sync(): void
    {
        /** @var array<string, array{description?: string, enabled?: bool}> $configured */
        $configured = (array) config('features', []);

        foreach ($configured as $key => $definition) {
            Feature::query()->firstOrCreate(
                ['key' => $key],
                ['description' => $definition['description'] ?? null, 'enabled' => (bool) ($definition['enabled'] ?? false)],
            );
        }

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function feature(string $key): Feature
    {
        return Feature::query()->firstOrCreate(
            ['key' => $key],
            ['description' => config("features.{$key}.description"), 'enabled' => (bool) (config("features.{$key}.enabled") ?? false)],
        );
    }

    /**
     * @return array{platform: array<string, bool>, overrides: array<string, array<int, bool>>}
     */
    private function state(): array
    {
        /** @var array{platform: array<string, bool>, overrides: array<string, array<int, bool>>} */
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            $platform = [];
            $overrides = [];

            foreach (Feature::query()->with('overrides')->get() as $feature) {
                $platform[$feature->key] = $feature->enabled;

                foreach ($feature->overrides as $override) {
                    $overrides[$feature->key][$override->agency_id] = $override->enabled;
                }
            }

            return ['platform' => $platform, 'overrides' => $overrides];
        });
    }
}
