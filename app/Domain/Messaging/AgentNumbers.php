<?php

namespace App\Domain\Messaging;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Inbox\Models\Message;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * An agent's own Australian mobile number for two-way texts (Sprint 33.6). Texts they send go
 * from it; texts to it land in the inbox. Usage counts against the agency's text allowance like any
 * other text. A principal asks for the number and gives it back.
 */
class AgentNumbers
{
    public function __construct(private readonly TwilioClient $twilio, private readonly AuditLogger $audit) {}

    public function available(): bool
    {
        return $this->twilio->configured() && (string) config('messaging.voice.bundle_sid') !== '';
    }

    public function canManage(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /** @return object{id: int, number: string, sid: string}|null */
    public function for(int $agencyId, int $userId): ?object
    {
        /** @var object{id: int, number: string, sid: string}|null */
        return DB::table('agent_numbers')->where('agency_id', $agencyId)->where('user_id', $userId)->where('status', 'active')->first(['id', 'number', 'sid']);
    }

    public function give(Agency $agency, User $agent, User $by): string
    {
        abort_unless($this->canManage($by, $agency->id), 403);
        abort_if($agent->roleIn($agency->id) === null, 404);
        if (($existing = $this->for($agency->id, $agent->id)) !== null) {
            return $existing->number;
        }
        if (! app(AgentTools::class)->enabled($agency->id, $agent->id, 'number')) {
            throw ValidationException::withMessages(['number' => 'Own text numbers are switched off for '.$agent->name.'.']);
        }
        if (! $this->available()) {
            throw ValidationException::withMessages(['number' => ('Own numbers need '.Brand::name().'’s Australian number registration first. We’ll switch this on when it’s approved.')]);
        }
        try {
            $bought = $this->twilio->buySmsNumber(url('/webhooks/twilio/messages'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['number' => $e->getMessage()]);
        }
        DB::table('agent_numbers')->insert(['agency_id' => $agency->id, 'user_id' => $agent->id, 'number' => $bought['number'], 'sid' => $bought['sid'], 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->log('agent_number.added', $agency, [], ['user' => $agent->id, 'number' => $bought['number']], $by);

        return $bought['number'];
    }

    public function release(Agency $agency, User $agent, User $by): void
    {
        abort_unless($this->canManage($by, $agency->id), 403);
        $row = $this->for($agency->id, $agent->id);
        if ($row === null) {
            return;
        }
        try {
            $this->twilio->releaseNumber($row->sid);
        } catch (\Throwable $e) {
            report($e);
        }
        DB::table('agent_numbers')->where('id', $row->id)->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);
        $this->audit->log('agent_number.released', $agency, [], ['user' => $agent->id, 'number' => $row->number], $by);
    }

    /** The number a text goes from: the sending agent's own, else SoldSolo's. */
    public function from(Message $message): string
    {
        $agencyId = $message->conversation?->agency_id;
        if ($agencyId !== null && $message->sender_kind === 'user' && $message->sender_user_id !== null && ($row = $this->for((int) $agencyId, (int) $message->sender_user_id)) !== null
            && app(AgentTools::class)->enabled((int) $agencyId, (int) $message->sender_user_id, 'number')) {
            return $row->number;
        }

        return (string) config('messaging.twilio.sms_from');
    }

    /** @return object{agency_id: int, user_id: int}|null whose number this is */
    public function owner(string $number): ?object
    {
        /** @var object{agency_id: int, user_id: int}|null */
        return DB::table('agent_numbers')->where('number', $number)->where('status', 'active')->first(['agency_id', 'user_id']);
    }
}
