<?php

namespace App\Domain\Listing\Import;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Switch to SoldSolo: an agency brings its listings, photos and agents from another CRM's REAXML
 * export. A dry run shows what will happen first; listings arrive as drafts (nothing goes to the
 * portals until the agency approves each one); running the same file again updates rather than
 * duplicates; the whole import can be undone for 7 days.
 */
class ListingImports
{
    public const UNDO_DAYS = 7;

    public const DISK = 'local';

    public function __construct(
        private readonly ReaxmlParser $parser,
        private readonly SafeUrl $safeUrl,
        private readonly AuditLogger $audit,
    ) {}

    /** Fetch a REAXML feed from the old CRM's address. */
    public function fetch(string $url): string
    {
        $options = $this->safeUrl->options($url);
        if ($options === null) {
            throw ValidationException::withMessages(['url' => (string) $this->safeUrl->problem($url)]);
        }
        try {
            $response = Http::withOptions($options + ['stream' => false])->timeout(60)->get($url);
        } catch (Throwable) {
            throw ValidationException::withMessages(['url' => 'We could not reach that address.']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'That address answered '.$response->status().'.']);
        }
        if (strlen($response->body()) > ReaxmlParser::MAX_BYTES) {
            throw ValidationException::withMessages(['url' => 'The feed is larger than 20 MB.']);
        }

        return $response->body();
    }

    /** The dry run: nothing changes yet. */
    public function preview(Agency $agency, string $xml, string $sourceName, User $by): ListingImport
    {
        try {
            $items = $this->parser->parse($xml);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        if ($items === []) {
            throw ValidationException::withMessages(['file' => 'We found no listings in that file.']);
        }

        $members = $this->members($agency);
        $existing = Listing::acrossAgencies()->withTrashed()->where('agency_id', $agency->id)->whereNotNull('reaxml_unique_id')
            ->get(['id', 'reaxml_unique_id', 'status', 'deleted_at'])->keyBy('reaxml_unique_id');
        $rows = [];
        $agents = [];
        $seen = [];
        foreach ($items as $item) {
            $current = $existing->get($item['unique_id']);
            [$action, $reason] = match (true) {
                $item['unique_id'] === '' => ['skip', 'No unique ID in the file'],
                isset($seen[$item['unique_id']]) => ['skip', 'Appears twice in the file'],
                ! in_array($item['status'], ['current', 'under_offer'], true) => ['skip', 'Not for sale or rent now ('.$item['status'].')'],
                $item['attributes']['suburb_name'] === '' || $item['attributes']['state'] === '' => ['skip', 'Address is incomplete'],
                $current !== null && $current->deleted_at === null && $current->status !== ListingStatus::Draft => ['skip', 'Already on '.Brand::name().' and past draft; change it there'],
                $current !== null && $current->deleted_at === null => ['update', null],
                default => ['new', null],
            };
            $seen[$item['unique_id']] = true;
            foreach ($item['agents'] as $agent) {
                $key = $agent['email'] ?? Str::lower($agent['name']);
                $agents[$key] ??= ['key' => $key, 'name' => $agent['name'], 'email' => $agent['email'], 'match' => $agent['email'] !== null ? ($members[$agent['email']] ?? null) : null];
            }
            $rows[] = [
                'unique_id' => $item['unique_id'],
                'address' => $item['address'],
                'type' => $item['attributes']['listing_type']->value,
                'action' => $action,
                'reason' => $reason,
                'photos' => count($item['photos']),
                'agent' => $item['agents'][0]['name'] ?? null,
            ];
        }

        $path = 'imports/'.$agency->id.'/'.Str::lower((string) Str::ulid()).'.xml';
        Storage::disk(self::DISK)->put($path, $xml);
        $import = ListingImport::query()->create([
            'agency_id' => $agency->id,
            'created_by' => $by->id,
            'source_name' => Str::limit($sourceName, 190, ''),
            'file_path' => $path,
            'preview' => [
                'rows' => $rows,
                'agents' => array_values($agents),
                'counts' => array_merge(['new' => 0, 'update' => 0, 'skip' => 0], array_count_values(array_column($rows, 'action'))),
            ],
        ]);
        $this->audit->log('listing_import.previewed', $import, [], ['file' => $import->source_name, 'listings' => count($rows)], $by);

        return $import;
    }

    /**
     * Start the import with the agent matching the agency chose (old CRM agent → team member, or none).
     *
     * @param  array<string, int|null>  $agentMap
     */
    public function start(ListingImport $import, array $agentMap, User $by): void
    {
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['import' => 'This import has already run.']);
        }
        $members = array_flip($this->members(Agency::query()->findOrFail($import->agency_id)));
        $map = [];
        foreach ((array) ($import->preview['agents'] ?? []) as $agent) {
            $chosen = $agentMap[$agent['key']] ?? $agent['match'] ?? null;
            $map[$agent['key']] = $chosen !== null && isset($members[(int) $chosen]) ? (int) $chosen : null;
        }
        $import->forceFill(['status' => 'importing', 'agent_map' => $map, 'started_at' => now()])->save();
        $this->audit->log('listing_import.started', $import, [], ['agents' => $map], $by);
        RunListingImport::dispatch($import->id);
    }

    /** Called by RunListingImport. Safe to repeat: listings are matched on the CRM's unique ID. */
    public function run(ListingImport $import): void
    {
        $items = $this->parser->parse((string) Storage::disk(self::DISK)->get($import->file_path));
        $actions = [];
        foreach ((array) ($import->preview['rows'] ?? []) as $row) {
            $actions[$row['unique_id']] ??= (string) $row['action']; // the first row with an ID is the one imported
        }
        $map = $import->agent_map ?? [];
        $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'photos' => 0];
        $user = User::query()->whereKey($import->created_by)->first();

        foreach ($items as $item) {
            $action = $actions[$item['unique_id']] ?? 'skip';
            $actions[$item['unique_id']] = 'skip'; // later duplicates in the file are skipped
            if ($action === 'skip' || ListingImportItem::query()->where('listing_import_id', $import->id)->where('unique_id', $item['unique_id'])->exists()) {
                $summary['skipped'] += $action === 'skip' ? 1 : 0;

                continue;
            }
            $agentKey = isset($item['agents'][0]) ? ($item['agents'][0]['email'] ?? Str::lower($item['agents'][0]['name'])) : null;
            $attributes = $item['attributes'] + ['lead_agent_id' => $agentKey !== null ? ($map[$agentKey] ?? null) : null];

            $record = DB::transaction(function () use ($import, $item, $attributes, $agentKey): ?ListingImportItem {
                $listing = Listing::acrossAgencies()->where('agency_id', $import->agency_id)->where('reaxml_unique_id', $item['unique_id'])->lockForUpdate()->first();
                if ($listing !== null && $listing->status !== ListingStatus::Draft) {
                    return null; // published since the dry run: left alone
                }
                $previous = $listing?->only(array_keys($attributes));
                if ($listing === null) {
                    $listing = new Listing(['agency_id' => $import->agency_id, 'reaxml_unique_id' => $item['unique_id'], 'source' => 'import']);
                }
                $listing->fill($attributes);
                $listing->status = ListingStatus::Draft;
                $listing->save();

                return ListingImportItem::query()->create([
                    'listing_import_id' => $import->id,
                    'listing_id' => $listing->id,
                    'unique_id' => $item['unique_id'],
                    'action' => $previous === null ? 'created' : 'updated',
                    'previous' => $previous !== null ? $this->serialisable($previous) : null,
                    'photos_expected' => count($item['photos']) + count($item['floor_plans']),
                    'agent_key' => $agentKey, // Sprint 18.6: listings follow their agent when they join a network
                ]);
            });
            if ($record === null) {
                $summary['skipped']++;

                continue;
            }
            $summary[$record->action]++;
            if ($user !== null && $record->action === 'created') {
                foreach ($item['photos'] as $url) {
                    ImportListingMedia::dispatch($record->id, $url, MediaType::Photo->value, $user->id);
                }
                foreach ($item['floor_plans'] as $url) {
                    ImportListingMedia::dispatch($record->id, $url, MediaType::FloorPlan->value, $user->id);
                }
                $summary['photos'] += $record->photos_expected;
            }
        }

        $import->forceFill(['status' => 'done', 'summary' => $summary, 'finished_at' => now(), 'undo_until' => now()->addDays(self::UNDO_DAYS)])->save();
    }

    /** Take the import back: new listings still in draft are removed, updated drafts restored. */
    public function undo(ListingImport $import, User $by): int
    {
        if (! $import->canUndo()) {
            throw ValidationException::withMessages(['import' => 'This import can no longer be undone.']);
        }
        $undone = 0;
        foreach ($import->items()->get() as $item) {
            $listing = $item->listing_id !== null ? Listing::acrossAgencies()->whereKey($item->listing_id)->first() : null;
            if ($listing === null || $listing->status !== ListingStatus::Draft) {
                continue; // approved since: the agency keeps it
            }
            if ($item->action === 'created') {
                $listing->delete();
            } else {
                $listing->forceFill($item->previous ?? [])->save();
            }
            $undone++;
        }
        $import->forceFill(['status' => 'undone'])->save();
        $this->audit->log('listing_import.undone', $import, [], ['listings' => $undone], $by);

        return $undone;
    }

    /**
     * Team members by email, for agent matching.
     *
     * @return array<string, int>
     */
    private function members(Agency $agency): array
    {
        /** @var array<string, int> */
        return $agency->members()->wherePivot('status', 'active')->get(['users.id', 'users.email'])
            ->mapWithKeys(fn (User $u) => [Str::lower($u->email) => $u->id])->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function serialisable(array $attributes): array
    {
        return array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v), $attributes);
    }
}
