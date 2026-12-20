<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use Carbon\CarbonInterface;

/**
 * The next step for each pipeline stage (Sprint 50.6): what to do and how many days after reaching the stage.
 * Soldly's defaults below; an agency can change the wording and timing for its team. Used when a prospect moves
 * stage (unless the agent wrote their own step) and offered in the side panel as "Suggested".
 */
final class NextSteps
{
    /** @var array<string, array{text: string, days: int}> */
    public const DEFAULTS = [
        'new' => ['text' => 'Call to book an appraisal', 'days' => 0],
        'appraisal_booked' => ['text' => 'Prepare comparable sales for the appraisal', 'days' => 1],
        'appraised' => ['text' => 'Create and send the proposal', 'days' => 2],
        'proposal_sent' => ['text' => 'Follow up the proposal', 'days' => 3],
        'authority_signed' => ['text' => 'Finish the listing and book photos', 'days' => 1],
        'listed' => ['text' => 'Send the first vendor report', 'days' => 7],
        'under_offer' => ['text' => 'Chase the contract and conditions', 'days' => 2],
        'sold' => ['text' => 'Keep the settlement on track', 'days' => 7],
    ];

    /** @return array<string, array{text: string, days: int}> */
    public function for(?Agency $agency): array
    {
        $own = is_array($agency?->pipeline_next_steps) ? $agency->pipeline_next_steps : [];
        $steps = self::DEFAULTS;
        foreach ($own as $stage => $step) {
            if (isset($steps[$stage]) && is_array($step) && is_string($step['text'] ?? null) && trim($step['text']) !== '') {
                $steps[$stage] = ['text' => mb_substr(trim($step['text']), 0, 190), 'days' => max(0, min(60, (int) ($step['days'] ?? $steps[$stage]['days'])))];
            }
        }

        return $steps;
    }

    /**
     * The suggested step for a prospect's current stage: same day for a new lead (within two hours), otherwise
     * 9am on the day it falls due, Sydney time.
     *
     * @return array{text: string, at: CarbonInterface}|null
     */
    public function suggest(PipelineDeal $deal, ?Agency $agency = null): ?array
    {
        $step = $this->for($agency ?? $deal->agency)[$deal->stage] ?? null;
        if ($step === null) {
            return null;
        }
        $at = $step['days'] === 0 ? now()->addHours(2) : now('Australia/Sydney')->addDays($step['days'])->setTime(9, 0)->utc();

        return ['text' => $step['text'], 'at' => $at];
    }

    /** Whether the step is one Soldly or the agency set, not the agent's own words. */
    public function isDefault(?string $text, ?Agency $agency): bool
    {
        if ($text === null || $text === '') {
            return true;
        }

        return in_array($text, array_column($this->for($agency), 'text'), true) || in_array($text, array_column(self::DEFAULTS, 'text'), true);
    }
}
