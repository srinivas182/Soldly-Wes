<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Mcs\McsCard;
use App\Domain\Mcs\McsPartner;
use App\Domain\Mcs\McsResults;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → MCS partner → Results (Sprint 35.5). */
class McsResultsController extends Controller
{
    public function __construct(private readonly McsResults $results) {}

    public static function routes(): void
    {
        Route::get('mcs/results', [self::class, 'index'])->name('mcs.results');
        Route::get('mcs/results.csv', [self::class, 'csv'])->name('mcs.results.csv');
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::post('mcs/projects', [self::class, 'store'])->name('mcs.projects.store');
            Route::delete('mcs/projects/{project}', [self::class, 'destroy'])->whereNumber('project')->name('mcs.projects.destroy');
        });
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'by' => ['nullable', Rule::in(array_keys(McsResults::GROUPINGS))]]);
        $from = isset($data['from']) ? Carbon::parse((string) $data['from'], 'Australia/Sydney')->startOfDay()->utc() : now()->subDays(90);
        $to = isset($data['to']) ? Carbon::parse((string) $data['to'], 'Australia/Sydney')->endOfDay()->utc() : now();

        return [$from, $to, (string) ($data['by'] ?? 'angle')];
    }

    public function index(Request $request): Response
    {
        [$from, $to, $by] = $this->range($request);

        return Inertia::render('admin/mcs-results', [
            'filters' => ['from' => $from->copy()->setTimezone('Australia/Sydney')->toDateString(), 'to' => $to->copy()->setTimezone('Australia/Sydney')->toDateString(), 'by' => $by],
            'groupings' => McsResults::GROUPINGS,
            'funnel' => $this->results->funnel($from, $to, $by),
            'reach' => $this->results->reach(12),
            'revenue' => $this->results->revenue($from, $to),
            'projects' => DB::table('mcs_projects')->leftJoin('users', 'users.id', '=', 'mcs_projects.user_id')->latest('won_on')->limit(50)
                ->get(['mcs_projects.id', 'mcs_projects.title', 'mcs_projects.value_cents', 'mcs_projects.won_on', 'mcs_projects.source', 'mcs_projects.angle', 'users.name as client']),
            'tests' => McsCard::query()->whereNotNull('ab_group')->orderBy('ab_group')->orderBy('id')->get()->map(fn (McsCard $c) => [
                'id' => $c->id, 'group' => $c->ab_group, 'headline' => $c->headline, 'active' => $c->active, 'retired' => $c->ab_retired_at !== null,
                'shown' => DB::table('mcs_events')->where('card_id', $c->id)->where('event', 'shown')->count(),
                'book_clicked' => DB::table('mcs_events')->where('card_id', $c->id)->where('event', 'book_clicked')->count(),
            ])->values(),
            'cards' => McsCard::query()->orderBy('id')->get(['id', 'headline', 'angle']),
            'angles' => DB::table('mcs_angles')->orderBy('sort')->pluck('name', 'key'),
            'abMinShown' => (int) app(McsPartner::class)->settings()['ab_min_shown'],
        ]);
    }

    public function csv(Request $request): \Illuminate\Http\Response
    {
        [$from, $to, $by] = $this->range($request);

        return response($this->results->csv($from, $to, $by), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mcs-results-'.$by.'-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.csv"']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'value' => ['required', 'numeric', 'min:1', 'max:100000000'], 'won_on' => ['required', 'date', 'before_or_equal:today'],
            'source' => ['required', Rule::in(['card', 'tailored', 'referral', 'other'])], 'card_id' => ['nullable', 'integer', 'exists:mcs_cards,id'],
            'angle' => ['nullable', 'string', 'exists:mcs_angles,key'], 'client_email' => ['nullable', 'email'], 'referrer_email' => ['nullable', 'email'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $userId = fn (?string $email) => $email !== null && $email !== '' ? DB::table('users')->where('email', mb_strtolower($email))->value('id') : null;
        $this->results->recordProject([
            'title' => (string) $data['title'], 'value_cents' => (int) round((float) $data['value'] * 100), 'won_on' => (string) $data['won_on'], 'source' => (string) $data['source'],
            'card_id' => $data['source'] === 'card' && isset($data['card_id']) ? (int) $data['card_id'] : null,
            'angle' => in_array($data['source'], ['card', 'tailored'], true) ? ($data['angle'] ?? null) : null,
            'user_id' => $userId($data['client_email'] ?? null), 'referrer_user_id' => $data['source'] === 'referral' ? $userId($data['referrer_email'] ?? null) : null,
            'note' => $data['note'] ?? null,
        ], $this->authUser($request));

        return back()->with('status', 'Project recorded.');
    }

    public function destroy(int $project): RedirectResponse
    {
        DB::table('mcs_projects')->where('id', $project)->delete();

        return back();
    }
}
