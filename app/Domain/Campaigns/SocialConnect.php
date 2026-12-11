<?php

namespace App\Domain\Campaigns;

use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Connecting Facebook Pages, Instagram professional accounts and LinkedIn company pages
 * (Sprint 12.5), and reading each post's results. Each platform's app review is needed before
 * launch (see the Sprint 12 spec).
 */
class SocialConnect
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function configured(string $platform): bool
    {
        return $platform === 'meta'
            ? (string) config('campaigns.meta.app_id') !== '' && (string) config('campaigns.meta.app_secret') !== ''
            : (string) config('campaigns.linkedin.client_id') !== '' && (string) config('campaigns.linkedin.client_secret') !== '';
    }

    /** Where to send the principal to sign in and choose what SoldSolo may post to. */
    public function authorizeUrl(string $platform, string $state, string $redirect): string
    {
        if (! $this->configured($platform)) {
            throw ValidationException::withMessages(['social' => 'Posting to '.($platform === 'meta' ? 'Facebook and Instagram' : 'LinkedIn').' isn\'t switched on yet.']);
        }
        if ($platform === 'meta') {
            return (string) config('campaigns.meta.dialog').'?'.http_build_query(['client_id' => config('campaigns.meta.app_id'), 'redirect_uri' => $redirect,
                'state' => $state, 'response_type' => 'code', 'scope' => implode(',', (array) config('campaigns.meta.scopes'))]);
        }

        return rtrim((string) config('campaigns.linkedin.auth'), '/').'/authorization?'.http_build_query(['response_type' => 'code', 'client_id' => config('campaigns.linkedin.client_id'),
            'redirect_uri' => $redirect, 'state' => $state, 'scope' => implode(' ', (array) config('campaigns.linkedin.scopes'))]);
    }

    /**
     * Swap the code for tokens and save every page the person manages. Returns how many were added.
     *
     * @throws ValidationException
     */
    public function connect(string $platform, Agency $agency, string $code, string $redirect, User $by): int
    {
        try {
            $count = $platform === 'meta' ? $this->meta($agency, $code, $redirect) : $this->linkedin($agency, $code, $redirect);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['social' => 'We couldn\'t connect your account. Please try again.']);
        }
        $this->audit->log('social.connected', $agency, [], ['platform' => $platform, 'accounts' => $count], $by);

        return $count;
    }

    private function meta(Agency $agency, string $code, string $redirect): int
    {
        $graph = rtrim((string) config('campaigns.meta.graph'), '/');
        $short = Http::timeout(20)->get("{$graph}/oauth/access_token", ['client_id' => config('campaigns.meta.app_id'), 'client_secret' => config('campaigns.meta.app_secret'), 'redirect_uri' => $redirect, 'code' => $code])->throw();
        // A long-lived user token gives page tokens that don't expire.
        $long = Http::timeout(20)->get("{$graph}/oauth/access_token", ['grant_type' => 'fb_exchange_token', 'client_id' => config('campaigns.meta.app_id'),
            'client_secret' => config('campaigns.meta.app_secret'), 'fb_exchange_token' => (string) $short->json('access_token')])->throw();
        $pages = Http::timeout(20)->get("{$graph}/me/accounts", ['fields' => 'id,name,access_token,instagram_business_account{id,username}', 'access_token' => (string) $long->json('access_token')])->throw();
        $count = 0;
        foreach ((array) $pages->json('data') as $page) {
            if (! is_array($page) || ! isset($page['id'], $page['access_token'])) {
                continue;
            }
            $this->save($agency, 'facebook', (string) $page['id'], (string) ($page['name'] ?? 'Facebook Page'), (string) $page['access_token'], null);
            $count++;
            $ig = $page['instagram_business_account'] ?? null;
            if (is_array($ig) && isset($ig['id'])) {
                $this->save($agency, 'instagram', (string) $ig['id'], '@'.($ig['username'] ?? 'instagram'), (string) $page['access_token'], null);
                $count++;
            }
        }
        if ($count === 0) {
            throw ValidationException::withMessages(['social' => 'We didn\'t find a Facebook Page you manage. Choose your agency\'s Page when Facebook asks.']);
        }

        return $count;
    }

    private function linkedin(Agency $agency, string $code, string $redirect): int
    {
        $token = Http::asForm()->timeout(20)->post(rtrim((string) config('campaigns.linkedin.auth'), '/').'/accessToken', ['grant_type' => 'authorization_code', 'code' => $code,
            'redirect_uri' => $redirect, 'client_id' => config('campaigns.linkedin.client_id'), 'client_secret' => config('campaigns.linkedin.client_secret')])->throw();
        $access = (string) $token->json('access_token');
        $expires = now()->addSeconds((int) $token->json('expires_in', 5184000));
        $api = rtrim((string) config('campaigns.linkedin.api'), '/');
        $acls = Http::withToken($access)->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])->timeout(20)
            ->get("{$api}/v2/organizationAcls", ['q' => 'roleAssignee', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED', 'projection' => '(elements*(organization~(id,localizedName)))'])->throw();
        $count = 0;
        foreach ((array) $acls->json('elements') as $acl) {
            $org = is_array($acl) ? ($acl['organization~'] ?? null) : null;
            if (is_array($org) && isset($org['id'])) {
                $this->save($agency, 'linkedin', (string) $org['id'], (string) ($org['localizedName'] ?? 'LinkedIn page'), $access, $expires);
                $count++;
            }
        }
        if ($count === 0) {
            throw ValidationException::withMessages(['social' => 'We didn\'t find a LinkedIn page you administer.']);
        }

        return $count;
    }

    private function save(Agency $agency, string $provider, string $id, string $name, string $token, ?\DateTimeInterface $expires): void
    {
        $account = SocialAccount::query()->firstOrNew(['agency_id' => $agency->id, 'provider' => $provider, 'external_id' => $id]);
        $account->forceFill(['name' => mb_substr($name, 0, 160), 'token' => $token, 'expires_at' => $expires, 'status' => 'active', 'last_error' => null])->save();
    }

    public function disconnect(SocialAccount $account, User $by): void
    {
        $account->delete();
        $this->audit->log('social.disconnected', $account, [], ['provider' => $account->provider], $by);
    }

    /** Refresh results for posts from the last week. Returns how many were read. */
    public function refreshMetrics(): int
    {
        $items = CampaignItem::query()->with('account')->whereIn('channel', ['facebook', 'instagram', 'linkedin'])->where('status', 'sent')->whereNotNull('external_id')
            ->where('sent_at', '>=', now()->subDays((int) config('campaigns.metrics_days', 7)))
            ->where(fn ($q) => $q->whereNull('metrics_at')->orWhere('metrics_at', '<=', now()->subHours(6)))->limit(200)->get();
        $graph = rtrim((string) config('campaigns.meta.graph'), '/');
        foreach ($items as $item) {
            $account = $item->account;
            if ($account === null) {
                continue;
            }
            try {
                $metrics = match ($item->channel) {
                    'facebook' => $this->facebookMetrics($graph, (string) $item->external_id, $account->token),
                    'instagram' => $this->instagramMetrics($graph, (string) $item->external_id, $account->token),
                    default => $this->linkedinMetrics($account, (string) $item->external_id),
                };
                $item->forceFill(['metrics' => $metrics, 'metrics_at' => now()])->save();
            } catch (Throwable) {
                $item->forceFill(['metrics_at' => now()])->save();
            }
        }

        return $items->count();
    }

    /**
     * @return array{reach: int, clicks: int}
     */
    private function facebookMetrics(string $graph, string $id, string $token): array
    {
        $data = Http::timeout(20)->get("{$graph}/{$id}/insights", ['metric' => 'post_impressions_unique,post_clicks', 'access_token' => $token])->throw()->json('data');
        $values = [];
        foreach ((array) $data as $row) {
            if (is_array($row)) {
                $values[(string) ($row['name'] ?? '')] = (int) ($row['values'][0]['value'] ?? 0);
            }
        }

        return ['reach' => $values['post_impressions_unique'] ?? 0, 'clicks' => $values['post_clicks'] ?? 0];
    }

    /**
     * @return array{reach: int, clicks: int}
     */
    private function instagramMetrics(string $graph, string $id, string $token): array
    {
        $data = Http::timeout(20)->get("{$graph}/{$id}/insights", ['metric' => 'reach', 'access_token' => $token])->throw()->json('data');

        return ['reach' => (int) (((array) $data)[0]['values'][0]['value'] ?? 0), 'clicks' => 0];
    }

    /**
     * @return array{reach: int, clicks: int}
     */
    private function linkedinMetrics(SocialAccount $account, string $id): array
    {
        $api = rtrim((string) config('campaigns.linkedin.api'), '/');
        $data = Http::withToken($account->token)->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])->timeout(20)
            ->get("{$api}/v2/organizationalEntityShareStatistics", ['q' => 'organizationalEntity', 'organizationalEntity' => 'urn:li:organization:'.$account->external_id, 'ugcPosts[0]' => $id])->throw()->json('elements.0.totalShareStatistics');

        return ['reach' => (int) (is_array($data) ? ($data['uniqueImpressionsCount'] ?? 0) : 0), 'clicks' => (int) (is_array($data) ? ($data['clickCount'] ?? 0) : 0)];
    }

    /**
     * Connected accounts for the settings page (no tokens).
     *
     * @return list<array{id: int, provider: string, label: string, name: string, enabled: bool, status: string, error: string|null, expires: string|null}>
     */
    public function present(Agency $agency): array
    {
        return array_values(SocialAccount::query()->where('agency_id', $agency->id)->orderBy('provider')->orderBy('name')->get()
            ->map(fn (SocialAccount $a) => ['id' => $a->id, 'provider' => $a->provider, 'label' => SocialAccount::PROVIDERS[$a->provider] ?? $a->provider, 'name' => $a->name,
                'enabled' => $a->enabled, 'status' => $a->status, 'error' => $a->last_error, 'expires' => $a->expires_at?->toDateString()])->all());
    }
}
