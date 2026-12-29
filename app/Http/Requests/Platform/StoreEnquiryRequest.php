<?php

namespace App\Http\Requests\Platform;

use App\Domain\Marketing\Enums\EnquiryType;
use App\Rules\HumanVerified;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEnquiryRequest extends FormRequest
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
        $partner = $this->input('type') === EnquiryType::Partner->value;

        return [
            'type' => ['required', Rule::enum(EnquiryType::class)->only([EnquiryType::Partner, EnquiryType::General, EnquiryType::Seller])], // chats and feedback have their own forms; sellers since Sprint 69.5
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => [$partner ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]{8,30}$/'],
            'agency_name' => [$partner ? 'required' : 'nullable', 'string', 'max:160'],
            'offices' => ['nullable', 'integer', 'min:1', 'max:999'],
            'state' => ['nullable', Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])],
            'message' => [$partner ? 'nullable' : 'required', 'string', 'max:2000'],
            'cf-turnstile-response' => [new HumanVerified($this->ip())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a phone number using digits, spaces or +.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function enquiryData(): array
    {
        return $this->safe()->only(['type', 'name', 'email', 'phone', 'agency_name', 'offices', 'state', 'message']);
    }

    protected function prepareForValidation(): void
    {
        // "website" is a hidden field people never see. A bot that fills it is answered as if
        // the enquiry was sent, but nothing is saved (see EnquiryController::store).
        $this->merge(['honeypot_hit' => $this->filled('website')]);
    }
}
