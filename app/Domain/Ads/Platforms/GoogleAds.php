<?php

namespace App\Domain\Ads\Platforms;

use App\Domain\Ads\AdCampaign;
use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google display ads through the Google Ads API (Sprint 33.8): a responsive display ad around the
 * suburb, with a daily budget. Contacts aren't uploaded to Google.
 */
class GoogleAds implements AdPlatform
{
    public function key(): string
    {
        return 'google';
    }

    public function configured(array $account): bool
    {
        foreach (['customer_id', 'developer_token', 'client_id', 'client_secret', 'refresh_token'] as $k) {
            if (($account[$k] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    public function launch(AdCampaign $ad, array $account, array $extra): array
    {
        $token = $this->access($account);
        $name = (Brand::name().' ').$ad->token;
        $budget = $this->mutate($account, $token, 'campaignBudgets', ['create' => ['name' => $name, 'amountMicros' => (string) ($ad->dailyCents() * 10000), 'deliveryMethod' => 'STANDARD', 'explicitlyShared' => false]]);
        $campaign = $this->mutate($account, $token, 'campaigns', ['create' => ['name' => $name, 'status' => 'ENABLED', 'advertisingChannelType' => 'DISPLAY', 'campaignBudget' => $budget,
            'startDate' => $ad->starts_on->format('Y-m-d'), 'endDate' => $ad->ends_on->format('Y-m-d'), 'targetSpend' => (object) [], 'containsEuPoliticalAdvertising' => 'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING']]);
        $centre = $ad->audience['centre'] ?? null;
        if ($centre !== null) {
            $this->mutate($account, $token, 'campaignCriteria', ['create' => ['campaign' => $campaign, 'proximity' => [
                'geoPoint' => ['latitudeInMicroDegrees' => (int) round($centre['lat'] * 1e6), 'longitudeInMicroDegrees' => (int) round($centre['lng'] * 1e6)],
                'radius' => max(5, (int) ($ad->audience['radius_km'] ?? 15)), 'radiusUnits' => 'KILOMETERS']]]);
        }
        $group = $this->mutate($account, $token, 'adGroups', ['create' => ['name' => $name, 'campaign' => $campaign, 'status' => 'ENABLED', 'type' => 'DISPLAY_STANDARD']]);
        $square = $this->mutate($account, $token, 'assets', ['create' => ['name' => $name.' square', 'imageAsset' => ['data' => $extra['images']['square'] ?? '']]]);
        $wide = $this->mutate($account, $token, 'assets', ['create' => ['name' => $name.' wide', 'imageAsset' => ['data' => $extra['images']['link'] ?? $extra['images']['square'] ?? '']]]);
        $adRes = $this->mutate($account, $token, 'adGroupAds', ['create' => ['adGroup' => $group, 'status' => 'ENABLED', 'ad' => ['finalUrls' => [$extra['landing']], 'responsiveDisplayAd' => [
            'headlines' => [['text' => mb_substr((string) ($ad->creative['headline'] ?? ''), 0, 30)]], 'longHeadline' => ['text' => mb_substr((string) ($ad->creative['long_headline'] ?? $ad->creative['headline'] ?? ''), 0, 90)],
            'descriptions' => [['text' => mb_substr((string) ($ad->creative['description'] ?? ''), 0, 90)]], 'businessName' => mb_substr((string) ($account['business_name'] ?? (Brand::name())), 0, 25),
            'marketingImages' => [['asset' => $wide]], 'squareMarketingImages' => [['asset' => $square]],
        ]]]]);

        return ['campaign' => $campaign, 'ad' => $adRes];
    }

    public function setRunning(AdCampaign $ad, array $account, bool $running): void
    {
        $campaign = $ad->external['google']['campaign'] ?? null;
        if ($campaign !== null) {
            $this->call($account, $this->access($account), 'campaigns:mutate', ['operations' => [['update' => ['resourceName' => $campaign, 'status' => $running ? 'ENABLED' : 'PAUSED'], 'updateMask' => 'status']]]);
        }
    }

    public function insights(AdCampaign $ad, array $account): array
    {
        $campaign = $ad->external['google']['campaign'] ?? null;
        if ($campaign === null) {
            return ['reach' => 0, 'impressions' => 0, 'clicks' => 0, 'spend_cents' => 0];
        }
        $rows = (array) $this->call($account, $this->access($account), 'googleAds:search', ['query' => "SELECT metrics.impressions, metrics.clicks, metrics.cost_micros FROM campaign WHERE campaign.resource_name = '".str_replace("'", '', $campaign)."'"])->json('results', []);
        $m = (array) (($rows[0] ?? [])['metrics'] ?? []);

        return ['reach' => 0, 'impressions' => (int) ($m['impressions'] ?? 0), 'clicks' => (int) ($m['clicks'] ?? 0), 'spend_cents' => (int) round(((int) ($m['costMicros'] ?? 0)) / 10000)];
    }

    /**
     * @param  array<string, string>  $account
     * @param  array<string, mixed>  $operation
     */
    private function mutate(array $account, string $token, string $resource, array $operation): string
    {
        return (string) $this->call($account, $token, "{$resource}:mutate", ['operations' => [$operation]])->json('results.0.resourceName');
    }

    /** @param  array<string, string>  $account */
    private function access(array $account): string
    {
        try {
            $token = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', ['client_id' => $account['client_id'], 'client_secret' => $account['client_secret'],
                'refresh_token' => $account['refresh_token'], 'grant_type' => 'refresh_token'])->json('access_token');
        } catch (Throwable $e) {
            throw new AdsFailed('Couldn’t reach Google: '.mb_substr($e->getMessage(), 0, 120));
        }
        if (! is_string($token)) {
            throw new AdsFailed('Google stopped access to the ad account. Connect it again.');
        }

        return $token;
    }

    /**
     * @param  array<string, string>  $account
     * @param  array<string, mixed>  $body
     */
    private function call(array $account, string $token, string $path, array $body): Response
    {
        $url = rtrim((string) config('ads.google.base_url', 'https://googleads.googleapis.com/v18'), '/').'/customers/'.preg_replace('/\D/', '', $account['customer_id']).'/'.$path;
        try {
            $response = Http::timeout(30)->withToken($token)->withHeaders(array_filter(['developer-token' => $account['developer_token'], 'login-customer-id' => preg_replace('/\D/', '', $account['manager_id'] ?? '') ?: null]))->post($url, $body);
        } catch (Throwable $e) {
            throw new AdsFailed('Couldn’t reach Google: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->failed()) {
            throw new AdsFailed('Google said no: '.mb_substr((string) ($response->json('error.message') ?? $response->status()), 0, 200));
        }

        return $response;
    }
}
