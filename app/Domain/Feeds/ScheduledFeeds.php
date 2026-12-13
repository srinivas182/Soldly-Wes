<?php

namespace App\Domain\Feeds;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Feeds\Models\ScheduledFeed;
use App\Domain\Feeds\Models\ScheduledFeedRun;
use App\Domain\Feeds\Notifications\FeedFailing;
use App\Domain\Feeds\Transports\FeedDeliveryFailed;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Feeds\Writers\FeedWriter;
use App\Domain\Feeds\Writers\JsonWriter;
use App\Domain\Feeds\Writers\JuwaiWriter;
use App\Domain\Feeds\Writers\KyeroWriter;
use App\Domain\Feeds\Writers\OverseasWriter;
use App\Domain\Feeds\Writers\OverseasXmlWriter;
use App\Domain\Feeds\Writers\ReaxmlWriter;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Translations\ListingTranslations;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Scheduled feeds (Sprint 13.3): set up, run on schedule and log. Every run sends a full
 * snapshot, so a system that missed a run catches up by itself; listings that fail the checks
 * are left out and listed in plain English, never sent broken.
 */
class ScheduledFeeds
{
    /** Common checks that only matter for portals, not for an agency's own feed. */
    private const PORTAL_ONLY = ['agency', 'licence', 'not_connected', 'not_ready'];

    public function __construct(
        private readonly PortalChecks $checks,
        private readonly FeedTransports $transports,
        private readonly MediaStore $store,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, format: string, statuses: list<string>, categories?: list<string>, office_ids?: list<int>, include_sold: bool, schedule: string, delivery: string, settings?: array<string, mixed>, established?: bool}  $data
     */
    public function save(Agency $agency, array $data, User $by, ?ScheduledFeed $feed = null): ScheduledFeed
    {
        if (! isset(ScheduledFeed::formats()[$data['format']]) || ! isset(ScheduledFeed::SCHEDULES[$data['schedule']]) || ! in_array($data['delivery'], ['pull', 'sftp', 'ftps'], true)) {
            throw ValidationException::withMessages(['format' => 'Choose a format, a schedule and how it is delivered.']);
        }
        $settings = null;
        if ($data['delivery'] !== 'pull') {
            $old = $feed !== null ? ($feed->settings ?? []) : [];
            $new = (array) ($data['settings'] ?? []);
            $settings = [
                'host' => strtolower(trim((string) ($new['host'] ?? ''))), 'port' => (int) ($new['port'] ?? ($data['delivery'] === 'sftp' ? 22 : 21)),
                'username' => (string) ($new['username'] ?? ''), 'directory' => (string) ($new['directory'] ?? ''), 'zip_images' => (bool) ($new['zip_images'] ?? false),
                // A blank password keeps the saved one.
                'password' => ($new['password'] ?? '') !== '' ? (string) $new['password'] : (string) ($old['password'] ?? ''),
            ];
            if ($settings['host'] === '' || $settings['username'] === '' || $settings['password'] === '') {
                throw ValidationException::withMessages(['settings.host' => 'Add the server, username and password.']);
            }
            if (($problem = app(SafeUrl::class)->problem('https://'.$settings['host'].'/')) !== null && ! str_contains($problem, 'https')) {
                throw ValidationException::withMessages(['settings.host' => 'Use the public address of the receiving server.']);
            }
        }
        $feed ??= new ScheduledFeed(['agency_id' => $agency->id, 'pull_token' => Str::random(48), 'created_by' => $by->id]);
        $feed->fill([
            'name' => trim($data['name']), 'format' => $data['format'], 'schedule' => $data['schedule'], 'delivery' => $data['delivery'], 'settings' => $settings,
            'filters' => [
                'statuses' => array_values(array_intersect(['active', 'under_offer'], $data['statuses'])) ?: ['active', 'under_offer'],
                'categories' => $data['categories'] ?? [],
                'office_ids' => $data['office_ids'] ?? [],
                'include_sold' => ! ScheduledFeed::overseas($data['format']) && $data['include_sold'],
                // Foreign buyers generally can't buy established homes until 30 June 2029: overseas feeds leave them out unless chosen (Sprint 18.5).
                ...(ScheduledFeed::overseas($data['format']) ? ['established' => (bool) ($data['established'] ?? false)] : []),
            ],
            'status' => 'active', 'failures' => 0,
        ]);
        $feed->next_run_at = now();
        $feed->save();
        $this->audit->log('feed.saved', $feed, [], ['format' => $feed->format, 'delivery' => $feed->delivery], $by);

        return $feed;
    }

    /** Every feed whose time has come. Returns how many ran. */
    public function due(): int
    {
        $n = 0;
        foreach (ScheduledFeed::query()->whereIn('status', ['active', 'failing'])->where('next_run_at', '<=', now())->orderBy('next_run_at')->limit(50)->get() as $feed) {
            $this->run($feed);
            $n++;
        }

        return $n;
    }

    public function run(ScheduledFeed $feed): ScheduledFeedRun
    {
        $previous = $feed->last_run_at;
        $run = ScheduledFeedRun::query()->create(['scheduled_feed_id' => $feed->id, 'started_at' => now()]);
        $feed->forceFill(['last_run_at' => now(), 'next_run_at' => now()->addMinutes(ScheduledFeed::SCHEDULES[$feed->schedule])])->save();
        try {
            $agency = Agency::query()->findOrFail($feed->agency_id);
            ['listings' => $listings, 'problems' => $problems] = $this->select($feed);
            $content = $this->writer($feed->format)->write($listings, $agency);
            $name = 'soldly-'.Str::slug($feed->name).'.'.$feed->extension();
            $path = "feeds/{$feed->id}/latest.{$feed->extension()}";
            $this->store->put($path, $content, $feed->format === 'json' ? 'application/json' : 'application/xml');
            $message = 'Ready at the pull address.';
            if ($feed->delivery !== 'pull') {
                $settings = $feed->settings ?? [];
                $transport = $this->transports->for($feed->delivery);
                $message = $transport->upload($settings, $name, $content);
                if ((bool) ($settings['zip_images'] ?? false)) {
                    $message .= ' '.$transport->upload($settings, 'soldly-'.Str::slug($feed->name).'-images.zip', $this->imagesZip($listings));
                }
            }
            $run->forceFill([
                'finished_at' => now(), 'listings' => count($listings), 'problems' => $problems, 'result' => 'ok', 'message' => mb_substr($message, 0, 500), 'bytes' => strlen($content),
                'changed' => count(array_filter($listings, fn (Listing $l) => $previous === null || ($l->updated_at !== null && $l->updated_at->gt($previous)))),
            ])->save();
            $feed->forceFill(['status' => 'active', 'failures' => 0, 'latest_path' => $path])->save();
        } catch (Throwable $e) {
            if (! $e instanceof FeedDeliveryFailed) {
                report($e);
            }
            $run->forceFill(['finished_at' => now(), 'result' => 'failed', 'message' => mb_substr($e instanceof FeedDeliveryFailed ? $e->getMessage() : 'Something went wrong making the feed. '.Brand::name().' has been told.', 0, 500)])->save();
            $failures = $feed->failures + 1;
            $feed->forceFill(['failures' => $failures, 'status' => 'failing'])->save();
            if ($failures === (int) config('feeds.alert_after', 3) && ($agency = $feed->agency) !== null) {
                Notification::send($agency->principals(), new FeedFailing($feed->name, (string) $run->message));
            }
        }

        return $run;
    }

    /**
     * The feed's listings, and those left out with the reasons.
     *
     * @return array{listings: list<Listing>, problems: list<array{listing: string, address: string, problems: list<string>}>}
     */
    public function select(ScheduledFeed $feed): array
    {
        $filters = $feed->filters;
        $live = $filters['statuses'] ?? ['active', 'under_offer'];
        $tail = now()->subDays((int) config('feeds.tail_days', 30));
        $categories = $filters['categories'] ?? [];
        $offices = $filters['office_ids'] ?? [];
        $query = Listing::acrossAgencies()->where('agency_id', $feed->agency_id)->where('is_sandbox', false)
            ->where(function ($q) use ($live, $tail, $filters, $feed): void {
                $q->whereIn('status', $live);
                if (! ScheduledFeed::overseas($feed->format)) {
                    // Withdrawn and sold listings stay for 30 days so receivers take them down.
                    $q->orWhere(fn ($q) => $q->whereIn('status', ($filters['include_sold'] ?? false) ? ['sold', 'leased', 'withdrawn', 'off_market'] : ['withdrawn', 'off_market'])->where('updated_at', '>=', $tail));
                }
            })
            ->when($categories !== [], fn ($q) => $q->whereIn('category', $categories))
            ->when($offices !== [], fn ($q) => $q->whereIn('lead_agent_id', AgentProfile::query()->withoutGlobalScopes()->whereIn('office_id', $offices)->select('user_id')))
            ->whereNotNull('listed_at')->with('media')->orderBy('id');

        $writer = $this->writer($feed->format);
        $portal = new Portal(['name' => 'this feed', 'directory_status' => 'ready']);
        $listings = [];
        $problems = [];
        foreach ($query->get() as $listing) {
            if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
                $listings[] = $listing; // going or gone: only the status matters

                continue;
            }
            $found = array_values(array_filter($this->checks->for($listing, $portal), fn (array $p) => $p['blocks'] && ! in_array($p['key'], self::PORTAL_ONLY, true)));
            $messages = [...array_column($found, 'message'), ...$writer->problems($listing)];
            if (ScheduledFeed::overseas($feed->format) && ($filters['established'] ?? true) === false && ! OverseasWriter::foreignBuyable($listing)) {
                $messages[] = 'An established home: foreign buyers generally can\'t buy it until 30 June 2029. Mark it as new if it has never been lived in, or include established homes in this feed.';
            }
            if ($messages !== []) {
                $problems[] = ['listing' => $listing->public_id, 'address' => $listing->displayAddress(), 'problems' => $messages];

                continue;
            }
            $listings[] = $listing;
        }

        return ['listings' => $listings, 'problems' => $problems];
    }

    public function writer(string $format): FeedWriter
    {
        if (array_key_exists($format, (array) config('feeds.overseas'))) {
            /** @var array{name: string, currency: string, languages: list<string>} $profile */
            $profile = (array) config('feeds.overseas.'.$format);

            return new OverseasXmlWriter(app(ExchangeRates::class), app(ListingTranslations::class), app(PublicListings::class), $profile);
        }

        return match ($format) {
            'kyero' => app(KyeroWriter::class),
            'juwai' => app(JuwaiWriter::class),
            'json' => app(JsonWriter::class),
            default => app(ReaxmlWriter::class),
        };
    }

    /**
     * @param  list<Listing>  $listings
     */
    private function imagesZip(array $listings): string
    {
        $file = tempnam(sys_get_temp_dir(), 'feedzip');
        $zip = new ZipArchive;
        $zip->open((string) $file, ZipArchive::OVERWRITE);
        foreach ($listings as $listing) {
            foreach ($listing->media->where('type', MediaType::Photo)->sortBy('position')->take(36) as $i => $media) {
                $path = $media->variant_paths['large'] ?? $media->path;
                $bytes = is_string($path) ? $this->store->get($path) : null;
                if ($bytes !== null) {
                    $zip->addFromString($listing->public_id.'/'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT).'.jpg', $bytes);
                }
            }
        }
        $zip->addFromString('README.txt', 'Photos for each listing, in a folder named after its id, in the order buyers see them.');
        $zip->close();
        $bytes = (string) file_get_contents((string) $file);
        @unlink((string) $file);

        return $bytes;
    }
}
