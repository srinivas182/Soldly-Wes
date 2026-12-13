<?php

namespace App\Domain\AgentTools;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Mailbox\Mailboxes;
use App\Domain\Messaging\AgentNumbers;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * When an agent leaves (Sprint 33.9): everything stays with the agency. Their contacts, open
 * deals, conversations, listings, follow-up plans and future bookings move to the agent the
 * principal chooses; their website is unpublished and its own domain released, so they can point
 * it elsewhere; their mailbox is disconnected, their number given back and their ads paused.
 */
class AgentLeaving
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, int> what moved */
    public function handOver(Agency $agency, User $leaving, User $to, User $by): array
    {
        abort_unless(in_array($by->roleIn($agency->id), [AgencyRole::Principal, AgencyRole::Admin], true), 403);
        if ($leaving->id === $to->id || $to->roleIn($agency->id) === null || $leaving->roleIn($agency->id) === null) {
            throw ValidationException::withMessages(['to' => 'Choose someone else in the team to take over.']);
        }
        if ($leaving->roleIn($agency->id) === AgencyRole::Principal && DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->where('role', AgencyRole::Principal->value)->count() < 2) {
            throw ValidationException::withMessages(['to' => 'The agency needs another principal before this one leaves.']);
        }
        $moved = DB::transaction(function () use ($agency, $leaving, $to): array {
            $where = fn (string $table, string $column) => DB::table($table)->where('agency_id', $agency->id)->where($column, $leaving->id);

            return [
                'contacts' => $where('contacts', 'agent_id')->update(['agent_id' => $to->id, 'private' => false, 'updated_at' => now()]),
                'deals' => $where('pipeline_deals', 'agent_id')->whereNotIn('stage', ['lost', 'settled'])->update(['agent_id' => $to->id, 'updated_at' => now()]),
                'conversations' => $where('conversations', 'assigned_to')->update(['assigned_to' => $to->id, 'updated_at' => now()]),
                'listings' => $where('listings', 'lead_agent_id')->whereNull('deleted_at')->update(['lead_agent_id' => $to->id, 'updated_at' => now()]),
                'plans' => $where('follow_up_plans', 'user_id')->update(['user_id' => $to->id, 'updated_at' => now()]),
                'people_on_plans' => $where('plan_enrolments', 'agent_id')->where('status', 'active')->update(['agent_id' => $to->id, 'updated_at' => now()]),
                'bookings' => $where('bookings', 'user_id')->where('status', 'booked')->where('starts_at', '>', now())->update(['user_id' => $to->id, 'updated_at' => now()]),
                'tasks' => $where('tasks', 'user_id')->whereNull('done_at')->update(['user_id' => $to->id, 'updated_at' => now()]),
            ];
        });
        // Their website stays with the agency, unpublished; their own domain is let go.
        AgentSite::query()->where('agency_id', $agency->id)->where('user_id', $leaving->id)->update(['published' => false, 'domain' => null, 'pending_domain' => null, 'updated_at' => now()]);
        if (($mailbox = app(Mailboxes::class)->forUser($agency->id, $leaving->id)) !== null) {
            app(Mailboxes::class)->disconnect($mailbox, $by);
        }
        app(AgentNumbers::class)->release($agency, $leaving, $by);
        foreach (AdCampaign::query()->where('agency_id', $agency->id)->where('user_id', $leaving->id)->whereIn('status', ['live', 'waiting', 'draft'])->get() as $ad) {
            $ad->status === 'live' ? app(Ads::class)->setRunning($ad, false) : $ad->forceFill(['status' => 'ended'])->save();
            $ad->forceFill(['user_id' => $to->id])->save();
        }
        DB::table('contact_export_requests')->where('agency_id', $agency->id)->where('user_id', $leaving->id)->where('status', 'waiting')->update(['status' => 'refused', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        DB::table('agency_user')->where('agency_id', $agency->id)->where('user_id', $leaving->id)->update(['status' => MembershipStatus::Removed->value, 'updated_at' => now()]);
        $this->audit->log('agent.left', $agency, [], ['agent' => $leaving->id, 'to' => $to->id, ...$moved], $by);

        return $moved;
    }

    /** An agent asks to take a copy of the contacts they marked private; the principal decides. */
    public function requestExport(Agency $agency, User $agent): void
    {
        if (DB::table('contact_export_requests')->where('agency_id', $agency->id)->where('user_id', $agent->id)->whereIn('status', ['waiting', 'approved'])->exists()) {
            return;
        }
        DB::table('contact_export_requests')->insert(['agency_id' => $agency->id, 'user_id' => $agent->id, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function decideExport(Agency $agency, int $requestId, bool $approve, User $by): void
    {
        abort_unless(in_array($by->roleIn($agency->id), [AgencyRole::Principal, AgencyRole::Admin], true), 403);
        $updated = DB::table('contact_export_requests')->where('agency_id', $agency->id)->where('id', $requestId)->where('status', 'waiting')
            ->update(['status' => $approve ? 'approved' : 'refused', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        abort_if($updated === 0, 404);
        $this->audit->log('contacts.export_'.($approve ? 'approved' : 'refused'), $agency, [], ['request' => $requestId], $by);
    }

    /** The approved one-time CSV of the agent's private contacts. */
    public function export(Agency $agency, User $agent): string
    {
        $request = DB::table('contact_export_requests')->where('agency_id', $agency->id)->where('user_id', $agent->id)->where('status', 'approved')->first(['id']);
        abort_if($request === null, 403, 'Ask your principal to approve the export first.');
        $rows = DB::table('contacts')->where('agency_id', $agency->id)->where('agent_id', $agent->id)->where('private', true)->whereNull('deleted_at')->whereNull('merged_into_id')
            ->orderBy('name')->get(['name', 'email', 'mobile', 'phone', 'address', 'kind']);
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            abort(500);
        }
        fputcsv($out, ['Name', 'Email', 'Mobile', 'Phone', 'Address', 'Kind'], escape: '');
        foreach ($rows as $r) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 && preg_match('/^\+?[\d ]+$/', (string) $v) !== 1 ? "'".$v : (string) $v, [$r->name, $r->email, $r->mobile, $r->phone, $r->address, $r->kind]), escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        DB::table('contact_export_requests')->where('id', $request->id)->update(['status' => 'used', 'updated_at' => now()]);
        $this->audit->log('contacts.exported', $agency, [], ['agent' => $agent->id, 'rows' => $rows->count()], $agent);

        return $csv;
    }
}
