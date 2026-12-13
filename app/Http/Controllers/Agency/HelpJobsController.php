<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Marketplace\HelpBookings;
use App\Domain\Marketplace\HelpWork;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskMessage;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Get Help jobs for agencies and their agents (Sprints 10.2 and 10.3): requests to accept, decline
 * or suggest another time for, and the workspace for each job: messages, the checklist, and
 * marking it done with proof. Agents see requests for their agency and their own jobs.
 */
class HelpJobsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly HelpBookings $bookings, private readonly HelpWork $work) {}

    public static function routes(string $area, string $path): void
    {
        Route::get($path, [self::class, 'index'])->defaults('area', $area)->name('help.jobs');
        Route::get("{$path}/{task}", [self::class, 'show'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.show');
        Route::get("{$path}/{task}/photo", [self::class, 'photo'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.photo');
        Route::post("{$path}/{task}/accept", [self::class, 'accept'])->defaults('area', $area)->whereNumber('task')->middleware('throttle:30,1')->name('help.jobs.accept');
        Route::post("{$path}/{task}/decline", [self::class, 'decline'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.decline');
        Route::post("{$path}/{task}/suggest", [self::class, 'suggest'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.suggest');
        Route::post("{$path}/{task}/messages", [self::class, 'message'])->defaults('area', $area)->whereNumber('task')->middleware('throttle:30,1')->name('help.jobs.message');
        Route::put("{$path}/{task}/checklist", [self::class, 'checklist'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.checklist');
        Route::post("{$path}/{task}/done", [self::class, 'done'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.done');
        Route::post("{$path}/{task}/cancel", [self::class, 'cancel'])->defaults('area', $area)->whereNumber('task')->name('help.jobs.cancel');
    }

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $area = $this->area($request);
        $user = $this->user($request);
        $requests = $area === 'agent' && ! $this->isMarketplaceAgent($agency, $user) ? collect() : HelpTaskOffer::query()->where('agency_id', $agency->id)->where('response', 'waiting')->whereNotNull('offered_at')
            ->with('task')->orderBy('expires_at')->get()->filter(fn (HelpTaskOffer $o) => $o->task->status === 'offered');

        return Inertia::render('areas/agency/help-jobs', [
            'area' => $area,
            'base' => $this->base($area),
            'requests' => $requests->map(fn (HelpTaskOffer $o) => [
                'id' => $o->task->id,
                'label' => $o->task->label(),
                'suburb' => $o->task->listing->suburb_name ?? $o->task->estimate?->suburb?->name,
                'when' => $o->task->when(),
                'scheduled' => $o->task->scheduled_for !== null,
                'price' => $o->task->assisted ? AgencyService::money($o->price_cents).' (paid by '.Brand::name().')' : AgencyService::money($o->price_cents),
                'urgent' => $o->task->urgent,
                'notes' => $o->task->notes,
                'answer_by' => $o->expires_at?->setTimezone($this->tz($o->task))->format('g:ia D j M'),
            ])->values(),
            'jobs' => $this->jobs($agency, $area, $user)->latest('id')->limit(50)->get()->map(fn (HelpTask $t) => [
                'id' => $t->id,
                'label' => $t->label().($t->stage === 'remove' ? ' (take down)' : ''),
                'address' => $t->address,
                'when' => $t->when(),
                'status' => $t->status,
                'status_label' => $t->statusLabel('agency'),
                'price' => AgencyService::money($t->price_cents),
            ])->values(),
        ]);
    }

    public function show(Request $request, HelpTask $task): Response
    {
        $area = $this->area($request);
        $this->mine($request, $task);
        $task->load(['seller', 'messages.user', 'listing']);
        $items = (array) config("marketplace.checklists.{$task->task_type}", []);
        $live = in_array($task->status, HelpTask::ACTIVE, true);

        return Inertia::render('areas/agency/help-job', [
            'area' => $area,
            'base' => $this->base($area),
            'job' => [
                'id' => $task->id,
                'type' => $task->task_type,
                'stage' => $task->stage,
                'label' => $task->label().($task->stage === 'remove' ? ' (take down)' : ''),
                'address' => $task->address,
                'when' => $task->when(),
                'status' => $task->status,
                'status_label' => $task->statusLabel('agency'),
                'price' => AgencyService::money($task->price_cents),
                'paid_by_soldly' => $task->assisted,
                'includes' => (string) config("marketplace.tasks.{$task->task_type}.includes"),
                'notes' => $task->notes,
                'seller' => $live ? ['name' => $task->seller->name, 'mobile' => $task->seller_mobile, 'email' => $task->seller->email] : null,
                'dispute' => $task->dispute_reason,
                'proof' => $task->proof,
                'done_note' => $task->done_note,
                'links' => $task->status === 'booked' && $task->listing !== null ? $this->links($task, $area) : [],
            ],
            'checklist' => array_map(fn ($item, $i) => ['label' => $item, 'done' => (bool) ($task->checklist[(string) $i] ?? false)], $items, array_keys($items)),
            'messages' => $task->messages->map(fn (HelpTaskMessage $m) => ['id' => $m->id, 'side' => $m->side, 'name' => $m->user?->name, 'body' => $m->body, 'at' => $m->created_at->setTimezone($this->tz($task))->format('g:ia D j M')])->values(),
            'can_message' => in_array($task->status, HelpTask::ACTIVE, true),
        ]);
    }

    public function accept(Request $request, HelpTask $task): RedirectResponse
    {
        $this->canAnswer($request);
        $this->bookings->accept($task, $this->agency(), $this->user($request));

        return back()->with('status', $task->refresh()->status === 'approve' ? 'Accepted. The seller confirms you, then signs the task agreement.' : 'Accepted.');
    }

    public function decline(Request $request, HelpTask $task): RedirectResponse
    {
        $this->canAnswer($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->bookings->decline($task, $this->agency(), $this->user($request), $data['reason'] ?? null);

        return back()->with('status', 'Declined. We offered it to the next agency.');
    }

    public function suggest(Request $request, HelpTask $task): RedirectResponse
    {
        $this->canAnswer($request);
        $data = $request->validate(['suggested_for' => ['required', 'date_format:Y-m-d\TH:i']]);
        $this->bookings->suggest($task, $this->agency(), $this->user($request), Carbon::parse((string) $data['suggested_for'], $this->tz($task)));

        return back()->with('status', 'Sent to the seller. They choose your time or we ask the next agency.');
    }

    public function message(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($request, $task);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->work->message($task, $this->user($request), 'agency', (string) $data['body']);

        return back();
    }

    public function checklist(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($request, $task);
        $data = $request->validate(['done' => ['array'], 'done.*' => ['integer', 'min:0', 'max:20']]);
        $this->work->checklist($task, array_values(array_map('intval', (array) ($data['done'] ?? []))));

        return back();
    }

    public function done(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($request, $task);
        $rules = ['note' => ['required', 'string', 'max:2000']];
        $rules += match ($task->task_type) {
            'host_open_home', 'host_private' => ['groups' => ['required', 'integer', 'min:0', 'max:500'], 'feedback' => ['required', 'string', 'max:2000']],
            'price_review' => ['low' => ['required', 'integer', 'min:10000'], 'high' => ['required', 'integer', 'gte:low'], 'review' => ['required', 'string', 'min:50', 'max:5000'],
                'comparables' => ['required', 'array', 'min:3', 'max:8'], 'comparables.*.address' => ['required', 'string', 'max:200'],
                'comparables.*.price' => ['required', 'integer', 'min:10000'], 'comparables.*.sold' => ['required', 'date_format:Y-m-d']],
            'signboard' => ['photo' => ['required', 'image', 'max:8192']],
            default => [],
        };
        $data = $request->validate($rules, ['comparables.min' => 'Add at least three comparable sales.', 'photo.required' => 'Add a photo of the board.']);
        $proof = $this->work->proof($task, $data, $request->file('photo'));
        $this->bookings->done($task, $this->user($request), (string) $data['note'], $proof);

        return back()->with('status', $task->assisted ? 'Marked done. The seller confirms, then it goes on your monthly '.Brand::name().' statement.' : 'Marked done. The seller confirms, then you are paid.');
    }

    public function cancel(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($request, $task);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->bookings->cancel($task, 'agency', (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Cancelled. The seller has been told and will not be charged.');
    }

    public function photo(Request $request, HelpTask $task): StreamedResponse
    {
        $this->mine($request, $task);
        $path = (string) ($task->proof['photo'] ?? '');
        abort_if($path === '', 404);

        return Storage::disk((string) config('compliance.vault.disk', 'local'))->response($path);
    }

    /**
     * Where the agent does the work on SoldSolo while the job is booked.
     *
     * @return list<array{label: string, href: string}>
     */
    private function links(HelpTask $task, string $area): array
    {
        $listing = $task->listing;
        $access = (array) config("marketplace.tasks.{$task->task_type}.access", []);
        $links = [];
        if (in_array('inspections', $access, true)) {
            $links[] = ['label' => 'Inspections and check-in', 'href' => "/{$area}/inspections"];
        }
        if (in_array('offers', $access, true) && $listing !== null) {
            $links[] = ['label' => 'Offers room', 'href' => "/{$area}/offers/{$listing->public_id}"];
        }
        if (in_array('legal', $access, true) && $listing !== null) {
            $links[] = ['label' => 'Legal and settlement', 'href' => "/{$area}/listings/{$listing->public_id}/legal"];
        }

        return $links;
    }

    /**
     * @return Builder<HelpTask>
     */
    private function jobs(Agency $agency, string $area, User $user): Builder
    {
        $query = HelpTask::query()->where('agency_id', $agency->id);
        if ($area === 'agent') {
            $query->whereIn('agent_profile_id', AgentProfile::acrossAgencies()->where('agency_id', $agency->id)->where('user_id', $user->id)->select('id'));
        }

        return $query;
    }

    private function mine(Request $request, HelpTask $task): void
    {
        $agency = $this->agency();
        abort_unless($this->jobs($agency, $this->area($request), $this->user($request))->whereKey($task->id)->exists(), 404);
    }

    private function canAnswer(Request $request): void
    {
        if ($this->area($request) === 'agent') {
            abort_unless($this->isMarketplaceAgent($this->agency(), $this->user($request)), 403);
        }
    }

    private function isMarketplaceAgent(Agency $agency, User $user): bool
    {
        return AgentProfile::acrossAgencies()->where('agency_id', $agency->id)->where('user_id', $user->id)->where('marketplace', true)->exists();
    }

    private function base(string $area): string
    {
        return $area === 'agent' ? '/agent/jobs' : '/agency/help/jobs';
    }

    private function tz(HelpTask $task): string
    {
        return (string) config("sale.timezones.{$task->state}", 'Australia/Sydney');
    }

    private function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
