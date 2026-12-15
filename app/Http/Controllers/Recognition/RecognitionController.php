<?php

namespace App\Http\Controllers\Recognition;

use App\Domain\Recognition\Models\Recognition;
use App\Domain\Recognition\Recognitions;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** 15-day recognition (Sprint 42.7): the pop-up for agents and principals, and the principal's review page. */
class RecognitionController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Recognitions $recognitions) {}

    public static function routes(string $area): void
    {
        Route::get('recognition/latest', [self::class, 'latest'])->defaults('area', $area)->middleware('throttle:30,1')->name('recognition.latest');
        Route::post('recognition/{recognition}/seen', [self::class, 'seen'])->defaults('area', $area)->whereNumber('recognition')->name('recognition.seen');
        if ($area === 'agency') {
            Route::get('recognition', [self::class, 'index'])->name('recognition.index');
            Route::put('recognition/send', [self::class, 'send'])->name('recognition.send');
            Route::put('recognition/team', [self::class, 'team'])->name('recognition.team');
        }
    }

    /** The newest sent recognition this person hasn't seen yet: their own, or the agency's for principals. */
    public function latest(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $agencyId = $this->current->id();
        if ($agencyId === null) {
            return response()->json(['recognition' => null]);
        }
        $manager = $this->current->role()?->canManageTeam() === true;
        $rec = Recognition::query()->with('signer:id,name')->where('agency_id', $agencyId)->where('status', 'sent')
            ->where('sent_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', 'agent')->where('user_id', $user->id))
                ->when($manager, fn ($q) => $q->orWhere('kind', 'agency')))
            ->whereNotExists(fn ($q) => $q->from('recognition_views')->whereColumn('recognition_views.recognition_id', 'recognitions.id')->where('recognition_views.user_id', $user->id))
            ->latest('sent_at')->first();

        return response()->json(['recognition' => $rec === null ? null : [
            'id' => $rec->id, 'kind' => $rec->kind, 'period' => $rec->periodLabel(), 'text' => $rec->text, 'note' => $rec->note,
            'from' => $rec->kind === 'agency' ? null : ($rec->signer?->name),
            'stats' => $this->statList($rec->stats),
        ]]);
    }

    public function seen(Request $request, int $recognition): JsonResponse
    {
        $user = $this->user($request);
        $rec = Recognition::query()->where('agency_id', $this->current->id())->findOrFail($recognition);
        abort_unless($rec->user_id === $user->id || ($rec->kind === 'agency' && $this->current->role()?->canManageTeam() === true), 403);
        DB::table('recognition_views')->insertOrIgnore(['recognition_id' => $rec->id, 'user_id' => $user->id, 'seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** The principal's page: this period's drafts to add a line to and send, and what was sent before. */
    public function index(Request $request): Response
    {
        $this->manager();
        $agency = $this->current->get();
        abort_if($agency === null, 403);
        $all = Recognition::query()->with(['user:id,name', 'signer:id,name'])->where('agency_id', $agency->id)->latest('period_start')->latest('id')->limit(200)->get();
        $latestStart = $all->max('period_start');
        $show = fn (Recognition $r) => [
            'id' => $r->id, 'name' => $r->user?->name, 'text' => $r->text, 'note' => $r->note, 'status' => $r->status,
            'from' => $r->signer?->name, 'stats' => $this->statList($r->stats),
        ];

        return Inertia::render('recognition/manage', [
            'on' => $this->recognitions->on($agency), 'hqOn' => $this->recognitions->hqOn(), 'teamOn' => $agency->recognition_on,
            'period' => $all->first()?->periodLabel(),
            'agencyNote' => ($a = $all->first(fn (Recognition $r) => $r->kind === 'agency' && $latestStart !== null && $r->period_start->equalTo($latestStart))) ? $show($a) : null,
            'agents' => $all->filter(fn (Recognition $r) => $r->kind === 'agent' && $latestStart !== null && $r->period_start->equalTo($latestStart))->map($show)->values(),
            'earlier' => $all->filter(fn (Recognition $r) => $r->kind === 'agent' && $r->status === 'sent' && $latestStart !== null && $r->period_start->lessThan($latestStart))
                ->take(30)->map(fn (Recognition $r) => ['id' => $r->id, 'name' => $r->user?->name, 'period' => $r->periodLabel(), 'summary' => Recognitions::phrases($r->stats)])->values(),
            'signer' => $this->user($request)->name,
        ]);
    }

    /** Sends the chosen drafts, signed by the principal, each with their optional line. */
    public function send(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->manager();
        $user = $this->user($request);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'notes' => ['nullable', 'array'], 'notes.*' => ['nullable', 'string', 'max:300'],
        ]);
        $sent = 0;
        $drafts = Recognition::query()->where('agency_id', $this->current->id())->where('kind', 'agent')->where('status', 'draft')->whereIn('id', $data['ids'])->get();
        foreach ($drafts as $rec) {
            $note = trim(Str::squish((string) ($data['notes'][$rec->id] ?? '')));
            $rec->forceFill(['note' => $note === '' ? null : $note, 'signed_by' => $user->id, 'status' => 'sent', 'sent_at' => now()])->save();
            $sent++;
        }
        if ($sent > 0) {
            $audit->log('recognition.sent', $this->current->get(), [], ['count' => $sent], $user);
        }

        return back()->with('status', $sent === 1 ? 'Sent. They will see it next time they open the back office.' : "Sent to {$sent} people. They will see it next time they open the back office.");
    }

    public function team(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->manager();
        $agency = $this->current->get();
        abort_if($agency === null, 403);
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $agency->forceFill(['recognition_on' => (bool) $data['on']])->save();
        $audit->log('recognition.team_switched', $agency, [], ['on' => (bool) $data['on']], $this->user($request));

        return back()->with('status', $data['on'] ? 'Fortnightly recognition is on.' : 'Fortnightly recognition is off.');
    }

    /**
     * @param  array<string, int>  $stats
     * @return list<array{label: string, value: int}>
     */
    private function statList(array $stats): array
    {
        $labels = ['listings_live' => 'New listings', 'sold' => 'Homes sold', 'offers_accepted' => 'Offers accepted', 'open_homes' => 'Open homes',
            'enquiries_replied' => 'Enquiries answered', 'lessons' => 'Lessons finished', 'practice' => 'AI practice'];
        $out = [];
        foreach ($labels as $key => $label) {
            if ((int) ($stats[$key] ?? 0) > 0) {
                $out[] = ['label' => $label, 'value' => (int) $stats[$key]];
            }
        }

        return $out;
    }

    private function manager(): void
    {
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
