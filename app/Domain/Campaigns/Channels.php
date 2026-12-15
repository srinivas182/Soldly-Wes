<?php

namespace App\Domain\Campaigns;

use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Brand\BrandKits;
use App\Domain\Campaigns\Mail\CampaignEmail;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Contact\Models\Contact;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Templates\EmailLayoutRenderer;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\Templates;
use App\Domain\Messaging\EmailDomains;
use App\Domain\Messaging\SmsRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends one campaign item on its channel (Sprint 12.5): Facebook Page photo posts, Instagram
 * image posts, LinkedIn company page link shares, consented email with tracking and one-click
 * unsubscribe, and SMS to contacts who agreed to texts, outside quiet hours.
 */
class Channels
{
    public function __construct(
        private readonly EmailLayoutRenderer $emails,
        private readonly Templates $templates,
        private readonly BrandKits $brands,
        private readonly MarketingData $data,
        private readonly NearbySuburbs $nearby,
    ) {}

    public function send(Campaign $campaign, CampaignItem $item, Listing $listing): void
    {
        match ($item->channel) {
            'facebook', 'instagram' => $this->meta($campaign, $item, $listing),
            'linkedin' => $this->linkedin($campaign, $item, $listing),
            'email' => $this->email($campaign, $item, $listing),
            'sms' => $this->sms($campaign, $item, $listing),
            default => $item->forceFill(['status' => 'skipped'])->save(),
        };
    }

    /** The moment's square social image, served at an unguessable address for the platforms to fetch. */
    public function image(CampaignItem $item, Listing $listing, string $moment): string
    {
        $variant = 'square-'.($moment === 'open_home' ? 'just_listed' : $moment);
        $path = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', 'social')->where('variant', $variant)->value('path')
            ?? DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', 'social')->where('variant', 'like', 'square-%')->value('path');
        if (! is_string($path)) {
            throw new RuntimeException('The listing has no social image yet. Make the marketing pieces first.');
        }
        $token = $item->image_token ?? Str::lower(Str::random(32));
        $item->forceFill(['image_token' => $token, 'image_path' => $path])->save();

        return url("/campaign-images/{$token}.jpg");
    }

    private function meta(Campaign $campaign, CampaignItem $item, Listing $listing): void
    {
        $account = SocialAccount::query()->whereKey((int) $item->social_account_id)->first();
        if ($account === null || ! $account->enabled || $account->status !== 'active') {
            $item->forceFill(['status' => 'skipped', 'error' => 'The account is no longer connected.'])->save();

            return;
        }
        $graph = rtrim((string) config('campaigns.meta.graph'), '/');
        $image = $this->image($item, $listing, $campaign->moment);
        $caption = $this->captionWithLink($campaign, $listing, $item->channel); // per platform (Sprint 46.1)
        if ($item->channel === 'facebook') {
            $response = Http::asForm()->timeout(30)->post("{$graph}/{$account->external_id}/photos", ['url' => $image, 'caption' => $caption, 'access_token' => $account->token]);
            $id = $response->json('post_id') ?? $response->json('id');
        } else {
            $created = Http::asForm()->timeout(30)->post("{$graph}/{$account->external_id}/media", ['image_url' => $image, 'caption' => $caption, 'access_token' => $account->token]);
            $this->assertOk($created, $account);
            $response = Http::asForm()->timeout(30)->post("{$graph}/{$account->external_id}/media_publish", ['creation_id' => (string) $created->json('id'), 'access_token' => $account->token]);
            $id = $response->json('id');
        }
        $this->assertOk($response, $account);
        $item->forceFill(['status' => 'sent', 'external_id' => (string) $id, 'sent_at' => now(), 'error' => null])->save();
    }

    private function linkedin(Campaign $campaign, CampaignItem $item, Listing $listing): void
    {
        $account = SocialAccount::query()->whereKey((int) $item->social_account_id)->first();
        if ($account === null || ! $account->enabled || $account->status !== 'active') {
            $item->forceFill(['status' => 'skipped', 'error' => 'The account is no longer connected.'])->save();

            return;
        }
        $url = $this->link($campaign, $listing);
        // A link share: LinkedIn shows the listing's preview image from the page itself.
        $response = Http::withToken($account->token)->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])->timeout(30)
            ->post(rtrim((string) config('campaigns.linkedin.api'), '/').'/v2/ugcPosts', [
                'author' => 'urn:li:organization:'.$account->external_id,
                'lifecycleState' => 'PUBLISHED',
                'specificContent' => ['com.linkedin.ugc.ShareContent' => [
                    'shareCommentary' => ['text' => $campaign->captionFor('linkedin')],
                    'shareMediaCategory' => 'ARTICLE',
                    'media' => [['status' => 'READY', 'originalUrl' => $url]],
                ]],
                'visibility' => ['com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC'],
            ]);
        $this->assertOk($response, $account);
        $item->forceFill(['status' => 'sent', 'external_id' => (string) ($response->header('x-restli-id') ?: $response->json('id')), 'sent_at' => now(), 'error' => null])->save();
    }

    private function email(Campaign $campaign, CampaignItem $item, Listing $listing): void
    {
        if (($paused = app(AgentTools::class)->sendingPaused($campaign->agency_id)) !== null) {
            $item->forceFill(['status' => 'skipped', 'error' => 'Email marketing is paused: '.$paused])->save();

            return;
        }
        $agency = Agency::query()->findOrFail($campaign->agency_id);
        $contacts = $this->audience($campaign, $listing)->get();
        $layout = $this->templates->resolve($listing, 'email', $campaign->moment === 'open_home' ? 'just_listed' : $campaign->moment)->options();
        $brand = $this->brands->forListing($listing);
        $from = EmailDomains::fromAddress($agency);
        $count = 0;
        foreach ($contacts as $contact) {
            $exists = DB::table('campaign_recipients')->where('campaign_item_id', $item->id)->where('contact_id', $contact->id)->exists();
            if ($exists) {
                continue; // sent on an earlier run
            }
            $token = Str::lower(Str::random(32));
            DB::table('campaign_recipients')->insert(['campaign_item_id' => $item->id, 'contact_id' => $contact->id, 'token' => $token, 'created_at' => now(), 'updated_at' => now()]);
            $unsubscribe = url("/campaign-unsubscribe/{$token}");
            $html = $this->emails->render($listing, $campaign->moment === 'open_home' ? 'just_listed' : $campaign->moment, $layout, $campaign->email_intro, $unsubscribe);
            // Clicks go through SoldSolo so the agent sees them; the pixel records opens (the email says so).
            $html = str_replace(e($this->data->for($listing)['listing']['url']), e(url("/c/{$token}")), $html);
            $html = str_replace('</body>', '<img src="'.e(url("/o/{$token}.gif")).'" width="1" height="1" alt="" style="display:block;border:0;"></body>', $html);
            $html = str_replace('Unsubscribe</a> at any time.', 'Unsubscribe</a> at any time. We record when this email is opened and its links are used, to show the agent how the campaign went.', $html);
            Mail::to((string) $contact->email)->send(new CampaignEmail((string) $campaign->email_subject, $html, $from, $brand->name, $unsubscribe));
            DB::table('campaign_recipients')->where('token', $token)->update(['sent_at' => now(), 'updated_at' => now()]);
            $count++;
        }
        $item->forceFill(['status' => 'sent', 'sent_at' => now(), 'metrics' => ['sent' => $count + (int) ($item->metrics['sent'] ?? 0)]])->save();
    }

    private function sms(Campaign $campaign, CampaignItem $item, Listing $listing): void
    {
        if (SmsRules::inQuietHours()) {
            return; // stays pending; the next run after quiet hours sends it
        }
        $agency = Agency::query()->findOrFail($campaign->agency_id);
        $sent = 0;
        $contacts = Contact::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->whereNull('merged_into_id')->whereNull('deleted_at')->whereNotNull('mobile')
            ->whereNull('opted_out_at')->whereNull('sms_opted_out_at')
            ->whereHas('consents', fn (Builder $q) => $q->where('purpose', 'marketing')->whereNull('withdrawn_at')->where(fn (Builder $q) => $q->whereNull('channel')->orWhere('channel', 'sms')))
            ->get();
        foreach ($contacts as $contact) {
            if (app(BuyerMessages::class)->text($contact, null, $agency->name.': '.$campaign->sms_text)) {
                $sent++;
            }
        }
        $item->forceFill(['status' => 'sent', 'sent_at' => now(), 'metrics' => ['sent' => $sent]])->save();
    }

    /**
     * The agency's contacts who agreed to marketing email, in the moment's groups (and near the
     * property when asked), leaving out buyers SoldSolo's alerts already told about this listing.
     *
     * @return Builder<Contact>
     */
    public function audience(Campaign $campaign, Listing $listing): Builder
    {
        $agency = Agency::query()->findOrFail($campaign->agency_id);
        $settings = app(Campaigns::class)->settings($agency, $campaign->moment);
        $groups = $settings['audience']['groups'];
        $suburbs = null;
        if ($settings['audience']['nearby'] && $listing->suburb_id !== null && ($suburb = Suburb::query()->whereKey($listing->suburb_id)->first()) !== null) {
            $suburbs = array_values(array_unique([$suburb->id, ...$this->nearby->ids($suburb, 5.0)]));
        }
        $alerted = DB::table('alert_deliveries')->join('users', 'users.id', '=', 'alert_deliveries.user_id')->where('alert_deliveries.listing_id', $listing->id)->pluck('users.email')->map(fn ($e) => mb_strtolower((string) $e))->all();

        return Contact::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->whereNull('merged_into_id')->whereNull('deleted_at')
            ->whereNotNull('email')->whereNull('opted_out_at')->whereNull('email_bounced_at') // hard bounces stop here (Sprint 33.6)
            ->whereHas('consents', fn (Builder $q) => $q->where('purpose', 'marketing')->whereNull('withdrawn_at')->where(fn (Builder $q) => $q->whereNull('channel')->orWhere('channel', 'email')))
            ->when($alerted !== [], fn (Builder $q) => $q->whereRaw('lower(email) not in ('.implode(',', array_fill(0, count($alerted), '?')).')', $alerted))
            ->where(function (Builder $q) use ($groups, $agency, $suburbs): void {
                if (in_array('buyers', $groups, true)) {
                    $q->orWhere(fn (Builder $q) => $q->where('kind', 'buyer')->when($suburbs !== null, fn (Builder $q) => $q->whereIn('id', DB::table('conversations')->join('listings', 'listings.id', '=', 'conversations.listing_id')->whereIn('listings.suburb_id', $suburbs)->select('conversations.contact_id'))));
                }
                if (in_array('past_vendors', $groups, true)) {
                    $q->orWhere(fn (Builder $q) => $q->where('kind', 'vendor')->when($suburbs !== null, fn (Builder $q) => $q->whereIn(DB::raw('lower(email)'), DB::table('pipeline_deals')->where('agency_id', $agency->id)->whereIn('suburb_id', $suburbs)->whereNotNull('email')->select(DB::raw('lower(email)')))));
                }
                if (in_array('appraisals', $groups, true)) {
                    $q->orWhereIn(DB::raw('lower(email)'), DB::table('pipeline_deals')->where('agency_id', $agency->id)->where('source', 'appraisal_request')->whereNotNull('email')
                        ->when($suburbs !== null, fn ($d) => $d->whereIn('suburb_id', $suburbs))->select(DB::raw('lower(email)')));
                }
                if ($groups === []) {
                    $q->whereRaw('1 = 0');
                }
            });
    }

    /** The listing (or, for just sold, the estimate page) with the campaign tag, for links people follow. */
    public function link(Campaign $campaign, Listing $listing): string
    {
        $l = $this->data->for($listing)['listing'];
        $base = $campaign->moment === 'sold' ? (string) $l['estimate_url'] : (string) $l['url'];

        return $base.(str_contains($base, '?') ? '&' : '?').'c='.$campaign->token;
    }

    /**
     * The Facebook or Instagram words as posted: the listing link carries the campaign tag, so visits
     * and leads are counted. A plain listing link in the words is swapped for the tagged one; words
     * with no link get it on its own line; a different link the agent typed is left alone.
     */
    public function captionWithLink(Campaign $campaign, Listing $listing, string $channel = 'facebook'): string
    {
        $caption = $campaign->captionFor($channel);
        $link = $this->link($campaign, $listing);
        if (str_contains($caption, $link)) {
            return $caption;
        }
        $l = $this->data->for($listing)['listing'];
        foreach (array_unique([(string) $l['url'], (string) $l['estimate_url'], (string) $l['short_url']]) as $plain) {
            if ($plain !== '' && preg_match('/'.preg_quote($plain, '/').'(?![\w\/?&=.-])/', $caption) === 1) {
                return (string) preg_replace('/'.preg_quote($plain, '/').'(?![\w\/?&=.-])/', $link, $caption, 1);
            }
        }

        return str_contains($caption, 'http') ? $caption : $caption."\n".$link;
    }

    private function assertOk(Response $response, SocialAccount $account): void
    {
        if ($response->successful()) {
            return;
        }
        $message = (string) ($response->json('error.message') ?? $response->json('message') ?? 'The platform refused the post.');
        if (in_array($response->status(), [401, 403], true) || (int) $response->json('error.code') === 190) {
            $account->forceFill(['status' => 'error', 'last_error' => mb_substr($message, 0, 300)])->save();
        }
        throw new RuntimeException($message);
    }
}
