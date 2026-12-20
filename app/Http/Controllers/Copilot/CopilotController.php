<?php

namespace App\Http\Controllers\Copilot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Copilot\Copilot;
use App\Domain\Copilot\CopilotUsage;
use App\Domain\Copilot\CrmActions;
use App\Domain\Copilot\Jobs\CheckVoiceNote;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Models\CopilotSavedSearch;
use App\Domain\Copilot\Searches;
use App\Domain\Copilot\Transcribe\ReadyAtOnce;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            Route::post('quick-add', [self::class, 'quickAdd'])->defaults('area', $area)->name('quick-add'); // Sprint 50.7
            Route::get('requests/{copilotRequest}', [self::class, 'show'])->defaults('area', $area)->whereNumber('copilotRequest')->name('show');
            Route::post('requests/{copilotRequest}/apply', [self::class, 'apply'])->defaults('area', $area)->whereNumber('copilotRequest')->name('apply');
            Route::post('requests/{copilotRequest}/confirm', [self::class, 'confirm'])->defaults('area', $area)->whereNumber('copilotRequest')->name('confirm'); // Sprint 50.10
            Route::post('transcribe', [self::class, 'transcribe'])->defaults('area', $area)->name('transcribe');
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
            'examples' => ['Who inspected 12 Smith St but hasn’t made an offer?', 'Which of my listings have had no enquiry this week?', 'Which buyers are waiting for a reply?',
                'Who’s overdue today?', 'Move Kim Park to Appraised'], // the last two act on the CRM, after a confirm (Sprint 50.10)
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:600'], 'page' => ['nullable', 'string', 'max:300']]);
        $result = $this->copilot->ask($this->user($request), $this->agencyId(), $this->area($request), (string) $data['question'], $data['page'] ?? null);

        return response()->json(['request' => $this->present($result['request']), 'results' => $result['results'], 'query' => $result['query'],
            'description' => $result['query'] !== null ? Searches::describe($result['query']) : null, 'action' => $result['action'] ?? null]);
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
    /** Quick add from a few spoken or typed words (Sprint 50.7): the answer fills the quick-add form. */
    public function quickAdd(Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required_without:audio', 'nullable', 'string', 'max:2000'],
            'audio' => ['required_without:text', 'nullable', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a,video/webm'],
        ]);
        $user = $this->user($request);
        if (($data['text'] ?? null) !== null && $data['text'] !== '') {
            return response()->json(['request' => $this->present($this->copilot->quickAdd($user, $this->agencyId(), (string) $data['text']))]);
        }
        $transcriber = app(Transcriber::class);
        if (! $transcriber->available()) {
            throw ValidationException::withMessages(['audio' => 'Speaking isn’t switched on yet. Type a few words instead.']);
        }
        $this->usage->ensure($this->agencyId(), $user, 'quick_add');
        $file = $request->file('audio');
        abort_if($file === null || is_array($file), 422);
        $copilotRequest = CopilotRequest::query()->create(['agency_id' => $this->agencyId(), 'user_id' => $user->id, 'feature' => 'quick_add', 'status' => 'transcribing', 'counted' => true, 'meta' => []]);
        try {
            $job = $transcriber->start((string) $file->get(), (string) $file->getMimeType(), 'soldly-'.$copilotRequest->id.'-'.Str::lower(Str::random(10)));
        } catch (TranscribeFailed $e) {
            $copilotRequest->forceFill(['status' => 'failed', 'answer' => $e->getMessage()])->save();
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        CheckVoiceNote::dispatch($copilotRequest->id, $job)->delay(now()->addSeconds(self::waitFor($transcriber, $job)));

        return response()->json(['request' => $this->present($copilotRequest->refresh())]);
    }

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
        CheckVoiceNote::dispatch($copilotRequest->id, $job)->delay(now()->addSeconds(self::waitFor($transcriber, $job)));

        return response()->json(['request' => $this->present($copilotRequest->refresh())]);
    }

    /** Polled while a voice note is turned into text. */
    public function show(Request $request, int $copilotRequest): JsonResponse
    {
        return response()->json(['request' => $this->present($this->mine($request, $copilotRequest))]);
    }

    /** Does what an Ask Soldly confirm card said (Sprint 50.10). */
    public function confirm(Request $request, int $copilotRequest): JsonResponse
    {
        $model = $this->mine($request, $copilotRequest);
        abort_unless($model->feature === 'action' && $model->status === 'done', 422);
        $data = $request->validate(['choice' => ['nullable', 'integer']]);
        $area = $this->area($request);
        abort_unless(in_array($area, ['agent', 'agency'], true), 404);
        $done = DB::transaction(fn () => app(CrmActions::class)->confirm($this->user($request), $area, $model, isset($data['choice']) ? (int) $data['choice'] : null));

        return response()->json($done);
    }

    /** Speak a question to Ask Soldly: the words come back to ask (Sprint 50.10). */
    public function transcribe(Request $request): JsonResponse
    {
        $request->validate(['audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a,video/webm']]);
        $transcriber = app(Transcriber::class);
        if (! $transcriber->available()) {
            throw ValidationException::withMessages(['audio' => 'Speaking isn’t switched on yet. Type instead.']);
        }
        $file = $request->file('audio');
        abort_if($file === null || is_array($file), 422);
        $copilotRequest = CopilotRequest::query()->create(['agency_id' => $this->agencyId(), 'user_id' => $this->user($request)->id, 'feature' => 'transcribe', 'status' => 'transcribing', 'counted' => false, 'meta' => []]);
        try {
            $job = $transcriber->start((string) $file->get(), (string) $file->getMimeType(), 'soldly-'.$copilotRequest->id.'-'.Str::lower(Str::random(10)));
        } catch (TranscribeFailed $e) {
            $copilotRequest->forceFill(['status' => 'failed', 'answer' => $e->getMessage()])->save();
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        CheckVoiceNote::dispatch($copilotRequest->id, $job)->delay(now()->addSeconds(self::waitFor($transcriber, $job)));

        return response()->json(['request' => $this->present($copilotRequest->refresh())]);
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

    /** Seconds before checking a voice clip: none when the text is already back (OpenAI, Sprint 50.12). */
    private static function waitFor(Transcriber $transcriber, string $job): int
    {
        return $transcriber instanceof ReadyAtOnce && $transcriber->readyAtOnce($job) ? 0 : 5;
    }
}
