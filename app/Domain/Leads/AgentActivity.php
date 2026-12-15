<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Offer\Models\Offer;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * What each agent brings in (Sprint 47.2): opens run, private inspections held, people they signed
 * in, enquiries, how many were answered, and offers on their listings. Built from the agent kept on
 * every attendee and enquiry, so the agency can see who is active.
 */
class AgentActivity
{
    /**
     * @return list<array{id: int, name: string, opens: int, privates: int, signed_in: int, enquiries: int, answered: int, offers: int, avg_score: int|null}>
     */
    public function for(Agency $agency, Carbon $from, Carbon $to): array
    {
        $rows = [];
        foreach ($agency->members()->orderBy('name')->get() as $agent) {
            /** @var User $agent */
            $hosted = Inspection::query()->whereHas('listing', fn ($q) => $q->where('agency_id', $agency->id))->where('host_user_id', $agent->id)
                ->whereNull('cancelled_at')->whereBetween('starts_at', [$from, $to])->where('ends_at', '<', now());
            $enquiries = Enquiry::query()->where('agency_id', $agency->id)->where('assigned_to', $agent->id)->whereBetween('received_at', [$from, $to]);
            $rows[] = [
                'id' => $agent->id,
                'name' => $agent->name,
                'opens' => (clone $hosted)->where('type', InspectionType::OpenHome->value)->count(),
                'privates' => (clone $hosted)->where('type', InspectionType::Private->value)->whereHas('attendances')->count(),
                'signed_in' => InspectionAttendance::query()->where('registered_by', $agent->id)->whereBetween('checked_in_at', [$from, $to])
                    ->whereHas('listing', fn ($q) => $q->where('agency_id', $agency->id))->count(),
                'enquiries' => (clone $enquiries)->count(),
                'answered' => (clone $enquiries)->whereNotNull('first_replied_at')->count(),
                // The average likelihood score of their buyers (Sprint 47.3).
                'avg_score' => ($avg = (clone $enquiries)->whereNotNull('score')->avg('score')) !== null ? (int) round((float) $avg) : null,
                'offers' => Offer::query()->visible()->whereBetween('created_at', [$from, $to])
                    ->whereHas('listing', fn ($q) => $q->where('agency_id', $agency->id)->where('lead_agent_id', $agent->id))->count(),
            ];
        }

        return $rows;
    }
}
