<?php

namespace App\Http\Controllers\Copilot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Copilot\Copilot;
use App\Domain\Copilot\CopilotUsage;
use App\Domain\Copilot\Jobs\CheckVoiceNote;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Models\CopilotSavedSearch;
use App\Domain\Copilot\Models\CopilotTopup;
use App\Domain\Copilot\Searches;
use App\Domain\Copilot\Transcribe\TranscribeFailed;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The AI agent copilot (Sprint 14.5). JSON endpoints for the panel and the buttons on the inbox,
 * inspection, offers and prospect pages, plus the usage page for principals.
 */
class CopilotController extends Controller
{
    public function __construct(
        private readonly CurrentAgency $current,
        private readonly Copilot $copilot,
        private readonly CopilotUsage $usage,
        private readonly Searches $searches,
    ) {}

    public static function routes(string $area): void
    {
        Route::prefix('copilot')->name('copilot.')->middleware(['throttle:copilot', 'plan.feature:copilot'])->group(function () use ($area) {
            Route::get('/', [self::class, 'status'])->defaults('area', $area)->name('status');
            Route::post('ask', [self::class, 'ask'])->defaults('area', $area)->name('ask');
            Route::post('draft/{conversation}', [self::class, 'draft'])->defaults('area', $area)->whereNumber('conversation')->name('draft');
            Route::post('follow-ups/{inspection}', [self::class, 'followUps'])->defaults('area', $area)->whereNumber('inspection')->name('follow-ups');
            Route::post('offers/{listing}', [self::class, 'offers'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('offers');
            Route::post('notes', [self::class, 'notes'])->defaults('area', $area)->name('notes');
            Route::get('requests/{copilotRequest}', [self::class, 'show'])->defaults('area', $area)->whereNumber('copilotRequest')->name('show');
            Route::post('requests/{copilotRequest}/apply', [self::class, 'apply'])->defaults('area', $area)->whereNumber('copilotRequest')->name('apply');
            Route::post('requests/{copilotRequest}/outcome', [self::class, 'outcome'])->defaults('area', $area)->whereNumber('copilotRequest')->name('outcome');
            Route::get('brief', [self::class, 'brief'])->defaults('area', $area)->name('brief');
            Route::post('searches', [self::class, 'saveSearch'])->defaults('area', $area)->name('searches.store');
            Route::get('searches/{search}', [self::class, 'runSearch'])->defaults('area', $area)->whereNumber('search')->name('searches.run');
            Route::delete('searches/{search}', [self::class, 'deleteSearch'])->defaults('area', $area)->whereNumber('search')->name('searches.destroy');
        });
    }

    /** What the panel needs on opening: on or off, the agent's allowance and saved searches. */
    public function status(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'available' => $this->copilot->available(),
            'voice' => app(Transcriber::class)->available(),
            'usage' => $this->usage->summary($this->agencyId(), $user->id),
            'searches' => CopilotSavedSearch::query()->where('user_id', $user->id)->where('agency_id', $this->agencyId())->orderBy('name')->get(['id', 'name']),
            'examples' => ['Who inspected 12 Smith St but hasn’t made an offer?', 'Which of my listings have had no enquiry this week?', 'Which buyers are waiting for a reply?'],
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:600'], 'page' => ['nullable', 'string', 'max:300']]);
        $result = $this->copilot->ask($this->user($request), $this->agencyId(), $this->area($request), (string) $data['question'], $data['page'] ?? null);

        return response()->json(['request' => $this->present($result['request']), 'results' => $result['results'], 'query' => $result['query'],
            'description' => $result['query'] !== null ? Searches::describe($result['query']) : null]);
    }

    public function draft(Request $request, int $conversation): JsonResponse
    {
        $model = app(InboxAccess::class)->find($this->user($request), $this->area($request), $conversation);

        return response()->json(['request' => $this->present($this->copilot->draftReply($this->user($request), $this->agencyId(), $this->area($request), $model))]);
    }

    public function followUps(Request $request, int $inspection): JsonResponse
    {
        $model = app(InspectionAccess::class)->inspection($this->user($request), $this->area($request), $inspection);
        $result = $this->copilot->followUps($this->user($request), $this->agencyId(), $this->area($request), $model);

        return response()->json(['request' => $this->present($result['request']), 'people' => $result['people']]);
    }

    public function offers(Request $request, string $listing): JsonResponse
    {
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('agency_id', $this->agencyId())->firstOrFail();

        return response()->json(['request' => $this->present($this->copilot->offerSummary($this->user($request), $this->agencyId(), $this->area($request), $model))]);
    }

    /** Typed notes are tidied at once; a voice note is turned into text first, then tidied. */
    public function notes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required_without:audio', 'nullable', 'string', 'max:4000'],
            'audio' => ['required_without:text', 'nullable', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a,video/webm'],
            'deal_id' => ['nullable', 'integer'],
        ]);
        $user = $this->user($request);
        $deal = isset($data['deal_id']) ? $this->deal($request, (int) $data['deal_id']) : null;
        if (($data['text'] ?? null) !== null && $data['text'] !== '') {
            return response()->json(['request' => $this->present($this->copilot->notes($user, $this->agencyId(), (string) $data['text'], $deal))]);
        }
        $transcriber = app(Transcriber::class);
        if (! $transcriber->available()) {
            throw ValidationException::withMessages(['audio' => 'Voice notes aren’t switched on yet. Type your note instead.']);
        }
        $this->usage->ensure($this->agencyId(), $user, 'notes');
        $file = $request->file('audio');
        abort_if($file === null || is_array($file), 422);
        $copilotRequest = CopilotRequest::query()->create(['agency_id' => $this->agencyId(), 'user_id' => $user->id, 'feature' => 'notes', 'status' => 'transcribing', 'counted' => true,
            'meta' => ['deal_id' => $deal?->id]]);
        $name = 'soldly-'.$copilotRequest->id.'-'.Str::lower(Str::random(10));
        try {
            $job = $transcriber->start((string) $file->get(), (string) $file->getMimeType(), $name);
        } catch (TranscribeFailed $e) {
            $copilotRequest->forceFill(['status' => 'failed', 'answer' => $e->getMessage()])->save();
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        CheckVoiceNote::dispatch($copilotRequest->id, $job)->delay(now()->addSeconds(5));

        return response()->json(['request' => $this->present($copilotRequest->refresh())]);
    }

    /** Polled while a voice note is turned into text. */
    public function show(Request $request, int $copilotRequest): JsonResponse
    {
        return response()->json(['request' => $this->present($this->mine($request, $copilotRequest))]);
    }

    public function apply(Request $request, int $copilotRequest): JsonResponse
    {
        $model = $this->mine($request, $copilotRequest);
        abort_unless($model->feature === 'notes' && $model->status === 'done', 422);
        $data = $request->validate(['note' => ['boolean'], 'tasks' => ['array'], 'tasks.*' => ['integer', 'min:0', 'max:20'], 'stage' => ['boolean'], 'next_action' => ['boolean']]);
        if (isset($model->meta['deal_id'])) {
            $this->deal($request, (int) $model->meta['deal_id']);
        }
        $saved = DB::transaction(fn () => $this->copilot->applyNotes($this->user($request), $this->agencyId(), $model, [
            'note' => (bool) ($data['note'] ?? false), 'tasks' => array_values(array_map(intval(...), (array) ($data['tasks'] ?? []))),
            'stage' => (bool) ($data['stage'] ?? false), 'next_action' => (bool) ($data['next_action'] ?? false),
        ]));

        return response()->json($saved);
    }

    /** Whether the agent used, edited or threw away a draft: shown to principals as a quality measure. */
    public function outcome(Request $request, int $copilotRequest): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['used', 'edited', 'discarded'])]]);
        $this->mine($request, $copilotRequest)->forceFill(['outcome' => $data['outcome']])->save();

        return response()->json(['ok' => true]);
    }

    /** Today's brief, made on first open if the 7am run hasn't made one. */
    public function brief(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $brief = CopilotRequest::query()->where('user_id', $user->id)->where('agency_id', $this->agencyId())->where('feature', 'brief')
            ->where('created_at', '>=', now('Australia/Sydney')->startOfDay()->utc())->latest('id')->first();
        if ($brief === null || $request->boolean('refresh')) {
            $brief = $this->copilot->brief($user, $this->agencyId());
        }

        return response()->json(['request' => $this->present($brief)]);
    }

    public function saveSearch(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'query' => ['required', 'array'], 'query.type' => ['required', Rule::in(array_keys(Searches::TYPES))],
            'query.listing_id' => ['nullable', 'integer'], 'query.listing' => ['nullable', 'string', 'max:160'], 'query.days' => ['nullable', 'integer', 'min:1', 'max:365']]);
        $user = $this->user($request);
        abort_if(CopilotSavedSearch::query()->where('user_id', $user->id)->count() >= 30, 422, 'You can save up to 30 searches.');
        $search = CopilotSavedSearch::query()->create(['agency_id' => $this->agencyId(), 'user_id' => $user->id, 'name' => (string) $data['name'], 'query' => $data['query']]);

        return response()->json(['search' => ['id' => $search->id, 'name' => $search->name]]);
    }

    public function runSearch(Request $request, int $search): JsonResponse
    {
        $model = $this->search($request, $search);

        return response()->json(['name' => $model->name, 'results' => $this->searches->run($this->user($request), $this->agencyId(), $this->area($request), $model->query)]);
    }

    public function deleteSearch(Request $request, int $search): JsonResponse
    {
        $this->search($request, $search)->delete();

        return response()->json(['ok' => true]);
    }

    // ---- Principal: usage page and top-ups -------------------------------------------------------

    public function usagePage(Request $request): Response
    {
        $agencyId = $this->agencyId();
        [$from] = $this->usage->bounds();
        $rows = CopilotRequest::query()->where('agency_id', $agencyId)->where('created_at', '>=', $from)
            ->selectRaw('user_id, feature, count(*) as n, sum(case when counted then 1 else 0 end) as counted')->groupBy('user_id', 'feature')->get();
        $outcomes = CopilotRequest::query()->where('agency_id', $agencyId)->where('created_at', '>=', $from)->whereNotNull('outcome')
            ->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome');
        $agents = User::query()->whereIn('id', $rows->pluck('user_id')->unique())->get(['id', 'name'])->keyBy('id');
        $people = [];
        foreach ($rows->groupBy('user_id') as $userId => $features) {
            $people[] = ['name' => ($agents->get($userId)->name ?? 'Former staff'), 'used' => (int) $features->sum('counted'),
                'features' => $features->mapWithKeys(fn ($f) => [CopilotRequest::FEATURES[$f->getAttribute('feature')] ?? $f->getAttribute('feature') => (int) $f->getAttribute('n')])->all()];
        }

        return Inertia::render('areas/agency/copilot', [
            'available' => $this->copilot->available(),
            'voice' => app(Transcriber::class)->available(),
            'allowance' => $this->usage->allowance($agencyId),
            'topupLeft' => $this->usage->topupLeft($agencyId),
            'topup' => ['requests' => (int) config('copilot.topup.requests'), 'price' => '$'.number_format(((int) config('copilot.topup.price_cents')) / 100, 2)],
            'topups' => CopilotTopup::query()->where('agency_id', $agencyId)->latest('id')->limit(12)->get()->map(fn (CopilotTopup $t) => [
                'id' => $t->id, 'requests' => $t->requests, 'price' => '$'.number_format($t->price_cents / 100, 2), 'period' => $t->period, 'at' => $t->created_at?->toIso8601String()]),
            'people' => $people,
            'outcomes' => ['used' => (int) ($outcomes['used'] ?? 0), 'edited' => (int) ($outcomes['edited'] ?? 0), 'discarded' => (int) ($outcomes['discarded'] ?? 0)],
            'canBuy' => $this->current->role() === AgencyRole::Principal,
        ]);
    }

    public function topUp(Request $request): RedirectResponse
    {
        abort_unless($this->current->role() === AgencyRole::Principal, 403);
        $agency = $this->current->get();
        abort_unless($agency instanceof Agency, 404);
        $this->usage->topUp($agency, $this->user($request));

        return back()->with('status', 'Top-up added. It’s on your next invoice.');
    }

    // ---- Helpers ------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function present(CopilotRequest $r): array
    {
        return ['id' => $r->id, 'feature' => $r->feature, 'status' => $r->status, 'answer' => $r->answer, 'sources' => $r->sources ?? [],
            'json' => $r->meta['json'] ?? null, 'top' => $r->meta['top'] ?? null, 'appointments' => $r->meta['appointments'] ?? null,
            'figures_replaced' => (int) ($r->meta['figures_replaced'] ?? 0), 'counted' => $r->counted];
    }

    private function mine(Request $request, int $id): CopilotRequest
    {
        return CopilotRequest::query()->where('user_id', $this->user($request)->id)->where('agency_id', $this->agencyId())->findOrFail($id);
    }

    private function search(Request $request, int $id): CopilotSavedSearch
    {
        return CopilotSavedSearch::query()->where('user_id', $this->user($request)->id)->where('agency_id', $this->agencyId())->findOrFail($id);
    }

    private function deal(Request $request, int $id): PipelineDeal
    {
        $query = PipelineDeal::query()->where('agency_id', $this->agencyId());
        if ($this->area($request) === 'agent' || $this->current->role() === AgencyRole::Agent) {
            $query->where('agent_id', $this->user($request)->id);
        }

        return $query->findOrFail($id);
    }

    private function agencyId(): int
    {
        $id = $this->current->id();
        abort_if($id === null, 404);

        return (int) $id;
    }

    private function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
