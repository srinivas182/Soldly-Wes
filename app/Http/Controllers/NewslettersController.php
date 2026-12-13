<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Newsletter\MarketUpdates;
use App\Domain\Newsletter\Newsletter;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Newsletter\NewsletterSetting;
use App\Domain\Newsletter\NewsletterTemplates;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Newsletters and the monthly market update (Sprint 33.5). Agents send to the people they look
 * after; principals can send to everyone and approve the market update template once.
 */
class NewslettersController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Newsletters $newsletters, private readonly MarketUpdates $updates) {}

    public static function routes(string $area): void
    {
        Route::get('newsletters', [self::class, 'index'])->defaults('area', $area)->name('newsletters.index');
        Route::post('newsletters', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:30,1')->name('newsletters.store');
        Route::get('newsletters/{newsletter}', [self::class, 'edit'])->defaults('area', $area)->whereNumber('newsletter')->name('newsletters.edit');
        Route::put('newsletters/{newsletter}', [self::class, 'update'])->whereNumber('newsletter')->middleware('throttle:60,1')->name('newsletters.update');
        Route::post('newsletters/{newsletter}/send', [self::class, 'send'])->whereNumber('newsletter')->middleware('throttle:20,1')->name('newsletters.send');
        Route::post('newsletters/{newsletter}/approve', [self::class, 'approve'])->whereNumber('newsletter')->name('newsletters.approve'); // Sprint 33.9
        Route::post('newsletters/{newsletter}/cancel', [self::class, 'cancel'])->whereNumber('newsletter')->name('newsletters.cancel');
        Route::delete('newsletters/{newsletter}', [self::class, 'destroy'])->whereNumber('newsletter')->name('newsletters.destroy');
        Route::put('market-update', [self::class, 'settings'])->name('newsletters.settings');
    }

    public function index(Request $request, string $area): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $manager = $this->newsletters->canManage($user, $agency->id);
        $all = $area === 'agency' && $manager;
        $list = Newsletter::query()->where('agency_id', $agency->id)->when(! $all, fn ($q) => $q->where('user_id', $user->id))->where('status', '!=', 'cancelled')
            ->latest('updated_at')->limit(100)->get();
        $senders = DB::table('users')->whereIn('id', $list->pluck('user_id')->filter())->pluck('name', 'id');
        $setting = $this->updates->settings($agency);
        $sample = $this->updates->build($agency, $user, now('Australia/Sydney')->subMonthNoOverflow()->format('Y-m'), $setting, false, false);

        return Inertia::render('areas/'.$area.'/newsletters', [
            'newsletters' => $list->map(fn (Newsletter $n) => [
                'id' => $n->id, 'kind' => $n->kind, 'kind_label' => Newsletter::KINDS[$n->kind] ?? $n->kind, 'subject' => $n->subject, 'status' => $n->status,
                'sender' => $n->user_id !== null ? ($senders[$n->user_id] ?? null) : null, 'scheduled_at' => $n->scheduled_at?->toIso8601String(), 'sent_at' => $n->sent_at?->toIso8601String(),
                'report' => $n->status === 'sent' ? $this->newsletters->report($n) : null,
            ])->values(),
            'templates' => collect(NewsletterTemplates::all())->map(fn (array $t, string $k) => ['key' => $k, 'name' => $t['name']])->values(),
            'market' => [
                'on' => $setting->market_update, 'approved' => $setting->approved_at !== null, 'day_of_month' => $setting->day_of_month, 'intro' => (string) $setting->intro,
                'sections' => $setting->sectionsOn(), 'section_labels' => NewsletterSetting::SECTIONS,
                'preview' => $this->newsletters->render($sample, null, null, null),
            ],
            'can_manage' => $manager,
        ]);
    }

    public function store(Request $request, string $area): RedirectResponse
    {
        $data = $request->validate(['template' => ['required', Rule::in(array_keys(NewsletterTemplates::all()))]]);
        $newsletter = $this->newsletters->start($this->agency(), $this->authUser($request), (string) $data['template']);

        return redirect("/{$area}/newsletters/{$newsletter->id}");
    }

    public function edit(Request $request, int $newsletter, string $area): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $model = $this->find($user, $newsletter);
        $listings = DB::table('listings')->where('agency_id', $agency->id)->whereNull('deleted_at')
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::Sold->value])
            ->orderByRaw('case when lead_agent_id = ? then 0 else 1 end', [$user->id])->latest('updated_at')->limit(60)
            ->get(['id', 'street_number', 'street_name', 'suburb_name', 'status'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'label' => trim(trim($l->street_number.' '.$l->street_name).', '.$l->suburb_name, ', ').($l->status === ListingStatus::Sold->value ? ' (sold)' : '')])->values();

        return Inertia::render('areas/'.$area.'/newsletter', [
            'newsletter' => [
                'id' => $model->id, 'kind' => $model->kind, 'subject' => $model->subject, 'blocks' => $model->blocks, 'audience' => $model->audience ?? ['groups' => array_keys(Newsletter::GROUPS), 'tag' => null, 'everyone' => false],
                'status' => $model->status, 'editable' => $model->editable(), 'scheduled_at' => $model->scheduled_at?->toIso8601String(), 'sent_at' => $model->sent_at?->toIso8601String(),
            ],
            'audience_count' => $this->newsletters->audience($model)->count(),
            'groups' => Newsletter::GROUPS,
            'listings' => $listings,
            'preview' => $this->newsletters->render($model, null, null, null),
            'report' => $model->status === 'sent' ? $this->newsletters->report($model) : null,
            'can_manage' => $this->newsletters->canManage($user, $agency->id),
        ]);
    }

    public function update(Request $request, int $newsletter): RedirectResponse
    {
        $user = $this->authUser($request);
        $model = $this->find($user, $newsletter);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'blocks' => ['required', 'array', 'min:1', 'max:'.Newsletters::MAX_BLOCKS],
            'blocks.*.type' => ['required', Rule::in(Newsletter::BLOCKS)],
            'audience' => ['required', 'array'],
            'audience.groups' => ['array'], 'audience.groups.*' => [Rule::in(array_keys(Newsletter::GROUPS))],
            'audience.tag' => ['nullable', 'string', 'max:40'],
            'audience.everyone' => ['boolean'],
        ]);
        /** @var list<array<string, mixed>> $blocks */
        $blocks = array_values((array) $request->input('blocks'));
        $this->newsletters->update($model, $user, ['subject' => (string) $data['subject'], 'blocks' => $blocks, 'audience' => [
            'groups' => array_values((array) ($data['audience']['groups'] ?? [])), 'tag' => $data['audience']['tag'] ?? null, 'everyone' => (bool) ($data['audience']['everyone'] ?? false),
        ]]);

        return back()->with('status', 'Saved.');
    }

    public function send(Request $request, int $newsletter): RedirectResponse
    {
        $user = $this->authUser($request);
        $model = $this->find($user, $newsletter);
        $data = $request->validate(['at' => ['nullable', 'date', 'after:now', 'before:+60 days']]);
        $at = isset($data['at']) ? Carbon::parse((string) $data['at'], 'Australia/Sydney')->utc() : null;
        $this->newsletters->send($model, $user, $at);

        if ($model->refresh()->status === 'waiting') {
            return back()->with('status', 'Sent to your principal to approve.');
        }

        return back()->with('status', $at === null ? 'Sending now. The report fills in as people open it.' : 'Scheduled.');
    }

    public function approve(Request $request, int $newsletter): RedirectResponse
    {
        $this->newsletters->approve($this->find($this->authUser($request), $newsletter), $this->authUser($request));

        return back()->with('status', 'Approved and on its way.');
    }

    public function cancel(Request $request, int $newsletter): RedirectResponse
    {
        $this->newsletters->cancel($this->find($this->authUser($request), $newsletter));

        return back()->with('status', 'Cancelled. It won’t be sent.');
    }

    public function destroy(Request $request, int $newsletter): RedirectResponse
    {
        $model = $this->find($this->authUser($request), $newsletter);
        abort_unless($model->status === 'draft', 422, 'Only drafts can be deleted.');
        $model->delete();

        return back()->with('status', 'Draft deleted.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        abort_unless($this->newsletters->canManage($user, $agency->id), 403);
        $data = $request->validate([
            'market_update' => ['required', 'boolean'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:28'],
            'intro' => ['required', 'string', 'max:2000'],
            'sections' => ['required', 'array'], 'sections.*' => ['boolean'],
            'approve' => ['boolean'],
        ]);
        $setting = $this->updates->save($agency, $user, ['market_update' => (bool) $data['market_update'], 'day_of_month' => (int) $data['day_of_month'], 'intro' => (string) $data['intro'],
            'sections' => array_map(fn ($v) => (bool) $v, (array) $data['sections'])], (bool) ($data['approve'] ?? false));

        return back()->with('status', $setting->approved_at !== null ? 'Saved. Each agent’s update goes on day '.$setting->day_of_month.' of the month.' : 'Saved. It starts once you approve the template.');
    }

    /** Agents see their own newsletters; principals see the agency's. */
    private function find(User $user, int $id): Newsletter
    {
        $agency = $this->agency();

        return Newsletter::query()->where('agency_id', $agency->id)
            ->when(! $this->newsletters->canManage($user, $agency->id), fn ($q) => $q->where('user_id', $user->id))->findOrFail($id);
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }
}
