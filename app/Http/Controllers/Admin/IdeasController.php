<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ideas\Idea;
use App\Domain\Ideas\Ideas;
use App\Domain\Ideas\Release;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** HQ: every idea and problem in one list, and What's new (Sprint 35.1). */
class IdeasController extends Controller
{
    public function __construct(private readonly Ideas $ideas) {}

    /** Inside the admin group. */
    public static function routes(): void
    {
        Route::get('ideas', [self::class, 'index'])->name('ideas.index');
        Route::put('ideas/{idea}/status', [self::class, 'status'])->whereNumber('idea')->name('ideas.status');
        Route::post('ideas/{idea}/merge', [self::class, 'merge'])->whereNumber('idea')->name('ideas.merge');
        Route::post('ideas/{idea}/hide', [self::class, 'hide'])->whereNumber('idea')->name('ideas.hide');
        Route::get('ideas/{idea}/screenshot', [self::class, 'screenshot'])->whereNumber('idea')->name('ideas.screenshot');
        Route::get('releases', [self::class, 'releases'])->name('releases.index');
        Route::post('releases', [self::class, 'storeRelease'])->name('releases.store');
        Route::put('releases/{release}', [self::class, 'updateRelease'])->whereNumber('release')->name('releases.update');
        Route::post('releases/{release}/publish', [self::class, 'publish'])->whereNumber('release')->name('releases.publish');
        Route::delete('releases/{release}', [self::class, 'destroyRelease'])->whereNumber('release')->name('releases.destroy');
        Route::put('releases/{release}/site', [self::class, 'releaseOnSite'])->whereNumber('release')->name('releases.site'); // Sprint 36.2
    }

    public function index(Request $request): Response
    {
        $kind = in_array($request->query('kind'), ['idea', 'problem', 'security'], true) ? (string) $request->query('kind') : 'idea';
        $status = is_string($request->query('status')) ? $request->query('status') : 'open';
        $list = Idea::query()->with('user:id,name,email')->where('kind', $kind)
            ->when($status === 'open', fn ($q) => $q->whereNotIn('status', ['shipped', 'declined', 'merged', 'fixed', 'cant_reproduce']))
            ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc($request->query('sort') === 'new' ? 'created_at' : 'votes_count')->orderByDesc('id')->limit(200)->get();

        return Inertia::render('admin/ideas', [
            'kind' => $kind,
            'status' => $status,
            'counts' => [
                'idea' => Idea::query()->where('kind', 'idea')->where('status', 'new')->count(),
                'problem' => Idea::query()->where('kind', 'problem')->where('status', 'new')->count(),
                'security' => Idea::query()->where('kind', 'security')->whereIn('status', ['new', 'confirmed'])->count(),
            ],
            'statuses' => $kind === 'idea' ? Idea::IDEA_STATUSES : Idea::PROBLEM_STATUSES,
            'ideas' => $list->map(fn (Idea $i) => [
                'id' => $i->id, 'title' => $i->title, 'body' => $i->body, 'status' => $i->status, 'status_note' => $i->status_note, 'votes' => $i->votes_count,
                'area' => $i->area, 'audience' => $i->audience, 'page' => $i->page, 'context' => $i->context, 'has_screenshot' => $i->screenshot_path !== null,
                'hidden' => $i->hidden_at !== null, 'merged_into' => $i->merged_into_id, 'from' => $i->user !== null ? $i->user->name.' ('.$i->user->email.')' : 'Someone',
                'created_at' => $i->created_at->toIso8601String(),
            ])->values(),
            'suggestions' => $kind === 'idea' ? array_map(fn (array $p) => ['from' => ['id' => $p['from']->id, 'title' => $p['from']->title, 'votes' => $p['from']->votes_count],
                'into' => ['id' => $p['into']->id, 'title' => $p['into']->title, 'votes' => $p['into']->votes_count], 'score' => $p['score']], $this->ideas->mergeSuggestions()) : [],
        ]);
    }

    public function status(Request $request, int $idea): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', 'max:16'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->ideas->setStatus(Idea::query()->findOrFail($idea), (string) $data['status'], $data['note'] ?? null, $this->authUser($request));

        return back();
    }

    public function merge(Request $request, int $idea): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'integer']]);
        $this->ideas->merge(Idea::query()->findOrFail($idea), Idea::query()->findOrFail((int) $data['into']), $this->authUser($request));

        return back()->with('status', 'Merged. Votes and followers moved across.');
    }

    public function hide(Request $request, int $idea): RedirectResponse
    {
        $this->ideas->hide(Idea::query()->findOrFail($idea), $request->boolean('hidden', true), $this->authUser($request));

        return back();
    }

    public function screenshot(int $idea): SymfonyResponse
    {
        $model = Idea::query()->findOrFail($idea);
        $disk = Storage::disk(Ideas::DISK);
        // Sprint 49.1: read through the disk, so it works on the server's own disk and on Spaces alike.
        abort_if($model->screenshot_path === null || ! $disk->exists($model->screenshot_path), 404);

        return $disk->response($model->screenshot_path, null, ['Content-Security-Policy' => "default-src 'none'", 'X-Content-Type-Options' => 'nosniff']);
    }

    public function releases(): Response
    {
        return Inertia::render('admin/releases', [
            'releases' => Release::query()->with('ideas:id,title')->latest('id')->limit(100)->get()->map(fn (Release $r) => [
                'id' => $r->id, 'title' => $r->title, 'body' => $r->body, 'audience' => $r->audience, 'published_at' => $r->published_at?->toIso8601String(), 'show_on_site' => $r->show_on_site,
                'ideas' => $r->ideas->map(fn (Idea $i) => ['id' => $i->id, 'title' => $i->title])->values(),
            ])->values(),
            'audiences' => Release::AUDIENCES,
            'linkable' => Idea::query()->where('kind', 'idea')->whereIn('status', ['planned', 'building', 'new'])->whereNull('hidden_at')->orderByDesc('votes_count')->limit(200)
                ->get(['id', 'title', 'status', 'votes_count'])->map(fn (Idea $i) => ['id' => $i->id, 'title' => $i->title, 'status' => $i->status, 'votes' => $i->votes_count])->values(),
        ]);
    }

    public function storeRelease(Request $request): RedirectResponse
    {
        $release = Release::query()->create([...$this->releaseData($request), 'created_by' => $this->authUser($request)->id]);
        $release->ideas()->sync($this->ideaIds($request));

        return back()->with('status', 'Saved as a draft.');
    }

    public function updateRelease(Request $request, int $release): RedirectResponse
    {
        $model = Release::query()->whereNull('published_at')->findOrFail($release);
        $model->fill($this->releaseData($request))->save();
        $model->ideas()->sync($this->ideaIds($request));

        return back()->with('status', 'Saved.');
    }

    public function publish(Request $request, int $release): RedirectResponse
    {
        $this->ideas->publish(Release::query()->findOrFail($release), $this->authUser($request));

        return back()->with('status', 'Published. Everyone who asked for it has been told.');
    }

    public function destroyRelease(int $release): RedirectResponse
    {
        Release::query()->whereNull('published_at')->findOrFail($release)->delete();

        return back();
    }

    /** @return array{title: string, body: string, audience: string, show_on_site: bool} */
    private function releaseData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:10000'],
            'audience' => ['required', Rule::in(array_keys(Release::AUDIENCES))], 'ideas' => ['array'], 'ideas.*' => ['integer'], 'show_on_site' => ['boolean'],
        ]);

        return ['title' => (string) $data['title'], 'body' => (string) $data['body'], 'audience' => (string) $data['audience'], 'show_on_site' => $request->boolean('show_on_site', true)];
    }

    /** Show or hide a release under "Recently added" on soldsolo.com.au, published or not (Sprint 36.2). */
    public function releaseOnSite(Request $request, int $release): RedirectResponse
    {
        $request->validate(['show_on_site' => ['required', 'boolean']]);
        Release::query()->findOrFail($release)->forceFill(['show_on_site' => $request->boolean('show_on_site')])->save();

        return back();
    }

    /** @return list<int> */
    private function ideaIds(Request $request): array
    {
        $ids = array_map('intval', (array) $request->input('ideas', []));

        return array_values(Idea::query()->whereIn('id', $ids)->where('kind', 'idea')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
