<?php

namespace App\Domain\Compliance\Contracts;

use App\Domain\Billing\Models\Order;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The contract of sale bundle (Sprint 17.1). A seller buys it at checkout; SoldSolo's partner
 * conveyancing firm gets a private link, uploads the state's documents into the seller's vault
 * (each one ticks its checklist item), and the bundle is ready when they are all in. A listing the
 * reviewer approved while waiting for it then goes live by itself.
 */
class ContractBundles
{
    public const SLUG = 'contract';

    public function __construct(private readonly Settings $settings, private readonly ComplianceChecklist $checklist, private readonly AuditLogger $audit) {}

    /** @return array{name: string, email: string|null} */
    public function partner(): array
    {
        $email = trim($this->settings->string('contracts.partner_email'));

        return ['name' => trim($this->settings->string('contracts.partner_name')) ?: 'our partner conveyancer', 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null];
    }

    /** Ordering needs a partner who can get the link, and a bundle for the listing's state. */
    public function available(Listing $listing): bool
    {
        return $this->partner()['email'] !== null && $this->bundle($listing) !== null;
    }

    /** @return array{label: string, rules: list<string>}|null */
    public function bundle(Listing $listing): ?array
    {
        $bundle = config('contracts.bundles.'.strtoupper((string) $listing->state));

        return is_array($bundle) ? ['label' => (string) $bundle['label'], 'rules' => array_values((array) $bundle['rules'])] : null;
    }

    public function price(Listing $listing): int
    {
        $prices = (array) $this->settings->get('contracts.prices_cents', []);

        return (int) ($prices[strtoupper((string) $listing->state)] ?? 0);
    }

    public function current(Listing $listing): ?ContractOrder
    {
        return ContractOrder::query()->where('listing_id', $listing->id)->where('status', '!=', 'cancelled')->latest('id')->first();
    }

    /** The checkout paid for the bundle: start the order, and ask the seller for the title details. */
    public function orderPaid(Order $order): void
    {
        $order->loadMissing('items.package');
        if ($order->listing_id === null || ! $order->items->contains(fn ($i) => $i->is_addon && $i->package?->slug === self::SLUG)) {
            return;
        }
        $listing = Listing::acrossAgencies()->find($order->listing_id);
        if ($listing === null || $this->bundle($listing) === null || ContractOrder::query()->where('order_id', $order->id)->exists()) {
            return;
        }
        $item = $order->items->first(fn ($i) => $i->is_addon && $i->package?->slug === self::SLUG);
        $partner = $this->partner();
        $contract = ContractOrder::query()->create([
            'listing_id' => $listing->id, 'order_id' => $order->id, 'state' => strtoupper((string) $listing->state), 'price_cents' => (int) $item?->total_cents,
            'partner_name' => $partner['name'], 'partner_email' => $partner['email'], 'status' => 'needs_details',
        ]);
        $this->audit->log('contract.ordered', $listing, [], ['contract_order' => $contract->id, 'order' => $order->public_id]);
        if ($listing->seller !== null) {
            $listing->seller->notify(new ContractNotice($contract, 'Your contract: one more step', [
                "Thanks for ordering your contract from {$contract->partner_name}.",
                'Please confirm the owners\' names exactly as they are on the title, so the conveyancer can start.',
            ], 'Add the owners\' details'));
        }
    }

    /**
     * The seller confirms who is on the title. The partner gets the private link.
     *
     * @param  array{owners: list<string>, title_reference?: string|null, notes?: string|null}  $data
     */
    public function details(ContractOrder $contract, array $data, User $by): void
    {
        if (! in_array($contract->status, ['needs_details', 'ordered'], true)) {
            throw ValidationException::withMessages(['owners' => 'The conveyancer has already started. Send them a message instead.']);
        }
        $owners = array_values(array_filter(array_map(fn ($n) => Str::squish((string) $n), $data['owners']), fn (string $n) => $n !== ''));
        if ($owners === []) {
            throw ValidationException::withMessages(['owners' => 'Add at least one owner, as named on the title.']);
        }
        $first = $contract->status === 'needs_details';
        $token = Str::random(40);
        $contract->forceFill([
            'owners' => array_slice($owners, 0, 6), 'title_reference' => $data['title_reference'] ?? null, 'notes' => $data['notes'] ?? null,
            'status' => 'ordered', 'ordered_at' => $contract->ordered_at ?? now(),
            'due_at' => $contract->due_at ?? BusinessHours::addDays(now(), (int) config('contracts.due_business_days', 5), $contract->state),
            'token_hash' => hash('sha256', $token),
        ])->save();
        $this->audit->log($first ? 'contract.details_added' : 'contract.details_changed', $contract->listing, [], ['contract_order' => $contract->id], $by);
        $this->sendLink($contract, $token, ! $first);
    }

    /** A new private link to the partner (the old one stops working). */
    public function resend(ContractOrder $contract): void
    {
        abort_unless($contract->isOpen() && $contract->status !== 'needs_details', 422);
        $token = Str::random(40);
        $contract->forceFill(['token_hash' => hash('sha256', $token)])->save();
        $this->sendLink($contract, $token, true);
    }

    public function byToken(string $token): ?ContractOrder
    {
        return ContractOrder::query()->with('listing')->where('token_hash', hash('sha256', $token))->whereIn('status', ['ordered', 'in_progress', 'ready'])->first();
    }

    public function start(ContractOrder $contract): void
    {
        if ($contract->status === 'ordered') {
            $contract->forceFill(['status' => 'in_progress', 'started_at' => now()])->save();
            $this->audit->log('contract.started', $contract->listing, [], ['contract_order' => $contract->id]);
            $contract->listing?->seller?->notify(new ContractNotice($contract, 'Your contract is being prepared', ["{$contract->partner_name} has started on your contract."]));
        }
    }

    /**
     * The partner's checklist: each document in the bundle, with what's been uploaded.
     *
     * @return list<array{item: int, rule: string, label: string, kind: string, done: bool, file: string|null}>
     */
    public function items(ContractOrder $contract): array
    {
        $listing = $contract->listing;
        $bundle = $listing !== null ? $this->bundle($listing) : null;
        if ($listing === null || $bundle === null) {
            return [];
        }
        $items = $this->checklist->sync($listing);
        $out = [];
        foreach ($bundle['rules'] as $key) {
            $item = $items->get($key);
            $rule = ComplianceChecklist::rule($key);
            if ($item === null || $rule === null) {
                continue; // the rule doesn't apply to this property (for example a strata-only item)
            }
            $out[] = ['item' => $item->id, 'rule' => $key, 'label' => $rule['label'], 'kind' => $rule['kind'], 'done' => $item->status === 'done' && $item->document_id !== null,
                'file' => $item->document?->current?->original_name];
        }

        return $out;
    }

    /** The partner uploads a document for one item: it goes into the vault and ticks the item. */
    public function upload(ContractOrder $contract, int $itemId, UploadedFile $file, ?string $issuedOn): DocumentVersion
    {
        $listing = $contract->listing;
        abort_if($listing === null || ! $contract->isOpen() && $contract->status !== 'ready', 404);
        $row = collect($this->items($contract))->firstWhere('item', $itemId);
        abort_if($row === null, 404);
        $item = ComplianceItem::query()->where('listing_id', $listing->id)->findOrFail($itemId);
        $this->start($contract);
        $version = app(Vault::class)->upload($listing, $file, $row['kind'], $item->document, null, [
            'title' => $row['label'], 'issued_on' => $issuedOn, 'role' => 'conveyancer', 'name' => $contract->partner_name.' (contract bundle)',
        ]);
        $this->checklist->attach($item, $version, null);
        $this->audit->log('contract.document_uploaded', $listing, [], ['contract_order' => $contract->id, 'rule' => $row['rule']]);
        $this->checkReady($contract->fresh() ?? $contract);

        return $version;
    }

    /** Every document is in: ready. A listing held only for it goes live now. */
    public function checkReady(ContractOrder $contract): void
    {
        if (! $contract->isOpen() || collect($this->items($contract))->contains(fn (array $r) => ! $r['done'])) {
            return;
        }
        $contract->forceFill(['status' => 'ready', 'ready_at' => now(), 'token_hash' => $contract->token_hash])->save();
        $this->audit->log('contract.ready', $contract->listing, [], ['contract_order' => $contract->id]);
        $listing = $contract->listing;
        $live = $listing !== null && $this->releaseHeldReview($listing);
        $listing?->seller?->notify(new ContractNotice($contract, 'Your contract is ready', array_values(array_filter([
            "{$contract->partner_name} has put your contract and documents in your ".Brand::name().' vault.',
            $live ? 'Your listing is now live and on its way to the portals.' : null,
            'Your conveyancer or solicitor can see them from the vault when you sell.',
        ])), 'See your documents'));
    }

    /**
     * True when the listing is waiting only for open contract bundle items, so the reviewer can
     * approve it now and it goes live when the bundle arrives.
     *
     * @param  list<array{rule: string, label: string, problem: string}>  $blocking
     */
    public function coversBlocking(Listing $listing, array $blocking): bool
    {
        $contract = $this->current($listing);
        $bundle = $this->bundle($listing);
        if ($contract === null || ! $contract->isOpen() || $bundle === null || $blocking === []) {
            return false;
        }

        return collect($blocking)->every(fn (array $b) => in_array($b['rule'], $bundle['rules'], true));
    }

    private function releaseHeldReview(Listing $listing): bool
    {
        $review = ListingReview::query()->where('listing_id', $listing->id)->where('status', ReviewStatus::Pending->value)->whereNotNull('held_for_contract_at')->latest('id')->first();
        $by = $review?->held_by !== null ? User::query()->find($review->held_by) : null;
        if ($review === null || $by === null) {
            return false;
        }
        try {
            app(ListingApprovals::class)->approve($review, $by, [], $review->contact_agent_id, $review->portals ?? []);

            return true;
        } catch (ValidationException $e) {
            // Something else now stops it (for example a new pool certificate rule): the reviewer is told.
            $this->audit->log('listing.contract_release_blocked', $listing, [], ['reason' => collect($e->errors())->flatten()->first()]);

            return false;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function sendLink(ContractOrder $contract, string $token, bool $again): void
    {
        if ($contract->partner_email === null) {
            return;
        }
        Notification::route('mail', $contract->partner_email)->notify(new ContractPartnerLink($contract, url('/contracts/'.$token), $again));
    }
}
