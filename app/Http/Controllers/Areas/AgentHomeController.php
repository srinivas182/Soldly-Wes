<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\MyDay;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Dashboard\ActionDashboard;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agent back office home ("My day", mockup 04): the action dashboard limited to the agent's own
 * listings and conversations (Sprint 6), plus tasks, today's timeline with the agent's calendar,
 * pipeline, listings and earnings (Sprint 14.4).
 */
class AgentHomeController extends Controller
{
    public function __invoke(Request $request, ActionDashboard $dashboard): Response
    {
        $user = $this->authUser($request);

        $enquiries = Enquiry::query()
            ->with('listing')
            ->where('status', EnquiryStatus::New->value)
            ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereNull('assigned_to'))
            ->latest('received_at')
            ->limit(5)
            ->get()
            ->map(fn (Enquiry $enquiry) => [
                'id' => $enquiry->id,
                'name' => $enquiry->name,
                'source' => $enquiry->source->label(),
                'message' => $enquiry->message,
                'listing' => $enquiry->listing?->displayAddress(),
                'receivedAt' => $enquiry->received_at->toIso8601String(),
            ]);

        // The agent's own: listings they lead and inspections they host (Sprint 24.1; it showed the whole agency's).
        $listingIds = $dashboard->listingIds($user, 'agent');

        $inspections = Inspection::query()
            ->with('listing')
            ->where(fn ($q) => $q->whereIn('listing_id', $listingIds)->orWhere('host_user_id', $user->id))
            ->upcoming()
            ->limit(5)
            ->get()
            ->map(fn (Inspection $inspection) => [
                'id' => $inspection->id,
                'startsAt' => $inspection->starts_at->toIso8601String(),
                'endsAt' => $inspection->ends_at->toIso8601String(),
                'listing' => $inspection->listing?->displayAddress(),
                'type' => $inspection->type->value,
                'tz' => InspectionTimes::zone($inspection->listing),
            ]);

        return Inertia::render('areas/agent/home', [
            'actions' => $dashboard->actions($user, 'agent'),
            'waiting' => $dashboard->waiting($user, 'agent'),
            'today' => $dashboard->today($user, 'agent'),
            'week' => $dashboard->week($dashboard->listingIds($user, 'agent')),
            'enquiries' => $enquiries,
            'inspections' => $inspections,
            'availability' => $this->availability($user),
            'copilotVoice' => app(Transcriber::class)->available(),
            'myDay' => ($agencyId = app(CurrentAgency::class)->id()) !== null ? app(MyDay::class)->for($user, (int) $agencyId) : null,
            'network' => $agencyId !== null && ($m = app(NetworkMembers::class)->memberFor($user, (int) $agencyId)) !== null ? ['status' => $m->status, 'label' => $m->statusLabel(), 'name' => $m->agency->name] : null, // Sprint 18.1
        ]);
    }

    /**
     * Whether the agent is taking leads, and who could cover them (Sprint 11.1).
     *
     * @return array{working: bool, away_until: string|null, cover_user_id: int|null, team: list<array{id: int, name: string}>}|null
     */
    private function availability(User $user): ?array
    {
        $agencyId = app(CurrentAgency::class)->id();
        if ($agencyId === null) {
            return null;
        }
        $setting = AgentSetting::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->first();
        $team = Agency::query()->find($agencyId)?->members()->where('users.id', '!=', $user->id)->orderBy('name')->get(['users.id', 'users.name']) ?? collect();

        return [
            'working' => $setting === null || $setting->available(),
            'away_until' => $setting?->away_until?->toDateString(),
            'cover_user_id' => $setting?->cover_user_id,
            'team' => array_values($team->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all()),
        ];
    }
}
