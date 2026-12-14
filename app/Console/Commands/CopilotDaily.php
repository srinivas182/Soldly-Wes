<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Copilot\Copilot;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Notifications\MorningBrief;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sprint 14.5. `--brief` (7am Sydney): each agent with something on today gets the morning brief.
 * Otherwise: deletes copilot prompts and answers older than 30 days (the usage counts stay).
 */
class CopilotDaily extends Command
{
    protected $signature = 'soldly:copilot {--brief}';

    protected $description = 'Send agents their morning brief, or tidy old copilot text';

    public function handle(Copilot $copilot): int
    {
        if (! $this->option('brief')) {
            $n = CopilotRequest::query()->where('created_at', '<', now()->subDays((int) config('copilot.retention_days', 30)))->where(fn ($q) => $q->whereNotNull('prompt')->orWhereNotNull('answer'))
                ->update(['prompt' => null, 'answer' => null, 'meta' => null]);
            $this->info("Cleared {$n} copilot requests.");

            return self::SUCCESS;
        }
        $sent = 0;
        foreach (AgencyMembership::query()->whereIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value])->get() as $m) {
            $user = User::query()->find($m->user_id);
            if ($user === null || CopilotRequest::query()->where('user_id', $user->id)->where('feature', 'brief')->where('created_at', '>=', now('Australia/Sydney')->startOfDay()->utc())->exists()) {
                continue;
            }
            $agency = Agency::query()->find($m->agency_id);
            if ($agency === null || ! app(AgentTools::class)->planDefault($agency->id, 'copilot')) { // not on the plan (Sprint 38.2)
                continue;
            }
            try {
                /** @var CopilotRequest $brief */
                $brief = app(CurrentAgency::class)->actingAs($agency, fn () => $copilot->brief($user, $agency->id), $m->role);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            if (($brief->meta['top'] ?? []) === [] && ($brief->meta['appointments'] ?? []) === []) {
                continue; // nothing on today: no email
            }
            $user->notify(new MorningBrief($brief->id));
            $sent++;
        }
        $this->info("Sent {$sent} briefs.");

        return self::SUCCESS;
    }
}
