<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'support']) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', 'unique:organizations,slug'],
            'email' => ['required', 'email', 'max:255'],
            'phone_number' => ['required', 'string', 'max:32'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sms_enabled' => ['sometimes', 'boolean'],
            'call_transfer_enabled' => ['sometimes', 'boolean'],
            'caller_memory_enabled' => ['sometimes', 'boolean'],
            'wallet_balance' => ['sometimes', 'numeric', 'min:0'],
            'concurrency_limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
