<?php

namespace App\Http\Controllers\Academy;

use App\Domain\Academy\Academy;
use App\Domain\Academy\Models\SimSession;
use App\Domain\Academy\Simulator;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Academy's AI simulator (Sprint 41.3): practise a conversation, then get a score and feedback. */
class PracticeController extends Controller
{
    public function __construct(private readonly Simulator $simulator, private readonly Academy $academy, private readonly AiCredits $credits, private readonly CurrentAgency $current) {}

    /** Registered before the course routes, so "practice" is never read as a course. */
    public static function routes(string $area): void
    {
        Route::get('academy/practice', [self::class, 'index'])->defaults('area', $area)->name('academy.practice');
        Route::post('academy/practice', [self::class, 'start'])->defaults('area', $area)->middleware('throttle:10,1')->name('academy.practice.start');
        Route::get('academy/practice/{session}', [self::class, 'show'])->defaults('area', $area)->whereNumber('session')->name('academy.practice.show');
        Route::post('academy/practice/{session}/reply', [self::class, 'reply'])->defaults('area', $area)->whereNumber('session')->middleware('throttle:40,1')->name('academy.practice.reply');
        Route::post('academy/practice/{session}/finish', [self::class, 'finish'])->defaults('area', $area)->whereNumber('session')->middleware('throttle:10,1')->name('academy.practice.finish');
    }

    public function index(Request $request): Response
    {
        $agencyId = $this->agencyId();
        $user = $this->user($request);

        return Inertia::render('academy/practice', [
            'area' => (string) $request->route('area'),
            'available' => $this->simulator->available(),
            'scenarios' => collect(Simulator::SCENARIOS)->map(fn (array $s, string $key) => ['key' => $key, 'label' => $s['label'], 'blurb' => $s['blurb']])->values(),
            'credits' => $this->credits->left($agencyId),
            'recent' => SimSession::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->where('status', '!=', 'failed')->latest('id')->limit(10)->get()
                ->map(fn (SimSession $s) => ['id' => $s->id, 'scenario' => Simulator::SCENARIOS[$s->scenario]['label'] ?? $s->scenario, 'difficulty' => $s->difficulty,
                    'status' => $s->status, 'score' => $s->score, 'date' => $s->created_at->timezone('Australia/Sydney')->format('j M Y')])->values(),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate(['scenario' => ['required', Rule::in(array_keys(Simulator::SCENARIOS))], 'difficulty' => ['required', Rule::in(array_keys(Simulator::DIFFICULTIES))]]);
        $session = $this->simulator->start($this->user($request), $this->agencyId(), (string) $data['scenario'], (string) $data['difficulty']);

        return redirect('/'.$request->route('area').'/academy/practice/'.$session->id);
    }

    public function show(Request $request, int $session): Response
    {
        $model = $this->own($request, $session);
        $s = Simulator::SCENARIOS[$model->scenario];

        return Inertia::render('academy/practice-session', [
            'area' => (string) $request->route('area'),
            'session' => [
                'id' => $model->id, 'scenario' => $s['label'], 'blurb' => $s['blurb'], 'role' => $model->persona['role'] ?? 'vendor', 'difficulty' => $model->difficulty,
                'example' => $model->persona['example'] ?? [], 'turns' => $model->turns, 'status' => $model->status, 'score' => $model->score, 'feedback' => $model->feedback,
                'turnsLeft' => max(0, Simulator::MAX_TURNS - $model->agentTurns()),
            ],
        ]);
    }

    public function reply(Request $request, int $session): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);
        $this->simulator->reply($this->own($request, $session), (string) $data['text']);

        return back();
    }

    public function finish(Request $request, int $session): RedirectResponse
    {
        $this->simulator->finish($this->own($request, $session));

        return back();
    }

    /** Only the person's own sessions, in the agency they're working in. */
    private function own(Request $request, int $id): SimSession
    {
        abort_unless($this->academy->enabled(), 404);

        return SimSession::query()->where('agency_id', $this->agencyId())->where('user_id', $this->user($request)->id)->where('status', '!=', 'failed')->findOrFail($id);
    }

    private function agencyId(): int
    {
        abort_unless($this->academy->enabled(), 404);
        $id = $this->current->id();
        abort_if($id === null, 403);

        return $id;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
