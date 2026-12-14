<?php

namespace App\Domain\Ads\Platforms;

use App\Domain\Ads\AdCampaign;
use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Facebook and Instagram through Meta's Marketing API (Sprint 33.8). Property ads use Meta's
 * housing special ad category: location targeting is a radius of at least 15 km, with no age,
 * gender or postcode narrowing. Contacts are uploaded only as SHA-256 hashes.
 */
class MetaAds implements AdPlatform
{
    public function key(): string
    {
        return 'meta';
    }

    public function configured(array $account): bool
    {
        return ($account['account_id'] ?? '') !== '' && ($account['token'] ?? '') !== '' && ($account['page_id'] ?? '') !== '';
    }

    public function launch(AdCampaign $ad, array $account, array $extra): array
    {
        $act = 'act_'.preg_replace('/^act_/', '', $account['account_id']);
        $name = (Brand::name().' ').$ad->token;
        $category = (string) config('ads.meta.special_ad_category', 'HOUSING');
        $campaign = $this->post($account, "/{$act}/campaigns", ['name' => $name, 'objective' => 'OUTCOME_TRAFFIC', 'status' => 'ACTIVE',
            'special_ad_categories' => json_encode($category !== '' ? [$category] : []), 'special_ad_category_country' => json_encode(['AU'])])->json('id');
        $audiences = [];
        if ($extra['emails'] !== []) {
            $audience = (string) $this->post($account, "/{$act}/customaudiences", ['name' => $name.' contacts', 'subtype' => 'CUSTOM', 'customer_file_source' => 'USER_PROVIDED_ONLY'])->json('id');
            $this->post($account, "/{$audience}/users", ['payload' => json_encode(['schema' => ['EMAIL_SHA256'], 'data' => array_map(fn (string $e) => [hash('sha256', $e)], $extra['emails'])])]);
            $audiences[] = ['id' => $audience];
        }
        $centre = $ad->audience['centre'] ?? null;
        $targeting = ['geo_locations' => $centre !== null
            ? ['custom_locations' => [['latitude' => $centre['lat'], 'longitude' => $centre['lng'], 'radius' => max(15, (int) ($ad->audience['radius_km'] ?? 15)), 'distance_unit' => 'kilometer']]]
            : ['countries' => ['AU']]] + ($audiences !== [] ? ['custom_audiences' => $audiences] : []);
        $adset = $this->post($account, "/{$act}/adsets", ['name' => $name, 'campaign_id' => (string) $campaign, 'lifetime_budget' => $ad->budget_cents,
            'start_time' => $ad->starts_on->copy()->setTimezone('Australia/Sydney')->startOfDay()->toIso8601String(), 'end_time' => $ad->ends_on->copy()->setTimezone('Australia/Sydney')->endOfDay()->toIso8601String(),
            'billing_event' => 'IMPRESSIONS', 'optimization_goal' => 'LINK_CLICKS', 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', 'targeting' => json_encode($targeting), 'status' => 'ACTIVE'])->json('id');
        $image = $this->post($account, "/{$act}/adimages", ['bytes' => $extra['images']['square'] ?? ''])->json('images.bytes.hash');
        $creative = $this->post($account, "/{$act}/adcreatives", ['name' => $name, 'object_story_spec' => json_encode(['page_id' => $account['page_id'], 'link_data' => [
            'link' => $extra['landing'], 'message' => $ad->creative['text'] ?? '', 'name' => $ad->creative['headline'] ?? '', 'description' => $ad->creative['description'] ?? '',
            'image_hash' => (string) $image, 'call_to_action' => ['type' => 'LEARN_MORE'],
        ]])])->json('id');
        $adId = $this->post($account, "/{$act}/ads", ['name' => $name, 'adset_id' => (string) $adset, 'creative' => json_encode(['creative_id' => (string) $creative]), 'status' => 'ACTIVE'])->json('id');

        return ['campaign_id' => (string) $campaign, 'adset_id' => (string) $adset, 'ad_id' => (string) $adId];
    }

    public function setRunning(AdCampaign $ad, array $account, bool $running): void
    {
        $id = $ad->external['meta']['campaign_id'] ?? null;
        if ($id !== null) {
            $this->post($account, "/{$id}", ['status' => $running ? 'ACTIVE' : 'PAUSED']);
        }
    }

    public function insights(AdCampaign $ad, array $account): array
    {
        $id = $ad->external['meta']['campaign_id'] ?? null;
        if ($id === null) {
            return ['reach' => 0, 'impressions' => 0, 'clicks' => 0, 'spend_cents' => 0];
        }
        $row = (array) ($this->call($account, 'GET', "/{$id}/insights", ['fields' => 'reach,impressions,clicks,spend', 'date_preset' => 'maximum'])->json('data.0') ?? []);

        return ['reach' => (int) ($row['reach'] ?? 0), 'impressions' => (int) ($row['impressions'] ?? 0), 'clicks' => (int) ($row['clicks'] ?? 0), 'spend_cents' => (int) round((float) ($row['spend'] ?? 0) * 100)];
    }

    /**
     * @param  array<string, string>  $account
     * @param  array<string, mixed>  $data
     */
    private function post(array $account, string $path, array $data): Response
    {
        return $this->call($account, 'POST', $path, $data);
    }

    /**
     * @param  array<string, string>  $account
     * @param  array<string, mixed>  $data
     */
    private function call(array $account, string $method, string $path, array $data): Response
    {
        $url = rtrim((string) config('ads.meta.base_url', 'https://graph.facebook.com/v21.0'), '/').$path;
        try {
            $request = Http::timeout(30)->withToken($account['token']);
            $response = $method === 'GET' ? $request->get($url, $data) : $request->asForm()->post($url, $data);
        } catch (Throwable $e) {
            throw new AdsFailed('Couldn’t reach Meta: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->failed()) {
            throw new AdsFailed('Meta said no: '.mb_substr((string) ($response->json('error.error_user_msg') ?? $response->json('error.message') ?? $response->status()), 0, 200));
        }

        return $response;
    }
}
