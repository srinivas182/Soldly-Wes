<?php

namespace App\Domain\Mobile;

use App\Domain\Shared\Settings\Settings;

/**
 * Sprint 15B.3: links in emails and texts open in the app when it is installed. Phones check two
 * files on the site: Android's assetlinks.json and Apple's apple-app-site-association. Both come
 * from Admin → Phone apps (15B.4), or the server .env until that is filled in.
 */
class AppLinks
{
    public const APP_ID = 'mobile.app_id';

    public const ANDROID_FINGERPRINTS = 'mobile.android_sha256';

    public const APPLE_TEAM_ID = 'mobile.apple_team_id';

    /** Pages that never open in the app: payments, sign-in links from other devices, files and APIs. */
    public const NOT_IN_APP = ['/api/*', '/webhooks/*', '/sre-payments/*', '/packages/buy*', '/storage/*', '/build/*'];

    public function __construct(private readonly Settings $settings) {}

    public function appId(): ?string
    {
        $id = trim((string) ($this->settings->get(self::APP_ID) ?? config('services.mobile.app_id', '')));

        return preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/i', $id) === 1 ? $id : null;
    }

    /** @return list<string> SHA-256 fingerprints of the Android signing keys (Play App Signing and upload key) */
    public function androidFingerprints(): array
    {
        $raw = (string) ($this->settings->get(self::ANDROID_FINGERPRINTS) ?? config('services.mobile.android_sha256', ''));
        $out = [];
        foreach (preg_split('/[\s,]+/', strtoupper($raw)) ?: [] as $fp) {
            if (preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $fp) === 1) {
                $out[] = $fp;
            }
        }

        return array_values(array_unique($out));
    }

    public function appleTeamId(): ?string
    {
        $team = strtoupper(trim((string) ($this->settings->get(self::APPLE_TEAM_ID) ?? config('services.mobile.apple_team_id', ''))));

        return preg_match('/^[A-Z0-9]{10}$/', $team) === 1 ? $team : null;
    }

    /** @return list<array<string, mixed>>|null null until the app id and a fingerprint are set */
    public function assetLinks(): ?array
    {
        $id = $this->appId();
        $prints = $this->androidFingerprints();
        if ($id === null || $prints === []) {
            return null;
        }

        return [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $id, 'sha256_cert_fingerprints' => $prints],
        ]];
    }

    /** @return array<string, mixed>|null null until the app id and Apple team id are set */
    public function appleAssociation(): ?array
    {
        $id = $this->appId();
        $team = $this->appleTeamId();
        if ($id === null || $team === null) {
            return null;
        }
        $components = array_map(fn (string $path) => ['/' => $path, 'exclude' => true], self::NOT_IN_APP);
        $components[] = ['/' => '/*'];

        return ['applinks' => ['details' => [['appIDs' => ["{$team}.{$id}"], 'components' => $components]]]];
    }
}
