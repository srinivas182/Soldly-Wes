<?php

namespace App\Domain\Sale;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Models\SaleMessage;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\Notifications\ConveyancerInvited;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Conveyancers (or solicitors) for each side. The seller adds theirs once, before listing or after
 * an offer is accepted; the buyer's comes from their offer or is added later. Each works through a
 * private link confirmed with an emailed code.
 */
class Conveyancers
{
    public function __construct(private readonly AuditLogger $audit, private readonly Sales $sales) {}

    /**
     * @param  array{name: string, firm?: string|null, email: string, mobile?: string|null, licence?: string|null, note?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function invite(Listing $listing, string $side, array $data, ?User $by): SaleParty
    {
        if (! in_array($side, ['seller', 'buyer'], true)) {
            throw ValidationException::withMessages(['side' => 'Choose whose conveyancer this is.']);
        }
        $sale = $this->sales->current($listing);
        if ($side === 'buyer' && $sale === null) {
            throw ValidationException::withMessages(['side' => 'The buyer\'s conveyancer can be added once an offer is accepted.']);
        }
        // One conveyancer per side: adding another replaces the first.
        SaleParty::query()->where('listing_id', $listing->id)->where('side', $side)->whereNull('revoked_at')
            ->where(fn ($q) => $sale === null ? $q->whereNull('sale_id') : $q->where('sale_id', $sale->id)->orWhereNull('sale_id'))
            ->update(['revoked_at' => now()]);

        $token = Str::random(40);
        $party = SaleParty::query()->create([
            'listing_id' => $listing->id,
            'sale_id' => $sale?->id,
            'side' => $side,
            'name' => trim($data['name']),
            'firm' => filled($data['firm'] ?? null) ? trim((string) $data['firm']) : null,
            'email' => strtolower(trim($data['email'])),
            'mobile' => $data['mobile'] ?? null,
            'licence' => $data['licence'] ?? null,
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'request_note' => $data['note'] ?? null,
            'created_by' => $by?->id,
        ]);
        $this->send($party, $by);
        $this->audit->log('conveyancer.invited', $listing, [], ['party' => $party->id, 'side' => $side, 'email' => $party->email], $by);

        return $party;
    }

    public function send(SaleParty $party, ?User $by): void
    {
        $from = $by?->name ?? ($party->listing->agency?->name ?? 'The seller');
        Notification::route('mail', $party->email)->notify(new ConveyancerInvited($party, $from));
        $party->forceFill(['invited_at' => now()])->save();
    }

    public function revoke(SaleParty $party, ?User $by): void
    {
        $party->forceFill(['revoked_at' => now()])->save();
        $this->audit->log('conveyancer.removed', $party->listing, [], ['party' => $party->id], $by);
    }

    public function message(Listing $listing, string $body, string $role, string $name, ?User $user = null, ?SaleParty $party = null): SaleMessage
    {
        $message = SaleMessage::query()->create([
            'listing_id' => $listing->id,
            'sale_party_id' => $party?->id,
            'user_id' => $user?->id,
            'author_role' => $role,
            'author_name' => $name,
            'body' => trim($body),
        ]);
        $this->audit->log('sale.message', $listing, [], ['message' => $message->id, 'role' => $role], $user);

        return $message;
    }

    /**
     * What the seller's conveyancer is asked to prepare: the checklist items still to do.
     *
     * @return list<array{id: int, rule: string, label: string, kind: string, problem: string|null, when: string}>
     */
    public function outstanding(Listing $listing): array
    {
        $checklist = app(ComplianceChecklist::class);
        $rules = ComplianceChecklist::rules($listing);
        $out = [];
        foreach ($checklist->sync($listing) as $key => $item) {
            if ($key === 'clearance_certificate') {
                continue; // the owners apply themselves
            }
            $problem = $checklist->problem($listing, $item, $rules[$key]);
            $out[] = ['id' => $item->id, 'rule' => $key, 'label' => $rules[$key]['label'], 'kind' => $rules[$key]['kind'], 'problem' => $problem, 'when' => $rules[$key]['when']];
        }

        return $out;
    }
}
