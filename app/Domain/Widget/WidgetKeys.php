<?php

namespace App\Domain\Widget;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiClients;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Publishable keys for the website widget (Sprint 13.4): read-only, able to create only
 * enquiries and bookings, and working only on the sites the agency lists.
 */
class WidgetKeys
{
    /** What the WordPress plugin may do, through API v2 and webhooks. */
    public const WORDPRESS_SCOPES = ['listings:read', 'listings:sold', 'inspections:read', 'inspections:book', 'enquiries:write', 'agency:read', 'webhooks', 'changes'];

    public function __construct(private readonly AuditLogger $audit, private readonly ApiClients $clients) {}

    /**
     * @param  list<string>  $domains
     */
    public function create(Agency $agency, array $domains, User $by): string
    {
        $clean = self::domains($domains);
        $key = 'pk_live_'.Str::lower(Str::random(32));
        $id = DB::table('widget_keys')->insertGetId(['agency_id' => $agency->id, 'key' => $key, 'domains' => json_encode($clean), 'created_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->log('widget_key.created', $agency, [], ['key' => $id, 'domains' => $clean], $by);

        return $key;
    }

    /**
     * @param  list<string>  $domains
     */
    public function update(Agency $agency, int $id, array $domains, User $by): void
    {
        DB::table('widget_keys')->where('agency_id', $agency->id)->where('id', $id)->update(['domains' => json_encode(self::domains($domains)), 'updated_at' => now()]);
        $this->audit->log('widget_key.updated', $agency, [], ['key' => $id], $by);
    }

    public function revoke(Agency $agency, int $id, User $by): void
    {
        DB::table('widget_keys')->where('agency_id', $agency->id)->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        $this->audit->log('widget_key.revoked', $agency, [], ['key' => $id], $by);
    }

    /**
     * The agency's key for a site, if the site is allowed.
     *
     * @return array{id: int, agency_id: int, host: string}|null
     */
    public static function check(string $key, ?string $origin): ?array
    {
        $row = DB::table('widget_keys')->where('key', $key)->whereNull('revoked_at')->first();
        $host = $origin !== null ? strtolower((string) parse_url($origin, PHP_URL_HOST)) : '';
        if ($row === null || $host === '') {
            return null;
        }
        foreach ((array) json_decode((string) $row->domains, true) as $domain) {
            $domain = (string) $domain;
            $bare = str_starts_with($domain, '*.') ? substr($domain, 2) : $domain;
            if ($host === $bare || $host === 'www.'.$bare || (str_starts_with($domain, '*.') && str_ends_with($host, '.'.$bare))) {
                DB::table('widget_keys')->where('id', $row->id)->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<', now()->subHour()))->update(['last_used_at' => now()]);

                return ['id' => (int) $row->id, 'agency_id' => (int) $row->agency_id, 'host' => $host];
            }
        }

        return null;
    }

    /**
     * A key for the WordPress plugin: an API v2 client with what the plugin needs, shown once as
     * one string (client ID and secret) to paste into the plugin.
     */
    public function wordpress(Agency $agency, User $by): string
    {
        ['client' => $client, 'secret' => $secret] = $this->clients->create($agency, 'WordPress site', self::WORDPRESS_SCOPES, $by);

        return 'wp_'.$client->client_id.'.'.$secret;
    }

    /**
     * @param  list<string>  $domains
     * @return list<string>
     */
    public static function domains(array $domains): array
    {
        $clean = [];
        foreach ($domains as $i => $domain) {
            $d = strtolower(trim((string) $domain));
            $d = (string) preg_replace('#^https?://#', '', $d);
            $d = rtrim(explode('/', $d)[0], '.');
            if ($d === '') {
                continue;
            }
            if (! preg_match('/^(\*\.)?([a-z0-9-]+\.)+[a-z]{2,}$/', $d) && ! in_array($d, ['localhost'], true)) {
                throw ValidationException::withMessages(["domains.{$i}" => "“{$domain}” isn’t a website address. Use something like harbour.com.au."]);
            }
            $clean[] = str_starts_with($d, 'www.') ? substr($d, 4) : $d;
        }
        if ($clean === []) {
            throw ValidationException::withMessages(['domains' => 'Add the website the widget goes on.']);
        }

        return array_values(array_unique($clean));
    }
}
