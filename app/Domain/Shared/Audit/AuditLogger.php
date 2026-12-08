<?php

namespace App\Domain\Shared\Audit;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes entries to the audit trail.
 */
class AuditLogger
{
    public function __construct(private readonly CurrentAgency $currentAgency) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(string $event, ?Model $subject = null, array $old = [], array $new = [], ?User $actor = null): AuditLog
    {
        $actor ??= $this->currentUser();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $log = new AuditLog;
        $log->event = $event;
        $log->user_id = $actor?->id;
        $log->agency_id = $this->agencyFor($subject);
        $log->old_values = $old === [] ? null : $old;
        $log->new_values = $new === [] ? null : $new;
        $log->ip_address = $request instanceof Request ? $request->ip() : null;
        $log->user_agent = $request instanceof Request ? Str::limit((string) $request->userAgent(), 500, '') : null;

        if ($subject !== null && $subject->getKey() !== null) {
            $log->auditable()->associate($subject);
        }

        $log->save();

        return $log;
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private function agencyFor(?Model $subject): ?int
    {
        if ($subject instanceof Agency) {
            return $subject->id;
        }

        $agencyId = $subject?->getAttribute('agency_id');

        if (is_int($agencyId)) {
            return $agencyId;
        }

        if (is_numeric($agencyId)) {
            return (int) $agencyId;
        }

        return $this->currentAgency->id();
    }
}
