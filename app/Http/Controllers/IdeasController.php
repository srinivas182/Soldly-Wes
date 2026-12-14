<?php

namespace App\Http\Controllers;

use App\Domain\Ideas\Idea;
use App\Domain\Ideas\Ideas;
use App\Domain\Ideas\Release;
use App\Domain\Ideas\Rewards;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Share an idea or report a problem, the board, What we're building, and What's new (Sprint 35.1). */
class IdeasController extends Controller
{
    public function __construct(private readonly Ideas $ideas, private readonly CurrentAgency $current, private readonly Rewards $rewards) {}

    /** Inside each area's group (agency, agent, seller). */
    public static function routes(string $area): void
    {
        Route::get('ideas', [self::class, 'index'])->defaults('area', $area)->name('ideas.index');
        Route::get('ideas/similar', [self::class, 'similar'])->defaults('area', $area)->middleware('throttle:60,1')->name('ideas.similar');
        Route::post('ideas', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:10,1')->name('ideas.store');
        Route::post('ideas/{idea}/vote', [self::class, 'vote'])->defaults('area', $area)->whereNumber('idea')->name('ideas.vote');
        Route::post('ideas/{idea}/follow', [self::class, 'follow'])->defaults('area', $area)->whereNumber('idea')->name('ideas.follow');
        Route::get('whats-new', [self::class, 'whatsNew'])->defaults('area', $area)->name('whats-new');
        Route::post('ideas/{idea}/shoutout', [self::class, 'shoutout'])->defaults('area', $area)->whereNumber('idea')->name('ideas.shoutout'); // Sprint 35.2
    }

    /** /ideas and /whats-new from emails: to the person's own area. */
    public static function shortcuts(): void
    {
        Route::get('ideas', [self::class, 'ideasHome'])->name('ideas.home');
        Route::get('whats-new', [self::class, 'whatsNewHome'])->name('whats-new.home');
    }

    public function ideasHome(Request $request, AreaResolver $areas): RedirectResponse
    {
        return $this->home($request, $areas, 'ideas');
    }

    public function whatsNewHome(Request $request, AreaResolver $areas): RedirectResponse
    {
        return $this->home($request, $areas, 'whats-new');
    }

    private function home(Request $request, AreaResolver $areas, string $page): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $area = collect([Area::Agency, Area::Agent, Area::Seller])->first(fn (Area $a) => $areas->canUse($user, $a));
        abort_if($area === null, 404);

        return redirect('/'.$area->value.'/'.$page);
    }

    public function index(Request $request, string $area): Response
    {
        $user = $this->authUser($request);
        $audience = Ideas::audience($area);
        $sort = $request->query('sort') === 'new' ? 'new' : 'top';
        $mine = DB::table('idea_votes')->where('user_id', $user->id)->pluck('idea_id')->flip();
        $following = DB::table('idea_followers')->where('user_id', $user->id)->pluck('idea_id')->flip();
        $board = Idea::query()->with('user:id,name')->where('audience', $audience)->where('kind', 'idea')->whereNull('hidden_at')
            ->whereIn('status', ['new', 'planned', 'building', 'shipped', 'declined'])
            ->when(is_string($request->query('q')) && $request->query('q') !== '', fn ($q) => $q->whereRaw('lower(title) like ?', ['%'.mb_strtolower((string) $request->query('q')).'%']))
            ->orderByRaw($sort === 'new' ? 'created_at desc' : "case when status in ('shipped', 'declined') then 1 else 0 end, votes_count desc, created_at desc")
            ->limit(100)->get();

        return Inertia::render('ideas/index', [
            'area' => $area,
            'sort' => $sort,
            'q' => is_string($request->query('q')) ? $request->query('q') : '',
            'board' => $board->map(fn (Idea $i) => $this->row($i, $mine, $following, $user))->values(),
            'building' => Idea::query()->where('audience', $audience)->where('kind', 'idea')->whereNull('hidden_at')->whereIn('status', ['planned', 'building'])
                ->orderByRaw("case when status = 'building' then 0 else 1 end")->orderByDesc('votes_count')->limit(50)->get()
                ->map(fn (Idea $i) => $this->row($i, $mine, $following, $user))->values(),
            'mine' => Idea::query()->where('user_id', $user->id)->latest('id')->limit(50)->get()
                ->map(fn (Idea $i) => [...$this->row($i, $mine, $following, $user), 'shoutout' => $i->shoutout, 'shoutout_post' => $i->shoutout === 'asked' ? $i->shoutout_post : null])->values(),
            // Rewards (Sprint 35.2)
            'credits' => ['balance' => $this->rewards->balance($user), 'history' => $this->rewards->history($user), 'founding' => $user->founding_contributor_at !== null],
        ]);
    }

    public function similar(Request $request, string $area): JsonResponse
    {
        return response()->json($this->ideas->similar(Ideas::audience($area), (string) $request->query('q', ''))
            ->map(fn (Idea $i) => ['id' => $i->id, 'title' => $i->title, 'votes' => $i->votes_count, 'status' => $i->statuses()[$i->status] ?? $i->status])->values());
    }

    public function store(Request $request, string $area): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['idea', 'problem', 'security'])],
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'page' => ['nullable', 'string', 'max:2000'],
            'browser' => ['nullable', 'string', 'max:500'],
            'screen' => ['nullable', 'string', 'max:40'],
            'error' => ['nullable', 'string', 'max:2000'],
            'share_name' => ['boolean'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $agency = in_array($area, ['agency', 'agent'], true) ? $this->current->get() : null;
        $screenshot = $request->file('screenshot');
        $this->ideas->submit($this->authUser($request), $area, $agency?->id, [
            'kind' => (string) $data['kind'], 'title' => (string) $data['title'], 'body' => (string) $data['body'],
            'page' => $data['page'] ?? null, 'browser' => $data['browser'] ?? null, 'screen' => $data['screen'] ?? null, 'error' => $data['error'] ?? null,
            'share_name' => (bool) ($data['share_name'] ?? false),
        ], $screenshot instanceof UploadedFile ? $screenshot : null);

        return back()->with('status', match ($data['kind']) {
            'idea' => 'Thanks. Your idea is on the board, and we\'ll tell you when it moves.',
            'security' => 'Thanks. Only our team can see this, and we\'ll be in touch.',
            default => 'Thanks. We\'ll look into it and tell you what we find.',
        });
    }

    public function vote(Request $request, int $idea, string $area): RedirectResponse
    {
        $this->ideas->vote($this->visible($area, $idea), $this->authUser($request), $request->boolean('on', true));

        return back();
    }

    public function follow(Request $request, int $idea, string $area): RedirectResponse
    {
        $this->ideas->follow($this->visible($area, $idea), $this->authUser($request), $request->boolean('on', true));

        return back();
    }

    /** "Can we thank you publicly?" (Sprint 35.2). */
    public function shoutout(Request $request, int $idea, string $area): RedirectResponse
    {
        $this->rewards->answerShoutout(Idea::query()->findOrFail($idea), $this->authUser($request), $request->boolean('yes'));

        return back()->with('status', $request->boolean('yes') ? 'Thank you. We\'ll share it soon.' : 'No problem. We won\'t post anything.');
    }

    public function whatsNew(Request $request, string $area): Response
    {
        $user = $this->authUser($request);
        /** @var \Illuminate\Database\Eloquent\Collection<int, Release> $releases */
        $releases = $this->ideas->releasesFor(Ideas::audience($area))->with('ideas:id,title')->limit(50)->get();
        $lastRead = $user->whats_new_read_at;
        $user->forceFill(['whats_new_read_at' => now()])->save();

        return Inertia::render('ideas/whats-new', [
            'area' => $area,
            'wall' => $this->rewards->wall(Ideas::audience($area)), // contributors this quarter, with their yes (Sprint 35.2)
            'releases' => $releases->map(fn (Release $r) => [
                'id' => $r->id, 'title' => $r->title, 'body' => $r->body, 'published_at' => $r->published_at?->toIso8601String(),
                'new' => $lastRead === null || ($r->published_at !== null && $r->published_at->gt($lastRead)),
                'ideas' => $r->ideas->map(fn (Idea $i) => ['id' => $i->id, 'title' => $i->title])->values(),
            ])->values(),
        ]);
    }

    private function visible(string $area, int $id): Idea
    {
        $idea = Idea::query()->where('audience', Ideas::audience($area))->findOrFail($id);
        abort_unless($idea->isPublic(), 404);

        return $idea;
    }

    /**
     * @param  Collection<int|string, int>  $mine
     * @param  Collection<int|string, int>  $following
     * @return array<string, mixed>
     */
    private function row(Idea $i, $mine, $following, User $user): array
    {
        return [
            'id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'body' => $i->body, 'status' => $i->status,
            'status_label' => $i->statuses()[$i->status] ?? $i->status, 'status_note' => $i->status_note, 'votes' => $i->votes_count,
            'voted' => $mine->has($i->id), 'following' => $following->has($i->id), 'mine' => $i->user_id === $user->id,
            'by' => $i->share_name && $i->user !== null ? (string) strtok($i->user->name, ' ') : null,
            'created_at' => $i->created_at->toIso8601String(),
        ];
    }
}
