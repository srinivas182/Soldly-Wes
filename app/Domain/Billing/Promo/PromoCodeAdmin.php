<?php

namespace App\Domain\Billing\Promo;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Creating and switching promo codes, shared by the agency back office and the super admin. */
class PromoCodeAdmin
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(Request $request, ?Storefront $storefront, User $by): PromoCode
    {
        $storefrontId = $storefront !== null && ! $storefront->is_house ? $storefront->id : null;
        $request->merge(['code' => PromoCodes::normalise((string) $request->input('code'))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:32', Rule::unique('promo_codes', 'code')->where('storefront_id', $storefrontId)],
            'description' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['percent', 'amount'])],
            'value' => ['required', 'numeric', 'gt:0', $request->input('kind') === 'percent' ? 'max:100' : 'max:100000'],
            'package_slugs' => ['nullable', 'array'],
            'package_slugs.*' => ['string', 'max:40'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:now', 'after_or_equal:starts_at'],
        ], [
            'code.unique' => 'You already have a promo code with this name.',
            'code.required' => 'Enter the code sellers will type.',
            'code.min' => 'Use at least 3 letters or numbers.',
            // Plain wording (Sprint 20.3).
            'value.required' => 'Enter the discount.',
            'value.numeric' => 'Enter the discount as a number.',
            'value.gt' => 'The discount must be more than 0.',
            'value.max' => $request->input('kind') === 'percent' ? 'A discount cannot be more than 100%.' : 'That discount is too large.',
            'expires_at.after' => 'The end date must be in the future.',
        ]);

        $promo = PromoCode::query()->create([
            'storefront_id' => $storefrontId,
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'kind' => $data['kind'],
            // Percent in basis points (12.5% = 1250); amounts in cents.
            'amount' => (int) round((float) $data['value'] * 100),
            'package_slugs' => array_values($data['package_slugs'] ?? []) ?: null,
            'max_uses' => $data['max_uses'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'created_by' => $by->id,
        ]);
        $this->audit->log('promo_code.created', $promo, [], ['code' => $promo->code, 'label' => $promo->label()], $by);

        return $promo;
    }

    public function setActive(PromoCode $promo, bool $active, User $by): void
    {
        $promo->update(['active' => $active]);
        $this->audit->log($active ? 'promo_code.activated' : 'promo_code.deactivated', $promo, [], [], $by);
    }
}
