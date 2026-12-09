<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketplace\HelpBookings;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Get Help jobs for the agency (Sprint 10.2): requests to accept or decline before their time runs
 * out, booked jobs, and marking a job done.
 */
class HelpJobsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly HelpBookings $bookings) {}

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $area = (string) ($request->route('area') ?? 'agency');
        $requests = HelpTaskOffer::query()->where('agency_id', $agency->id)->where('response', 'waiting')->whereNotNull('offered_at')
            ->with('task')->orderBy('expires_at')->get()->filter(fn (HelpTaskOffer $o) => $o->task->status === 'offered');
        $jobs = HelpTask::query()->where('agency_id', $agency->id)->latest('id')->limit(50)->get();

        return Inertia::render('areas/agency/help-jobs', [
            'area' => $area,
            'requests' => $requests->map(fn (HelpTaskOffer $o) => [
                'id' => $o->task->id,
                'label' => $o->task->label(),
                'suburb' => $o->task->listing?->suburb_name ?? $o->task->estimate?->suburb?->name,
                'when' => $o->task->when(),
                'price' => $o->task->assisted ? AgencyService::money($o->price_cents).' (Assisted: Soldly pays you)' : AgencyService::money($o->price_cents),
                'urgent' => $o->task->urgent,
                'notes' => $o->task->notes,
                'answer_by' => $o->expires_at?->setTimezone('Australia/Sydney')->format('g:ia D j M'),
            ])->values(),
            'jobs' => $jobs->map(fn (HelpTask $t) => [
                'id' => $t->id,
                'label' => $t->label(),
                'address' => $t->address,
                'when' => $t->when(),
                'status' => $t->status,
                'status_label' => $t->statusLabel(),
                'price' => AgencyService::money($t->price_cents),
                'seller' => in_array($t->status, HelpTask::ACTIVE, true) ? ['name' => $t->seller->name, 'mobile' => $t->seller_mobile, 'email' => $t->seller->email] : null,
            ])->values(),
        ]);
    }

    public function accept(Request $request, HelpTask $task): RedirectResponse
    {
        $this->bookings->accept($task, $this->agency(), $this->user($request));

        return back()->with('status', 'Accepted. The seller signs a short task agreement, then the job is booked.');
    }

    public function decline(Request $request, HelpTask $task): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->bookings->decline($task, $this->agency(), $this->user($request), $data['reason'] ?? null);

        return back()->with('status', 'Declined. We offered it to the next agency.');
    }

    public function done(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($task);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->bookings->done($task, $this->user($request), (string) $data['note']);

        return back()->with('status', 'Marked done. The seller confirms, then you are paid.');
    }

    public function cancel(Request $request, HelpTask $task): RedirectResponse
    {
        $this->mine($task);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->bookings->cancel($task, 'agency', (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Cancelled. The seller has been told and will not be charged.');
    }

    private function mine(HelpTask $task): void
    {
        abort_unless($task->agency_id === $this->agency()->id, 404);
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
