<?php

namespace App\Http\Requests\Storefront;

use App\Domain\Valuation\PropertyType;
use App\Rules\HumanVerified;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'address_ref' => ['required', 'string', 'max:120'],
            'property_type' => ['required', Rule::enum(PropertyType::class)],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'car_spaces' => ['nullable', 'integer', 'min:0', 'max:20'],
            'cf-turnstile-response' => [new HumanVerified($this->ip())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['address_ref.required' => 'Choose your address from the list.'];
    }
}
