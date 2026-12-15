<?php

namespace App\Domain\Campaigns;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Reels\ListingReels;
use App\Domain\Marketing\Templates\MarketingData;
use Illuminate\Support\Facades\DB;

/**
 * See it before it posts (Sprint 46.3): each social post as it will appear on Facebook, Instagram and
 * LinkedIn (the image, the words cut where the platform shows "…more", the link), with a short
 * checklist: words and price rules, length limits, the image, altered-photo labels and, for
 * campaigns, the connected account.
 */
class PostPreviews
{
    /** Roughly where each platform's feed cuts the words with "…more": characters and lines. */
    public const MORE_AT = ['facebook' => [180, 5], 'instagram' => [125, 2], 'linkedin' => [210, 3]];

    /** The longest post each platform accepts. */
    public const LIMITS = ['facebook' => 63206, 'instagram' => 2200, 'linkedin' => 3000];

    public const NAMES = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'];

    /** Instagram's longest Reel posted from the app, in seconds. */
    public const REELS_MAX_SECONDS = 90;

    public function __construct(
        private readonly MediaStore $store,
        private readonly SocialCaptions $captions,
        private readonly Channels $channels,
        private readonly MarketingData $data,
    ) {}

    /**
     * One preview per social post in a campaign.
     *
     * @return list<array<string, mixed>>
     */
    public function forCampaign(Campaign $campaign, Listing $listing): array
    {
        $items = $campaign->items()->with('account')->whereIn('channel', array_keys(self::NAMES))->orderBy('id')->get();
        $all = [];
        foreach ($items as $item) {
            /** @var CampaignItem $item */
            $channel = $item->channel;
            $text = $channel === 'linkedin' ? $campaign->captionFor($channel) : $this->channels->captionWithLink($campaign, $listing, $channel);
            $all[] = [
                ...$this->one($listing, $channel, $text, $campaign->moment, $this->channels->link($campaign, $listing), $item->account, true),
                'item_id' => $item->id,
                'status' => $item->status,
                'left_out' => $item->status === 'skipped' && $item->error === Campaigns::LEFT_OUT,
            ];
        }
        $reels = $this->reels($listing, $this->channels->captionWithLink($campaign, $listing, 'instagram'));
        if ($reels !== null && $items->contains('channel', 'instagram')) {
            $all[] = $reels;
        }

        return $all;
    }

    /**
     * Previews for words not tied to a campaign (private sellers posting on their own accounts).
     *
     * @param  array<string, mixed>  $captions
     * @return list<array<string, mixed>>
     */
    public function forCaptions(Listing $listing, array $captions, string $moment): array
    {
        $link = (string) $this->data->for($listing)['listing']['url'];
        $all = [];
        foreach (array_keys(self::NAMES) as $channel) {
            $text = is_string($captions[$channel] ?? null) ? $captions[$channel] : '';
            if ($channel === 'facebook' && ! str_contains($text, 'http')) {
                $text .= "\n".$link;
            }
            $all[] = $this->one($listing, $channel, $text, $moment, $link, null, false);
        }
        $reels = $this->reels($listing, is_string($captions['instagram'] ?? null) ? $captions['instagram'] : '');
        if ($reels !== null) {
            $all[] = $reels;
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private function one(Listing $listing, string $channel, string $text, string $moment, string $link, ?SocialAccount $account, bool $campaign): array
    {
        [$chars, $lines] = self::MORE_AT[$channel];
        $shown = $this->cut($text, $chars, $lines);
        $image = $channel === 'linkedin' ? $this->assetPath($listing, 'link-%') : $this->assetPath($listing, 'square-'.($moment === 'open_home' ? 'just_listed' : $moment));
        $issues = $this->captions->issues($listing, [$channel => $text])[$channel] ?? [];
        $length = mb_strlen($text);
        $tags = preg_match_all('/#[\pL\pN_]+/u', $text);
        $checks = [];
        $checks[] = ['key' => 'words', 'label' => 'Words and price rules', 'ok' => $issues === [],
            'detail' => $issues === [] ? 'No claims, contact details or hidden prices found.' : implode(' ', array_map(fn ($i) => "“{$i['found']}”: {$i['message']}", $issues))];
        $tooLong = $length > self::LIMITS[$channel] || ($channel === 'instagram' && $tags > 30);
        $checks[] = ['key' => 'length', 'label' => 'Length', 'ok' => ! $tooLong && trim($text) !== '',
            'detail' => trim($text) === '' ? 'There are no words yet.' : number_format($length).' of '.number_format(self::LIMITS[$channel]).' characters'
                .($channel === 'instagram' ? ', '.$tags.' of 30 hashtags' : '').'.'];
        $checks[] = $channel === 'linkedin'
            ? ['key' => 'image', 'label' => 'Link preview', 'ok' => true, 'detail' => $image !== null ? 'LinkedIn shows the listing page’s preview image.' : 'LinkedIn shows the listing page’s main photo.']
            : ['key' => 'image', 'label' => 'Image', 'ok' => $image !== null, 'detail' => $image !== null ? 'Square image, 1080 × 1080.' : 'Make the marketing pieces first so there is an image to post.'];
        $cover = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->first();
        if ($cover !== null && $cover->is_digitally_altered) {
            $checks[] = ['key' => 'altered', 'label' => 'Altered photo labelled', 'ok' => true, 'detail' => 'The cover photo was digitally altered, so the image says so.'];
        }
        $checks[] = $this->accountCheck($account, $campaign);

        return [
            'channel' => $channel,
            'name' => self::NAMES[$channel],
            'account' => $account?->name,
            'text' => $text,
            'shown' => $shown,
            'more' => $shown !== $text,
            'image' => $image !== null ? $this->store->url($image, 60) : null,
            'link' => $channel === 'linkedin' ? ['url' => $link, 'title' => $listing->headline ?: $listing->displayAddress()] : null,
            'checks' => $checks,
            'ready' => collect($checks)->every(fn ($c) => $c['ok']),
        ];
    }

    /**
     * The listing's vertical video as an Instagram Reel, when it is ready. Reels are posted from the
     * Instagram app (download the video), so this preview has no account to post from.
     *
     * @return array<string, mixed>|null
     */
    private function reels(Listing $listing, string $text): ?array
    {
        $reel = app(ListingReels::class)->present($listing);
        if ($reel === null || ($reel['video'] ?? null) === null) {
            return null;
        }
        [$chars, $lines] = self::MORE_AT['instagram'];
        $shown = $this->cut($text, $chars, $lines);
        $issues = $this->captions->issues($listing, ['instagram' => $text])['instagram'] ?? [];
        $seconds = (float) ($reel['seconds'] ?? 0);
        $checks = [
            ['key' => 'words', 'label' => 'Words and price rules', 'ok' => $issues === [],
                'detail' => $issues === [] ? 'No claims, contact details or hidden prices found.' : implode(' ', array_map(fn ($i) => "“{$i['found']}”: {$i['message']}", $issues))],
            ['key' => 'length', 'label' => 'Video length', 'ok' => $seconds > 0 && $seconds <= self::REELS_MAX_SECONDS,
                'detail' => round($seconds).' seconds, vertical 1080 × 1920 (Reels allow up to '.self::REELS_MAX_SECONDS.').'],
            ['key' => 'account', 'label' => 'Posting', 'ok' => true, 'detail' => 'Download the video and post it from the Instagram app with these words.'],
        ];

        return [
            'channel' => 'instagram_reels', 'name' => 'Instagram Reels', 'account' => null, 'text' => $text, 'shown' => $shown, 'more' => $shown !== $text,
            'image' => $reel['poster'] ?? null, 'video' => $reel['video'], 'download' => $reel['download'] ?? null, 'link' => null,
            'checks' => $checks, 'ready' => collect($checks)->every(fn ($c) => $c['ok']),
        ];
    }

    /** @return array{key: string, label: string, ok: bool, detail: string} */
    private function accountCheck(?SocialAccount $account, bool $campaign): array
    {
        if (! $campaign) {
            return ['key' => 'account', 'label' => 'Account', 'ok' => true, 'detail' => 'Post it on your own account: copy the words and download the image.'];
        }
        if ($account === null) {
            return ['key' => 'account', 'label' => 'Account', 'ok' => false, 'detail' => 'This account is no longer connected, so this post will be skipped.'];
        }
        $expired = $account->expires_at !== null && $account->expires_at->isPast();
        $ok = $account->enabled && $account->status === 'active' && ! $expired;

        return ['key' => 'account', 'label' => 'Account', 'ok' => $ok, 'detail' => $ok ? "Connected: {$account->name}."
            : "{$account->name} needs connecting again in Marketing settings, or this post will be skipped."];
    }

    private function assetPath(Listing $listing, string $variant): ?string
    {
        $q = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', 'social');
        $path = str_contains($variant, '%') ? (clone $q)->where('variant', 'like', $variant)->value('path') : ((clone $q)->where('variant', $variant)->value('path')
            ?? (clone $q)->where('variant', 'like', 'square-%')->value('path'));

        return is_string($path) ? $path : null;
    }

    /** The words a feed shows before "…more": the first lines, then the first characters, at a word break. */
    private function cut(string $text, int $chars, int $lines): string
    {
        $parts = explode("\n", $text);
        $kept = implode("\n", array_slice($parts, 0, $lines));
        if (mb_strlen($kept) > $chars) {
            $kept = mb_substr($kept, 0, $chars);
            $space = mb_strrpos($kept, ' ');
            if ($space !== false && $space > $chars * 0.6) {
                $kept = mb_substr($kept, 0, $space);
            }
        }

        return rtrim($kept);
    }
}
