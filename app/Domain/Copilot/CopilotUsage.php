<?php

namespace App\Domain\Copilot;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\Credits\AiCredits;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The copilot's use of Soldly AI credits. Until Sprint 39.1 each agent had their own monthly
 * allowance and the agency bought copilot top-ups; now the copilot spends from the agency's one AI
 * credits balance (AiCredits): one request, one credit. The morning brief and database searches
 * stay free.
 */
class CopilotUsage
{
    public function __construct(private readonly AiCredits $credits) {}

    public static function period(): string
    {
        return AiCredits::period();
    }

    /** Credits the agency's plan includes this month. */
    public function allowance(int $agencyId): int
    {
        return $this->credits->included($agencyId);
    }

    /** Copilot requests this person made this month. */
    public function used(int $agencyId, int $userId): int
    {
        return (int) DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('source', 'copilot')
            ->where('user_id', $userId)->where('period', self::period())->sum('credits');
    }

    /** Bought credits left. */
    public function topupLeft(int $agencyId): int
    {
        return $this->credits->bought($agencyId);
    }

    /** @return array{allowance: int, used: int, left: int, topup_left: int, mine: int} */
    public function summary(int $agencyId, int $userId): array
    {
        $s = $this->credits->summary($agencyId);

        return ['allowance' => $s['included'], 'used' => $s['used'], 'left' => $s['left'], 'topup_left' => $s['bought'], 'mine' => $this->used($agencyId, $userId)];
    }

    /** @throws ValidationException when the agency has no AI credits left */
    public function ensure(int $agencyId, User $user, string $feature): void
    {
        if (in_array($feature, ['brief', 'search'], true)) {
            return;
        }
        $this->credits->ensure($agencyId, 'The copilot', 'copilot');
    }

    /** Takes the credit for a request that was answered. */
    public function spend(int $agencyId, int $userId, int $requestId): void
    {
        $this->credits->spend($agencyId, 'copilot', $userId, 'copilot:'.$requestId);
    }

    public function topUp(Agency $agency, User $by): int
    {
        return $this->credits->topUp($agency, $by);
    }

    /** @return array{0: Carbon} */
    public function bounds(): array
    {
        return [now('Australia/Sydney')->startOfMonth()->utc()];
    }
}
