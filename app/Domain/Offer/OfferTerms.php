<?php

namespace App\Domain\Offer;

use App\Domain\Offer\Models\OfferVersion;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The terms of an offer, as typed into a form: validation rules and conversion to whole dollars.
 * Shared by the buyer's form, offers the seller or agent enters, updates and counters.
 */
class OfferTerms
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'price' => ['required', 'integer', 'min:1000', 'max:500000000'],
            'deposit' => ['nullable', 'integer', 'min:0', 'max:500000000'],
            'deposit_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settlement_days' => ['nullable', 'integer', 'min:0', 'max:730'],
            'conditions' => ['nullable', 'array', 'max:6'],
            'conditions.*.type' => ['required', Rule::in(array_keys(OfferVersion::CONDITIONS))],
            'conditions.*.days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'conditions.*.lender' => ['nullable', 'string', 'max:120'],
            'conditions.*.details' => ['nullable', 'string', 'max:300'],
            'inclusions' => ['nullable', 'string', 'max:1000'],
            'exclusions' => ['nullable', 'string', 'max:1000'],
            'buyer_names' => ['nullable', 'array', 'max:4'],
            'buyer_names.*' => ['nullable', 'string', 'max:120'],
            'conveyancer' => ['nullable', 'string', 'max:190'],
            'message' => ['nullable', 'string', 'max:2000'],
            'open_until' => ['nullable', 'date', 'after:now', 'before:+90 days'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{price: int, deposit: int|null, deposit_percent: float|null, settlement_days: int|null, conditions: list<array{type: string, days: int|null, lender: string|null, details: string|null}>, inclusions: string|null, exclusions: string|null, buyer_names: list<string>, conveyancer: string|null, message: string|null, open_until: Carbon|null}
     */
    public static function from(array $data): array
    {
        $conditions = [];
        foreach ((array) ($data['conditions'] ?? []) as $c) {
            $c = (array) $c;
            $conditions[] = [
                'type' => (string) $c['type'],
                'days' => isset($c['days']) && $c['days'] !== '' ? (int) $c['days'] : null,
                'lender' => isset($c['lender']) && trim((string) $c['lender']) !== '' ? trim((string) $c['lender']) : null,
                'details' => isset($c['details']) && trim((string) $c['details']) !== '' ? trim((string) $c['details']) : null,
            ];
        }
        $text = fn (string $key) => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return [
            'price' => (int) $data['price'],
            'deposit' => isset($data['deposit']) && $data['deposit'] !== '' ? (int) $data['deposit'] : null,
            'deposit_percent' => isset($data['deposit_percent']) && $data['deposit_percent'] !== '' ? (float) $data['deposit_percent'] : null,
            'settlement_days' => isset($data['settlement_days']) && $data['settlement_days'] !== '' ? (int) $data['settlement_days'] : null,
            'conditions' => $conditions,
            'inclusions' => $text('inclusions'),
            'exclusions' => $text('exclusions'),
            'buyer_names' => array_values(array_filter(array_map(fn ($n) => trim((string) $n), (array) ($data['buyer_names'] ?? [])))),
            'conveyancer' => $text('conveyancer'),
            'message' => $text('message'),
            'open_until' => isset($data['open_until']) && $data['open_until'] !== '' ? Carbon::parse((string) $data['open_until'], 'Australia/Sydney')->utc() : null,
        ];
    }

    /**
     * A version as form values (whole dollars), for the buyer's update form and counters.
     *
     * @return array<string, mixed>
     */
    public static function present(?OfferVersion $v): array
    {
        if ($v === null) {
            return [];
        }

        return [
            'number' => $v->number,
            'price' => intdiv($v->price_cents, 100),
            'price_text' => $v->priceText(),
            'deposit' => $v->deposit_cents !== null ? intdiv($v->deposit_cents, 100) : null,
            'deposit_percent' => $v->deposit_percent !== null ? (float) $v->deposit_percent : null,
            'deposit_text' => $v->depositText(),
            'settlement_days' => $v->settlement_days,
            'conditions' => $v->conditions ?? [],
            'conditions_text' => $v->conditionsText(),
            'inclusions' => $v->inclusions,
            'exclusions' => $v->exclusions,
            'buyer_names' => $v->buyer_names ?? [],
            'conveyancer' => $v->conveyancer,
            'message' => $v->message,
            'open_until' => $v->open_until?->toIso8601String(),
            'made_by' => $v->made_by,
            'at' => $v->created_at->toIso8601String(),
        ];
    }
}
