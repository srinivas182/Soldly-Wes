<?php

namespace App\Domain\Compliance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The state compliance checklist for one listing: which rules apply (state, property type), where
 * each one is up to, and the gates where the law is clear. NSW and ACT listings can't go live
 * without the required documents; QLD and VIC contracts can't go to a buyer for signing without the
 * disclosure (enforced when signing arrives, Sprint 8.4). Only agency principals (and SoldSolo staff,
 * for private sellers) can let a listing through without an item, and they must say why.
 *
 * @phpstan-type Rule array{label: string, about: string, who: string, when: string, consequence: string, document: bool, kind: string, gate: string|null, applies: string, optional?: bool, field?: string, max_age_days?: int, agency_days?: int, link?: string, source: string, checked: string}
 */
class ComplianceChecklist
{
    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    /**
     * The rules that apply to this listing, in checklist order.
     *
     * @return array<string, Rule>
     */
    public static function rules(Listing $listing): array
    {
        /** @var array<string, Rule> $all */
        $all = array_merge((array) config('compliance.states.'.strtoupper((string) $listing->state), []), (array) config('compliance.common', []));
        $land = in_array($listing->property_type, (array) config('compliance.land_types'), true);
        $strata = in_array($listing->property_type, (array) config('compliance.strata_types'), true);

        $rules = array_filter($all, fn (array $rule) => match ($rule['applies']) {
            'built' => ! $land,
            'strata' => $strata,
            default => true,
        });
        $order = array_flip(array_keys((array) config('compliance.when')));
        uksort($rules, fn (string $a, string $b) => ($order[$rules[$a]['when']] ?? 9) <=> ($order[$rules[$b]['when']] ?? 9));

        return $rules;
    }

    /**
     * @return Rule|null
     */
    public static function rule(string $key): ?array
    {
        foreach ((array) config('compliance.states') as $rules) {
            if (isset($rules[$key])) {
                return $rules[$key];
            }
        }

        return config('compliance.common.'.$key);
    }

    /**
     * Make sure the listing has a row for every rule that applies, and drop untouched rows for rules
     * that no longer do (the state or property type changed).
     *
     * @return Collection<string, ComplianceItem>
     */
    public function sync(Listing $listing): Collection
    {
        $rules = self::rules($listing);
        $items = ComplianceItem::query()->with('document.current', 'overrider')->where('listing_id', $listing->id)->get()->keyBy('rule');

        foreach ($items as $key => $item) {
            if (! isset($rules[$key]) && $item->status === 'todo' && $item->overridden_at === null) {
                $item->delete();
                $items->forget($key);
            }
        }
        foreach (array_keys($rules) as $key) {
            if (! $items->has($key)) {
                $items->put($key, ComplianceItem::query()->firstOrCreate(['listing_id' => $listing->id, 'rule' => $key], ['agency_id' => $listing->agency_id, 'status' => 'todo']));
            }
        }

        return $items->filter(fn (ComplianceItem $i, string $key) => isset($rules[$key]))
            ->sortBy(fn (ComplianceItem $i, string $key) => array_search($key, array_keys($rules), true));
    }

    /**
     * Items standing in the way of a gate ('live' or 'signing'), with what is wrong.
     *
     * @return list<array{rule: string, label: string, problem: string}>
     */
    public function blocking(Listing $listing, string $gate): array
    {
        $rules = self::rules($listing);
        $blocking = [];
        foreach ($this->sync($listing) as $key => $item) {
            $rule = $rules[$key];
            if ($rule['gate'] !== $gate || $item->overridden_at !== null) {
                continue;
            }
            $problem = $this->problem($listing, $item, $rule);
            if ($problem !== null) {
                $blocking[] = ['rule' => $key, 'label' => $rule['label'], 'problem' => $problem];
            }
        }

        return $blocking;
    }

    /**
     * @throws ValidationException
     */
    public function assertCanGoLive(Listing $listing): void
    {
        $blocking = $this->blocking($listing, 'live');
        if ($blocking !== []) {
            throw ValidationException::withMessages(['compliance' => 'This listing can\'t go live yet. '.self::describe($blocking)]);
        }
    }

    /**
     * @param  list<array{rule: string, label: string, problem: string}>  $blocking
     */
    public static function describe(array $blocking): string
    {
        return implode(' ', array_map(fn (array $b) => "{$b['label']}: {$b['problem']}.", $blocking));
    }

    /**
     * What stops an item counting, or null when it is fine.
     *
     * @param  Rule  $rule
     */
    public function problem(Listing $listing, ComplianceItem $item, array $rule): ?string
    {
        if ($item->status === 'not_applicable') {
            return null;
        }
        if ($item->status !== 'done') {
            return $rule['document'] ? 'not uploaded' : 'not done';
        }
        if (isset($rule['field']) && blank($listing->getAttribute($rule['field']))) {
            return 'add the energy rating to the listing';
        }
        $age = $rule['max_age_days'] ?? null;
        $version = $item->document?->current;
        if ($age !== null && $version !== null) {
            $issued = $version->issued_on ?? $version->created_at;
            $advertised = $listing->listed_at ?? now();
            if ($issued !== null && $issued->copy()->startOfDay()->lt($advertised->copy()->startOfDay()->subDays($age))) {
                return 'more than 3 months old when first advertised; get a new report';
            }
        }

        return null;
    }

    /**
     * A document has been uploaded for this item: it is done.
     */
    public function attach(ComplianceItem $item, DocumentVersion $version, ?User $by): ComplianceItem
    {
        $item->forceFill(['status' => 'done', 'document_id' => $version->document_id, 'reason' => null, 'done_at' => now(), 'done_by' => $by?->id])->save();
        $this->recorded($item, $by);

        return $item;
    }

    /**
     * Ordered (waiting on the council, inspector or conveyancer), back to do, or done for items that
     * need no document.
     *
     * @throws ValidationException
     */
    public function mark(ComplianceItem $item, string $status, ?User $by, ?string $reason = null): ComplianceItem
    {
        $rule = self::rule($item->rule);
        abort_if($rule === null, 404);

        if ($status === 'not_applicable') {
            if (! ($rule['optional'] ?? false)) {
                throw ValidationException::withMessages(['status' => 'This one is needed for every sale in this state.']);
            }
            if (mb_strlen(trim((string) $reason)) < 5) {
                throw ValidationException::withMessages(['reason' => 'Say why it is not needed, for example "No pool".']);
            }
        }
        if ($status === 'done' && $rule['document']) {
            throw ValidationException::withMessages(['status' => 'Upload the document to tick this off.']);
        }
        if (! in_array($status, ['todo', 'ordered', 'done', 'not_applicable'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose a status.']);
        }

        $item->forceFill([
            'status' => $status,
            'reason' => $status === 'not_applicable' ? trim((string) $reason) : null,
            'document_id' => $status === 'todo' ? null : $item->document_id,
            'done_at' => in_array($status, ['done', 'not_applicable'], true) ? now() : null,
            'done_by' => in_array($status, ['done', 'not_applicable'], true) ? $by?->id : null,
        ])->save();
        $this->recorded($item, $by);

        return $item;
    }

    /**
     * Let a listing through without this item. Agency principals for agency listings, SoldSolo staff
     * for private sellers. Always with a reason, always audited.
     *
     * @throws ValidationException
     */
    public function override(ComplianceItem $item, User $by, string $reason): ComplianceItem
    {
        $listing = $item->listing;
        if (! $this->canOverride($listing, $by)) {
            throw ValidationException::withMessages(['override' => 'Only an agency principal can let a listing through without this.']);
        }
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['override_reason' => 'Explain why, in a sentence.']);
        }
        $item->forceFill(['overridden_at' => now(), 'overridden_by' => $by->id, 'override_reason' => trim($reason)])->save();
        $this->audit->log('compliance.overridden', $listing, [], ['rule' => $item->rule, 'reason' => trim($reason)], $by);

        return $item;
    }

    /**
     * Override every item blocking a gate at once (from the approval queue).
     *
     * @throws ValidationException
     */
    public function overrideGate(Listing $listing, string $gate, User $by, string $reason): void
    {
        DB::transaction(function () use ($listing, $gate, $by, $reason): void {
            foreach ($this->blocking($listing, $gate) as $b) {
                $item = ComplianceItem::query()->where('listing_id', $listing->id)->where('rule', $b['rule'])->firstOrFail();
                $this->override($item, $by, $reason);
            }
        });
    }

    public function canOverride(Listing $listing, User $user): bool
    {
        if ($listing->agency_id === null || $listing->seller_id !== null) {
            return $user->isPlatformStaff()
                || ($listing->agency_id !== null && $this->isPrincipal($listing->agency_id, $user));
        }

        return $this->isPrincipal($listing->agency_id, $user);
    }

    /**
     * Done and total, for progress bars and the studio.
     *
     * @return array{done: int, total: int, blocking_live: int, blocking_signing: int, href_suffix: string}
     */
    public function summary(Listing $listing): array
    {
        $items = $this->sync($listing);

        return [
            'done' => $items->filter(fn (ComplianceItem $i) => $i->satisfied())->count(),
            'total' => $items->count(),
            'blocking_live' => count($this->blocking($listing, 'live')),
            'blocking_signing' => count($this->blocking($listing, 'signing')),
            'href_suffix' => '/legal',
        ];
    }

    /**
     * The checklist as the legal page shows it.
     *
     * @return list<array<string, mixed>>
     */
    public function present(Listing $listing, ?User $viewer = null): array
    {
        $rules = self::rules($listing);
        $whos = (array) config('compliance.who');
        $whens = (array) config('compliance.when');
        $canOverride = $viewer !== null && $this->canOverride($listing, $viewer);
        $out = [];
        foreach ($this->sync($listing) as $key => $item) {
            $rule = $rules[$key];
            $out[] = [
                'id' => $item->id,
                'rule' => $key,
                'label' => $rule['label'],
                'about' => $rule['about'],
                'who' => $whos[$rule['who']] ?? $rule['who'],
                'when' => $rule['when'],
                'when_label' => $whens[$rule['when']] ?? $rule['when'],
                'consequence' => $rule['consequence'],
                'gate' => $rule['gate'],
                'document' => $rule['document'],
                'kind' => $rule['kind'],
                'optional' => (bool) ($rule['optional'] ?? false),
                'link' => $rule['link'] ?? null,
                'source' => $rule['source'],
                'checked' => $rule['checked'],
                'status' => $item->status,
                'status_label' => ComplianceItem::STATUSES[$item->status] ?? $item->status,
                'reason' => $item->reason,
                'problem' => $this->problem($listing, $item, $rule),
                'document_id' => $item->document_id,
                'document_title' => $item->document?->title,
                'overridden' => $item->overridden_at === null ? null : [
                    'by' => $item->overrider?->name,
                    'at' => $item->overridden_at->toIso8601String(),
                    'reason' => $item->override_reason,
                ],
                'can_override' => $canOverride && $rule['gate'] !== null,
            ];
        }

        return $out;
    }

    /**
     * Live agency listings in Victoria whose Section 32 is still missing 14 days after the first
     * advert, and live listings in NSW or the ACT marketed without the required documents (imported
     * from a CRM, or overridden earlier and since reopened).
     *
     * @param  Collection<int, int>|array<int, int>  $listingIds
     * @return list<array{listing: Listing, rule: string, label: string, kind: string}>
     */
    public function overdue(Collection|array $listingIds): array
    {
        $out = [];
        Listing::acrossAgencies()->whereIn('id', $listingIds)->whereIn('status', ['active', 'under_offer'])->orderBy('id')->get()
            ->each(function (Listing $listing) use (&$out): void {
                $rules = self::rules($listing);
                foreach ($this->sync($listing) as $key => $item) {
                    $rule = $rules[$key];
                    if ($item->satisfied()) {
                        continue;
                    }
                    $days = $rule['agency_days'] ?? null;
                    // VIC agencies: within 14 days of advertising a private sale, or 14 days before an auction.
                    $auction = $listing->sale_method?->value === 'auction' && $listing->auction_at !== null;
                    $late = $days !== null && ($auction
                        ? $listing->auction_at->lte(Carbon::now()->addDays($days))
                        : $listing->listed_at !== null && $listing->listed_at->lte(Carbon::now()->subDays($days)));
                    if ($late && $listing->agency_id !== null && $listing->seller_id === null) {
                        $out[] = ['listing' => $listing, 'rule' => $key, 'label' => $rule['label'], 'kind' => 'late'];
                    } elseif ($rule['gate'] === 'live') {
                        $out[] = ['listing' => $listing, 'rule' => $key, 'label' => $rule['label'], 'kind' => 'marketed'];
                    }
                }
            });

        return $out;
    }

    private function recorded(ComplianceItem $item, ?User $by): void
    {
        $this->audit->log('compliance.'.$item->status, $item->listing, [], ['rule' => $item->rule, 'reason' => $item->reason], $by);
        if (in_array($item->status, ['done', 'not_applicable'], true)) {
            $this->outbox->record('compliance_item', $item->id, 'compliance.item_done', ['listing_id' => $item->listing_id, 'rule' => $item->rule, 'status' => $item->status], $item->listing->agency_id);
        }
    }

    private function isPrincipal(int $agencyId, User $user): bool
    {
        return AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)->where('role', AgencyRole::Principal->value)->exists();
    }
}
