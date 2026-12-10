<?php

namespace App\Http\Controllers\Feeds;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Feeds\Models\ScheduledFeed;
use App\Domain\Feeds\Models\ScheduledFeedRun;
use App\Domain\Feeds\ScheduledFeeds;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Portals & API" → Scheduled feeds (Sprint 13.3), and the private pull addresses. */
class ScheduledFeedsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly ScheduledFeeds $feeds) {}

    public function index(ExchangeRates $rates): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/feeds', [
            'feeds' => ScheduledFeed::query()->where('agency_id', $agency->id)->orderBy('name')->get()->map(fn (ScheduledFeed $f) => [
                'id' => $f->id, 'name' => $f->name, 'format' => $f->format, 'schedule' => $f->schedule, 'delivery' => $f->delivery, 'filters' => $f->filters,
                'status' => $f->status, 'last_run_at' => $f->last_run_at?->toIso8601String(), 'next_run_at' => $f->next_run_at?->toIso8601String(),
                'server' => $f->settings !== null ? ['host' => $f->settings['host'] ?? '', 'port' => $f->settings['port'] ?? null, 'username' => $f->settings['username'] ?? '', 'directory' => $f->settings['directory'] ?? '', 'zip_images' => (bool) ($f->settings['zip_images'] ?? false)] : null,
                'pull_url' => url("/feeds/{$f->pull_token}.{$f->extension()}"),
                'runs' => $f->runs()->latest('started_at')->limit(10)->get()->map(fn (ScheduledFeedRun $r) => [
                    'id' => $r->id, 'at' => $r->started_at->toIso8601String(), 'result' => $r->result, 'listings' => $r->listings, 'changed' => $r->changed,
                    'message' => $r->message, 'problems' => $r->problems ?? [], 'seconds' => $r->finished_at !== null ? round($r->started_at->diffInMilliseconds($r->finished_at) / 1000, 1) : null,
                ])->values(),
            ])->values(),
            'formats' => ScheduledFeed::formats(),
            'overseas_formats' => array_values(array_filter(array_keys(ScheduledFeed::formats()), fn (string $f) => ScheduledFeed::overseas($f))),
            'categories' => collect(PropertyCategory::cases())->map(fn (PropertyCategory $c) => $c->value)->values(),
            'offices' => Office::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->orderBy('name')->get(['id', 'name']),
            'rate' => $rates->latest(),
            'sftp' => function_exists('ssh2_connect'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->feeds->save($this->agency(), $this->data($request), $this->user($request));

        return back()->with('status', 'Feed saved. Its first run starts within five minutes.');
    }

    public function update(Request $request, int $feed): RedirectResponse
    {
        $this->feeds->save($this->agency(), $this->data($request), $this->user($request), $this->find($feed));

        return back()->with('status', 'Saved.');
    }

    public function run(int $feed): RedirectResponse
    {
        $run = $this->feeds->run($this->find($feed));

        return back()->with('status', $run->result === 'ok' ? "Done: {$run->listings} listings. {$run->message}" : "That didn't work: {$run->message}");
    }

    public function pause(Request $request, int $feed): RedirectResponse
    {
        $model = $this->find($feed);
        $model->forceFill($request->boolean('paused') ? ['status' => 'paused'] : ['status' => 'active', 'failures' => 0, 'next_run_at' => now()])->save();

        return back()->with('status', $request->boolean('paused') ? 'Paused.' : 'Back on.');
    }

    public function token(int $feed): RedirectResponse
    {
        $this->find($feed)->forceFill(['pull_token' => Str::random(48)])->save();

        return back()->with('status', 'New address made. The old one stopped working.');
    }

    public function destroy(int $feed): RedirectResponse
    {
        $this->find($feed)->delete();

        return back()->with('status', 'Feed removed.');
    }

    /** The private pull address: the last file made, by secret token. */
    public function pull(string $token, string $ext, MediaStore $store): HttpResponse
    {
        $feed = ScheduledFeed::query()->where('pull_token', $token)->first();
        abort_if($feed === null || $feed->extension() !== $ext || $feed->status === 'paused', 404);
        if ($feed->latest_path === null) {
            $this->feeds->run($feed);
            $feed->refresh();
        }
        $bytes = $feed->latest_path !== null ? $store->get($feed->latest_path) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => ($ext === 'json' ? 'application/json' : 'application/xml').'; charset=UTF-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /**
     * @return array{name: string, format: string, statuses: list<string>, categories?: list<string>, office_ids?: list<int>, include_sold: bool, schedule: string, delivery: string, settings?: array<string, mixed>, established: bool}
     */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'format' => ['required', Rule::in(array_keys(ScheduledFeed::formats()))],
            'established' => ['boolean'],
            'statuses' => ['array'], 'statuses.*' => ['in:active,under_offer'],
            'categories' => ['array'], 'categories.*' => [Rule::in(array_map(fn (PropertyCategory $c) => $c->value, PropertyCategory::cases()))],
            'office_ids' => ['array'], 'office_ids.*' => ['integer'],
            'include_sold' => ['boolean'],
            'schedule' => ['required', Rule::in(array_keys(ScheduledFeed::SCHEDULES))],
            'delivery' => ['required', 'in:pull,sftp,ftps'],
            'settings' => ['nullable', 'array'],
            'settings.host' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9.-]+$/i'],
            'settings.port' => ['nullable', 'integer', 'between:1,65535'],
            'settings.username' => ['nullable', 'string', 'max:120'],
            'settings.password' => ['nullable', 'string', 'max:200'],
            'settings.directory' => ['nullable', 'string', 'max:190'],
            'settings.zip_images' => ['boolean'],
        ], ['settings.host.regex' => 'Use the server name only, like ftp.example.com.au.']);

        return [
            'name' => (string) $data['name'], 'format' => (string) $data['format'], 'statuses' => array_values($data['statuses'] ?? ['active', 'under_offer']),
            'categories' => array_values($data['categories'] ?? []), 'office_ids' => array_values(array_map('intval', $data['office_ids'] ?? [])),
            'include_sold' => (bool) ($data['include_sold'] ?? false), 'schedule' => (string) $data['schedule'], 'delivery' => (string) $data['delivery'], 'settings' => (array) ($data['settings'] ?? []),
            'established' => (bool) ($data['established'] ?? false),
        ];
    }

    private function find(int $id): ScheduledFeed
    {
        return ScheduledFeed::query()->where('agency_id', $this->agency()->id)->whereKey($id)->firstOrFail();
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
