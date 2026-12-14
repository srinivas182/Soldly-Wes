<?php

namespace App\Domain\Agency\Services;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * An agent's services and fees (Sprint 35.6). Shown on their main-site profile only to sellers who
 * confirm a code sent to their mobile; each unlock is a verified seller lead for the agent. Market
 * leaders either hide fees entirely (agent profiles on realestate.com.au, Domain, Mantis, Rex,
 * VaultRE) or sell phone-verified leads to many agents at once (OpenAgent, Local Agent Finder):
 * here the seller picks the agent, and only that agent gets their details.
 */
class AgentServices
{
    public const MAX = 6;

    /** How long a seller can come back without a new code. */
    public const UNLOCK_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array{name: string, price: string, includes: list<string>}> */
    public function lines(AgentProfile $profile): array
    {
        return array_values(array_filter($profile->services ?? [], fn (array $l) => trim($l['name']) !== ''));
    }

    /** @param  list<array{name: string, price: string, includes?: list<string>|string|null}>  $lines */
    public function save(AgentProfile $profile, array $lines, ?string $note, User $by): void
    {
        $clean = [];
        foreach (array_slice($lines, 0, self::MAX) as $line) {
            $raw = $line['includes'] ?? null;
            $includes = is_array($raw) ? $raw : (preg_split('/\r?\n/', $raw ?? '') ?: []);
            $kept = [];
            foreach ($includes as $item) {
                $item = mb_substr(trim($item), 0, 120);
                if ($item !== '' && count($kept) < 10) {
                    $kept[] = $item;
                }
            }
            $clean[] = ['name' => trim($line['name']), 'price' => trim($line['price']), 'includes' => $kept];
        }
        $old = ['services' => $profile->services, 'note' => $profile->services_note];
        $profile->forceFill(['services' => $clean === [] ? null : $clean, 'services_note' => $note !== null && trim($note) !== '' ? trim($note) : null, 'services_updated_at' => now()])->save();
        $this->audit->log('agent.services_saved', $profile, $old, ['services' => $clean, 'note' => $profile->services_note], $by);
    }

    public function unlocked(Request $request, AgentProfile $profile): bool
    {
        $until = $request->session()->get('agent_services.'.$profile->id);

        return is_int($until) && $until > now()->timestamp;
    }

    public function unlock(Request $request, AgentProfile $profile): void
    {
        $request->session()->put('agent_services.'.$profile->id, now()->addDays(self::UNLOCK_DAYS)->timestamp);
    }
}
