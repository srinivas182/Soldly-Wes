<?php

namespace App\Domain\AgentTools;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which agent tools are on, for whom (Sprint 33.9). All are on by default. HQ sets the default for
 * each agency plan; the principal switches a tool for everyone or for one agent; HQ can switch an
 * agency or an agent off entirely, with a reason. Most specific wins: agent, then agency, then plan.
 */
class AgentTools
{
    public const TOOLS = [
        'website' => 'Own website',
        'booking' => 'Booking calls and appraisals',
        'contacts' => 'Contacts and who to call',
        'plans' => 'Follow-up plans',
        'newsletters' => 'Newsletters and market updates',
        'mailbox' => 'Own mailbox',
        'number' => 'Own text number',
        'goals' => 'Goals and scorecard',
        'briefs' => 'AI lead briefs',
        'ads' => 'Paid ads',
    ];

    /**
     * Agency features HQ switches per plan only (Sprint 38.2). The principal can't switch these;
     * they follow the plan.
     */
    public const PLAN_FEATURES = [
        'copilot' => 'Ask {brand} (AI assistant)', // {brand} filled in where shown
        'crm' => 'CRM sync',
        'projects' => 'Project stock',
        'api' => 'API and webhooks',
    ];

    /** Words that name each tool on a plan's price card, lower case. */
    private const CARD_WORDS = [
        'ads' => ['paid ads'],
        'newsletters' => ['newsletter'],
        'plans' => ['follow-up plans'],
        'goals' => ['goals', 'scorecard'],
        'briefs' => ['lead briefs'],
        'mailbox' => ['mailbox'],
        'number' => ['text number'],
        'booking' => ['booking calls'],
    ];

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    /**
     * A plan's price-card lines without the tools HQ switched off for that plan (Admin → Agent tools),
     * so /pricing never promises a tool the plan leaves out.
     *
     * @param  array<int, mixed>  $features
     * @return list<string>
     */
    public static function cardFeatures(string $slug, array $features): array
    {
        /** @var array<string, list<string>> $off */
        $off = (array) app(Settings::class)->get('agent_tools.off_by_plan', []);
        $words = [];
        foreach ((array) ($off[$slug] ?? []) as $tool) {
            array_push($words, ...(self::CARD_WORDS[$tool] ?? []));
        }

        return array_values(array_filter(array_map('strval', $features), function (string $line) use ($words): bool {
            foreach ($words as $word) {
                if (str_contains(mb_strtolower($line), $word)) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function enabled(int $agencyId, ?int $userId, string $tool): bool
    {
        if ($this->suspended($agencyId, $userId) !== null) {
            return false;
        }
        // What the plan leaves out stays out: the agency can switch a tool off, never past its plan (Sprint 38.2).
        // Each agent's tools follow their own plan, and pause while an agent who pays for themselves hasn't (Sprint 51.5).
        if (! $this->planDefaultFor($agencyId, $userId, $tool) || app(AgentSeats::class)->unpaid($agencyId, $userId)) {
            return false;
        }
        $rows = DB::table('agent_tool_settings')->where('agency_id', $agencyId)->where('tool', $tool)
            ->where(fn ($q) => $q->whereNull('user_id')->when($userId !== null, fn ($q) => $q->orWhere('user_id', $userId)))->pluck('enabled', 'user_id');
        if ($userId !== null && $rows->has($userId)) {
            return (bool) $rows[$userId];
        }
        if ($rows->has('')) {
            return (bool) $rows[''];
        }

        return true;
    }

    /** Stops the request when the agency's plan leaves this feature out ("plan.feature" middleware, Sprint 38.2). */
    public function ensurePlanFeature(int $agencyId, string $feature): void
    {
        if (! $this->planDefault($agencyId, $feature)) {
            abort(403, Brand::text(self::PLAN_FEATURES[$feature] ?? 'This feature').' is not on your plan. Change plan in Billing to use it.');
        }
    }

    /** @return array<string, bool> */
    public function forUser(int $agencyId, ?int $userId): array
    {
        $out = [];
        foreach (array_keys(self::TOOLS) as $tool) {
            $out[$tool] = $this->enabled($agencyId, $userId, $tool);
        }

        return $out;
    }

    /** Stops the request when the tool is off (used by the "tool" route middleware). */
    public function ensure(int $agencyId, ?int $userId, string $tool): void
    {
        if (! $this->enabled($agencyId, $userId, $tool)) {
            $why = $this->suspended($agencyId, $userId);
            if ($why === null && app(AgentSeats::class)->unpaid($agencyId, $userId)) {
                abort(403, 'Your plan is paused until you add your card in My plan.');
            }
            abort(403, $why !== null ? ('Switched off by '.Brand::name().': ').$why : (self::TOOLS[$tool] ?? 'This tool').' is switched off for you by your agency.');
        }
    }

    /** A principal switches a tool for everyone (no agent) or one agent; null removes the agent's own setting. */
    public function set(Agency $agency, ?User $agent, string $tool, ?bool $enabled, User $by): void
    {
        abort_unless(array_key_exists($tool, self::TOOLS), 404);
        $key = ['agency_id' => $agency->id, 'user_id' => $agent?->id, 'tool' => $tool];
        if ($enabled === null) {
            DB::table('agent_tool_settings')->where($key)->delete();
        } else {
            DB::table('agent_tool_settings')->updateOrInsert($key, ['enabled' => $enabled, 'updated_at' => now(), 'created_at' => now()]);
        }
        $this->audit->log('agent_tools.set', $agency, [], ['tool' => $tool, 'agent' => $agent?->id, 'enabled' => $enabled], $by);
    }

    /** The default for one agent's plan (Sprint 51.5): their own plan when they have one, else the agency's. */
    public function planDefaultFor(int $agencyId, ?int $userId, string $tool): bool
    {
        $slug = (string) app(AgentSeats::class)->planFor($agencyId, $userId)?->slug;
        /** @var array<string, list<string>> $off */
        $off = (array) $this->settings->get('agent_tools.off_by_plan', []);

        return ! in_array($tool, (array) ($off[$slug !== '' ? $slug : 'none'] ?? []), true);
    }

    /** The plan's default (HQ): on unless HQ switched it off for this plan. */
    public function planDefault(int $agencyId, string $tool): bool
    {
        $slug = Cache::remember("agency-plan-slug:{$agencyId}", 60, function () use ($agencyId): string {
            $plan = Agency::query()->find($agencyId)?->subscription()->with('plan')->first()?->plan;

            return $plan !== null ? (string) $plan->slug : '';
        });
        /** @var array<string, list<string>> $off */
        $off = (array) $this->settings->get('agent_tools.off_by_plan', []);

        return ! in_array($tool, (array) ($off[$slug !== '' ? $slug : 'none'] ?? []), true);
    }

    /** Why HQ switched this agency or agent off, or null. */
    public function suspended(int $agencyId, ?int $userId): ?string
    {
        $reason = DB::table('tool_suspensions')->where('agency_id', $agencyId)->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('user_id')->when($userId !== null, fn ($q) => $q->orWhere('user_id', $userId)))->value('reason');

        return is_string($reason) ? $reason : null;
    }

    /** @return object{ad_budget_per_agent_cents: int|null, texts_per_agent: int|null, spend_without_approval: list<int>, newsletter_approval: bool, sending_paused_at: string|null, sending_paused_reason: string|null} */
    public function controls(int $agencyId): object
    {
        $row = DB::table('agency_controls')->where('agency_id', $agencyId)->first();

        return (object) [
            'ad_budget_per_agent_cents' => $row?->ad_budget_per_agent_cents !== null ? (int) $row->ad_budget_per_agent_cents : null,
            'texts_per_agent' => $row?->texts_per_agent !== null ? (int) $row->texts_per_agent : null,
            'spend_without_approval' => array_values(array_map('intval', (array) json_decode((string) ($row->spend_without_approval ?? '[]'), true))),
            'newsletter_approval' => (bool) ($row->newsletter_approval ?? false),
            'sending_paused_at' => $row?->sending_paused_at !== null ? (string) $row->sending_paused_at : null,
            'sending_paused_reason' => $row?->sending_paused_reason !== null ? (string) $row->sending_paused_reason : null,
        ];
    }

    /** @param  array<string, mixed>  $values */
    public function saveControls(Agency $agency, array $values, User $by): void
    {
        DB::table('agency_controls')->updateOrInsert(['agency_id' => $agency->id], [...$values, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit->log('agency_controls.saved', $agency, [], array_diff_key($values, ['spend_without_approval' => 1]), $by);
    }

    /** Texts an agent may still send this month, under the agency's limit. */
    public function ensureTextAllowed(int $agencyId, int $userId): void
    {
        $limit = $this->controls($agencyId)->texts_per_agent;
        if ($limit === null) {
            return;
        }
        $sent = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')->where('conversations.agency_id', $agencyId)
            ->where('messages.sender_user_id', $userId)->where('messages.direction', 'out')->where('messages.channel', 'sms')
            ->where('messages.created_at', '>=', now('Australia/Sydney')->startOfMonth()->utc())->count();
        if ($sent >= $limit) {
            throw ValidationException::withMessages(['body' => "You’ve sent your {$limit} texts for this month. Ask your principal to raise the limit, or reply by email."]);
        }
    }

    /** Whether email marketing from this agency is paused by HQ. */
    public function sendingPaused(int $agencyId): ?string
    {
        $c = $this->controls($agencyId);

        return $c->sending_paused_at !== null ? ($c->sending_paused_reason ?? ('Paused by '.Brand::name().'.')) : null;
    }

    public function isManager(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }
}
