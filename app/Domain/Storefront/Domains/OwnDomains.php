<?php

namespace App\Domain\Storefront\Domains;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Brand\BrandKits;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Notifications\DomainNotice;
use App\Models\User;
use App\Support\Brand;
use App\Support\LegacyHosts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agencies' own domains for their storefront (Sprint 12.4).
 *
 * The agency adds www (a CNAME to the edge host) and the bare domain (A records to the edge
 * servers), plus a TXT record that proves the domain is theirs. SoldSolo checks the records itself.
 * Once they are right the domain goes live: the edge server issues a certificate on the first
 * visit (it asks tlsAllowed() first), the SoldSolo address redirects to it, and every link uses it.
 * A daily check catches a domain that stops pointing at SoldSolo: links fall back to the SoldSolo
 * address and the principal is told how to fix it.
 */
class OwnDomains
{
    /** Plans with own domains (Pro already promises "Storefront on your own domain"). */
    public const PLANS = ['pro', 'network', ...SoloPlans::WITH_OWN_DOMAIN];

    public function __construct(
        private readonly DnsLookup $dns,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly PlanLimits $plans,
        private readonly BrandKits $kits,
    ) {}

    public function allowed(Agency $agency): bool
    {
        return $this->plans->onPlan($agency, self::PLANS);
    }

    /** The domain without www, lower case, or a validation error in plain words. */
    public static function normalise(string $input): string
    {
        $domain = Str::lower(trim($input));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $domain = rtrim(explode('/', $domain)[0], '.');
        $domain = Str::startsWith($domain, 'www.') ? Str::after($domain, 'www.') : $domain;
        if (! preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            throw ValidationException::withMessages(['domain' => 'Enter a domain like harbourrealty.com.au, without http or a page path.']);
        }
        foreach ([config('soldly.domains.platform'), config('soldly.domains.house'), config('soldly.domains.storefront_base'), config('soldly.domains.edge_host')] as $ours) {
            $ours = Str::lower((string) $ours);
            if ($ours !== '' && ($domain === $ours || Str::endsWith($domain, '.'.$ours) || Str::endsWith($ours, '.'.$domain))) {
                throw ValidationException::withMessages(['domain' => 'That is one of '.Brand::name().'\'s own addresses. Enter your agency\'s domain.']);
            }
        }

        return $domain;
    }

    /**
     * @return Collection<int, StorefrontDomain>
     */
    public function hosts(Storefront $storefront): Collection
    {
        return StorefrontDomain::query()->where('storefront_id', $storefront->id)->orderBy('kind')->get();
    }

    /** @throws ValidationException */
    public function add(Storefront $storefront, string $input, User $by): void
    {
        $agency = Agency::query()->findOrFail($storefront->agency_id);
        if (! $this->allowed($agency)) {
            throw ValidationException::withMessages(['domain' => 'Your own domain is part of the Pro, Network, Solo Pro and Solo Max plans. Change plan in Billing to add one.']);
        }
        if ($this->hosts($storefront)->isNotEmpty()) {
            throw ValidationException::withMessages(['domain' => 'Remove your current domain before adding another.']);
        }
        $domain = self::normalise($input);
        if (StorefrontDomain::query()->whereIn('host', [$domain, 'www.'.$domain])->exists()
            || Storefront::query()->whereIn('domain', [$domain, 'www.'.$domain])->exists()) {
            throw ValidationException::withMessages(['domain' => 'That domain is already connected to a '.Brand::name().' storefront. Contact us if it\'s yours.']);
        }
        $token = Str::lower(Str::random(32));
        DB::transaction(function () use ($storefront, $domain, $token): void {
            foreach (['bare' => $domain, 'www' => 'www.'.$domain] as $kind => $host) {
                StorefrontDomain::query()->create(['storefront_id' => $storefront->id, 'host' => $host, 'kind' => $kind, 'token' => $token]);
            }
        });
        $this->audit->log('domain.added', $storefront, [], ['domain' => $domain], $by);
        $this->check($storefront);
    }

    /**
     * The records to add, for the instructions.
     *
     * @return list<array{type: string, name: string, value: string, why: string}>
     */
    public function records(Storefront $storefront): array
    {
        $hosts = $this->hosts($storefront);
        $bare = $hosts->firstWhere('kind', 'bare');
        if ($bare === null) {
            return [];
        }
        $out = [
            ['type' => 'CNAME', 'name' => 'www', 'value' => (string) config('soldly.domains.edge_host'), 'why' => 'Sends www.'.$bare->host.' to your storefront.'],
        ];
        foreach ((array) config('soldly.domains.edge_ips') as $ip) {
            $out[] = ['type' => 'A', 'name' => '@', 'value' => (string) $ip, 'why' => 'Sends '.$bare->host.' (without www) to your storefront. Add both.'];
        }
        $out[] = ['type' => 'TXT', 'name' => '_soldly', 'value' => 'soldly-verify='.$bare->token, 'why' => 'Shows the domain is yours.'];

        return $out;
    }

    /**
     * Check the records now. Returns the problems in plain words (none when it's working).
     *
     * @return list<string>
     */
    public function check(Storefront $storefront): array
    {
        $hosts = $this->hosts($storefront);
        $bare = $hosts->firstWhere('kind', 'bare');
        if ($bare === null) {
            return [];
        }
        $edgeHost = Str::lower((string) config('soldly.domains.edge_host'));
        $edgeIps = array_map('strval', (array) config('soldly.domains.edge_ips'));
        $problems = [];

        $txt = $this->dns->records('_soldly.'.$bare->host, 'TXT');
        $owned = in_array('soldly-verify='.$bare->token, $txt, true);
        if (! $owned) {
            $problems[] = $txt === []
                ? 'We can\'t see the TXT record named _soldly yet. New records can take up to an hour to show.'
                : 'The TXT record named _soldly has a different value. Copy it again from this page.';
        }

        $results = [];
        foreach ($hosts as $row) {
            $cname = $this->dns->records($row->host, 'CNAME');
            $ips = $this->dns->records($row->host, 'A');
            $ok = in_array($edgeHost, $cname, true) || ($ips !== [] && array_diff($ips, $edgeIps) === []);
            if (! $ok) {
                $label = $row->kind === 'www' ? 'www.'.$bare->host : $bare->host;
                $problems[] = match (true) {
                    $cname !== [] => "{$label} points to {$cname[0]}. Change it to {$edgeHost}.",
                    $ips !== [] => "{$label} points to ".implode(', ', $ips).' (probably your old website). Change it to '.implode(' and ', $edgeIps).'.',
                    default => "We can't find a record for {$label} yet.",
                };
            }
            $results[$row->id] = $ok && $owned;
        }

        $agency = Agency::query()->find($storefront->agency_id);
        $wasLive = $storefront->domain !== null && $hosts->contains(fn (StorefrontDomain $d) => $d->host === $storefront->domain);
        $live = null;
        foreach ($hosts as $row) {
            $ok = $results[$row->id] ?? false;
            $status = match (true) {
                $ok => 'active',
                $row->status === 'waiting' => 'waiting',
                default => 'failing',
            };
            $row->forceFill([
                'dns_ok' => $ok,
                'status' => $status,
                'last_checked_at' => now(),
                'last_error' => $ok ? null : mb_substr(implode(' ', $problems), 0, 400),
                'activated_at' => $ok ? ($row->activated_at ?? now()) : $row->activated_at,
                'failing_since' => $status === 'failing' ? ($row->failing_since ?? now()) : null,
            ])->save();
            if ($ok && ($live === null || $row->kind === 'www')) {
                $live = $row->host; // www is preferred when both work
            }
        }

        // The canonical host: links and redirects use it while it works.
        if ($storefront->domain !== $live) {
            $storefront->forceFill(['domain' => $live])->save();
            if ($agency !== null) {
                $this->kits->remake($agency); // QR codes and links on pieces use the new address
                $this->outbox->record('storefront', $storefront->id, $live !== null ? 'domain.activated' : 'domain.failing', ['host' => $live ?? $bare->host], $agency->id);
                if ($live !== null && ! $wasLive) {
                    $this->tell($agency, 'live', $live, []);
                } elseif ($live === null && $wasLive) {
                    $this->tell($agency, 'failing', $bare->host, $problems);
                }
            }
        }

        return $problems;
    }

    /** Pending domains every few minutes for a week; live domains once a day. */
    public function checkDue(): int
    {
        $pendingSince = now()->subDays((int) config('soldly.domains.pending_days', 7));
        $ids = StorefrontDomain::query()
            ->where(fn ($q) => $q->where('status', 'waiting')->where('created_at', '>=', $pendingSince))
            ->orWhere(fn ($q) => $q->whereIn('status', ['active', 'failing'])->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subDay())))
            ->distinct()->pluck('storefront_id');
        foreach ($ids as $id) {
            $storefront = Storefront::query()->whereKey((int) $id)->first();
            if ($storefront !== null) {
                $this->check($storefront);
            }
        }

        return $ids->count();
    }

    public function remove(Storefront $storefront, User $by): void
    {
        $hosts = $this->hosts($storefront);
        if ($hosts->isEmpty()) {
            return;
        }
        DB::transaction(function () use ($storefront): void {
            StorefrontDomain::query()->where('storefront_id', $storefront->id)->delete();
            $storefront->forceFill(['domain' => null])->save();
        });
        $this->audit->log('domain.removed', $storefront, [], ['hosts' => $hosts->pluck('host')->all()], $by);
        if (($agency = Agency::query()->find($storefront->agency_id)) !== null) {
            $this->kits->remake($agency);
        }
    }

    /**
     * Whether the edge server may get a certificate for a host: only agencies' own domains that
     * are live (or were live and are being checked), and existing storefront addresses.
     */
    public function tlsAllowed(string $host): bool
    {
        $host = Str::lower(rtrim($host, '.'));
        if (StorefrontDomain::query()->where('host', $host)->whereIn('status', ['active', 'failing'])->exists()) {
            return true;
        }
        // Network agents' own domains (Sprint 18.2), bare and www.
        if (AgentSite::query()->where('domain', Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host)->whereIn('domain_status', ['active', 'failing'])->exists()) {
            return true;
        }
        $base = Str::lower((string) config('soldly.domains.storefront_base'));
        if ($base !== '' && Str::endsWith($host, '.'.$base)) {
            $slug = Str::beforeLast($host, '.'.$base);
            // Storefronts may share the platform domain (Sprint 18.8), so a miss here falls
            // through to SoldSolo's own hosts (homes., developers.) below.
            if (! str_contains($slug, '.') && Storefront::query()->where('slug', $slug)->exists()) {
                return true;
            }
        }
        if (app(LegacyHosts::class)->isLegacy($host)) {
            return true; // old addresses keep their certificates while they redirect (Sprint 32.3)
        }
        $platform = [
            Str::lower((string) config('soldly.domains.platform')),
            Str::lower((string) config('soldly.domains.house')),
            Str::lower((string) config('soldly.domains.developers')),
        ];

        return in_array($host, $platform, true) || in_array(Str::after($host, 'www.'), $platform, true);
    }

    /**
     * @param  list<string>  $problems
     */
    private function tell(Agency $agency, string $what, string $host, array $problems): void
    {
        $emails = $agency->principals()->pluck('email')->filter()->unique()->values()->all();
        if ($emails !== []) {
            Notification::route('mail', $emails)->notify(new DomainNotice($what, $host, $problems));
        }
    }
}
